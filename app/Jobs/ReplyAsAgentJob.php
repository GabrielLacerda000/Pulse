<?php

namespace App\Jobs;

use App\Actions\HandleAgentOutcomeAction;
use App\Actions\PromptAgentAction;
use App\Actions\RequestAttentionAction;
use App\Concerns\LogsStructuredEvents;
use App\Concerns\RetriesOnDatabaseLock;
use App\Concerns\RunsAsOwner;
use App\Data\AgentOutcomeData;
use App\Enums\AgentCallPurpose;
use App\Enums\AttentionTrigger;
use App\Enums\MessageAuthor;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\ResponseMode;
use App\Exceptions\AgentProviderException;
use App\Models\AgentSetting;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\PulseWppClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use PDOException;
use Throwable;

/**
 * Queued with a delay for every inbound message. Only the one for the latest
 * message of a Conversation acts, so a burst is answered at once. The one
 * exception: a job that ran too late asks for the User if its message is still
 * unanswered.
 *
 * It claims the messages before answering and is never retried by the queue, so
 * one that dies asks for the User instead (see failed()). The one retry it
 * makes itself is a new job, for a provider failure that is only temporary:
 * nothing has gone to the Lead by then.
 */
class ReplyAsAgentJob implements ShouldQueue
{
    use LogsStructuredEvents, Queueable, RetriesOnDatabaseLock, RunsAsOwner;

    /** A retry could message the Lead twice. */
    public int $tries = 1;

    /** Below the queue's retry_after. */
    public int $timeout = 120;

    /** How long past the reply delay a job may run and still answer. */
    private const MAX_QUEUE_WAIT_MINUTES = 10;

    /**
     * Seconds to wait before each new attempt after a temporary provider
     * failure. Its sum, with the variation, stays well below
     * MAX_QUEUE_WAIT_MINUTES.
     */
    private const array RETRY_DELAYS_SECONDS = [15, 60, 180];

    /**
     * How far each delay varies, either way, so the retries of Conversations
     * that failed together do not come back together and hit the limit again.
     */
    private const float RETRY_JITTER = 0.2;

    /**
     * The longest a reply may be held back by retries after a temporary
     * provider failure, as the sum of their longest delays.
     */
    public static function retryBudgetSeconds(): int
    {
        return self::longestRetryDelays(count(self::RETRY_DELAYS_SECONDS));
    }

    /**
     * The sum of the longest the first delays may be, with their variation.
     */
    private static function longestRetryDelays(int $count): int
    {
        return array_sum(array_map(
            fn (int $delay): int => $delay + self::retryJitterOf($delay),
            array_slice(self::RETRY_DELAYS_SECONDS, 0, $count),
        ));
    }

    private static function retryJitterOf(int $delay): int
    {
        return (int) round($delay * self::RETRY_JITTER);
    }

    public function __construct(
        public readonly int $conversationId,
        public readonly int $messageId,
        public readonly int $attempt = 1,
    ) {}

    public function handle(
        PromptAgentAction $promptAgent,
        HandleAgentOutcomeAction $handleOutcome,
        RequestAttentionAction $requestAttention,
    ): void {
        try {
            $userId = $this->ownerId();

            if ($userId !== null) {
                $this->runAsOwner($userId, fn () => $this->answer($promptAgent, $handleOutcome, $requestAttention));
            }
        } catch (PDOException $exception) {
            // Not rethrown: a database error's message carries the bound
            // values, and message content is never logged (ADR 0005).
            $this->logEvent('agent.reply.write_failed', [
                'conversation_id' => $this->conversationId,
                'sql_state' => $exception->getCode(),
            ], 'error');

            $this->askForTheUser();
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->logEvent('agent.reply.job_failed', [
            'conversation_id' => $this->conversationId,
            'exception_class' => $exception === null ? null : $exception::class,
        ], 'error');

        $this->askForTheUser();
    }

    /**
     * Read without the owner scope, since it is what decides who to run as.
     */
    private function ownerId(): ?int
    {
        $userId = $this->retryOnDatabaseLock(fn () => Conversation::query()
            ->withoutGlobalScopes()
            ->whereKey($this->conversationId)
            ->value('user_id'));

        return $userId === null ? null : (int) $userId;
    }

    /**
     * Raises an Attention request if the Lead was left without an answer, or may
     * have been.
     */
    private function askForTheUser(): void
    {
        try {
            $userId = $this->ownerId();

            if ($userId === null) {
                return;
            }

            $this->runAsOwner($userId, function (): void {
                $conversation = Conversation::query()->findOrFail($this->conversationId);
                $setting = $conversation->user()->firstOrFail()->agentSetting()->firstOrNew();

                $trigger = match (true) {
                    $this->hasUnconfirmedReply($conversation) => AttentionTrigger::UNCONFIRMED_REPLY,
                    $this->isLeftUnanswered($conversation, $setting) => AttentionTrigger::INTERRUPTED,
                    default => null,
                };

                if ($trigger === null) {
                    return;
                }

                app(RequestAttentionAction::class)->execute($conversation, $trigger->reason(), $trigger);
            });
        } catch (Throwable $exception) {
            $this->logEvent('agent.reply.attention_write_failed', [
                'conversation_id' => $this->conversationId,
                'exception_class' => $exception::class,
            ], 'error');
        }
    }

    /**
     * Whether the job died with a reply on its way, which counts as sent and so
     * would otherwise go unnoticed.
     */
    private function hasUnconfirmedReply(Conversation $conversation): bool
    {
        return ! $conversation->attentionRequest()->exists() && $conversation->messages()
            ->where('author', MessageAuthor::AGENT)
            ->where('status', MessageStatus::UNCONFIRMED)
            ->where('id', '>', $this->messageId)
            ->exists();
    }

    private function isLeftUnanswered(Conversation $conversation, AgentSetting $setting): bool
    {
        $hasAnswer = $conversation->suggestion()->exists() || $conversation->messages()
            ->where('direction', MessageDirection::OUTBOUND)
            ->countedAsSent()
            ->where('id', '>', $this->messageId)
            ->exists();

        return ! $hasAnswer && $this->isLatestFromALead($conversation) && $this->mayAnswer($conversation, $setting);
    }

    private function answer(
        PromptAgentAction $promptAgent,
        HandleAgentOutcomeAction $handleOutcome,
        RequestAttentionAction $requestAttention,
    ): void {
        $conversation = Conversation::query()->findOrFail($this->conversationId);
        $setting = $conversation->user()->firstOrFail()->agentSetting()->firstOrNew();

        if (! $this->isLatestFromALead($conversation)) {
            if ($this->leftItsMessageTooLong($conversation, $setting)) {
                $trigger = AttentionTrigger::STALE_MESSAGE;

                $requestAttention->execute($conversation, $trigger->reason(), $trigger);
            }

            return;
        }

        $mayAnswer = $this->mayAnswer($conversation, $setting);

        // Where the Agent does not answer, it is only asked what it detects.
        if (! $mayAnswer && ! $setting->isConfigured()) {
            return;
        }

        $pending = $this->pendingMessages($conversation);

        $trigger = $mayAnswer ? $this->systemTrigger($conversation, $setting, $pending) : null;

        if ($trigger !== null) {
            $this->raiseAndDetect($trigger, $conversation, $setting, $pending, $promptAgent, $handleOutcome, $requestAttention);

            return;
        }

        if (! $mayAnswer) {
            $pending = $this->textToDetectIn($conversation, $pending);
        }

        // Nothing to read.
        if ($pending->doesntContain(fn (Message $message): bool => filled($message->content))) {
            return;
        }

        try {
            $outcome = $promptAgent->execute(
                $conversation,
                $setting,
                $pending,
                $mayAnswer ? AgentCallPurpose::REPLY : AgentCallPurpose::DETECTION,
            );
        } catch (AgentProviderException $exception) {
            $this->logFailure($conversation, $exception);

            if ($this->retryLater($conversation, $setting, $exception)) {
                return;
            }

            if ($this->takeTurn($conversation, $setting)) {
                $trigger = $setting->isConfigured() ? AttentionTrigger::AI_FAILURE : AttentionTrigger::NOT_CONFIGURED;
                // The exception's text is Pulse's own, safe to show.
                $detail = $trigger === AttentionTrigger::AI_FAILURE ? ' '.$exception->getMessage() : '';

                $requestAttention->execute($conversation, $trigger->reason().$detail, $trigger);
            }

            return;
        }

        if (! $this->takeTurn($conversation, $setting, $outcome->outcome->isDetection())) {
            return;
        }

        $this->logDecision($conversation, $outcome);

        // Where the Agent does not answer, nothing goes to the Lead.
        $mode = $this->mayAnswer($conversation, $setting) ? $this->modeOf($conversation, $setting) : ResponseMode::MANUAL;

        $handleOutcome->execute($conversation, $outcome, $mode, $pending);
    }

    /**
     * Queues a new attempt for a temporary provider failure, while this job
     * still speaks for the Conversation and attempts remain. Nothing is claimed,
     * so a newer message from the Lead supersedes the new attempt as any job.
     * Where the Agent does not answer, nobody waits on a detection: it is not
     * retried.
     */
    private function retryLater(Conversation $conversation, AgentSetting $setting, AgentProviderException $exception): bool
    {
        $baseDelay = self::RETRY_DELAYS_SECONDS[$this->attempt - 1] ?? null;

        if (! $exception->isTransient || $baseDelay === null) {
            return false;
        }

        $jitter = self::retryJitterOf($baseDelay);
        $delay = $baseDelay + random_int(-$jitter, $jitter);

        $conversation->refresh();

        if (! $this->isLatestFromALead($conversation) || ! $this->mayAnswer($conversation, $setting)) {
            return false;
        }

        self::dispatch($this->conversationId, $this->messageId, $this->attempt + 1)->delay($delay);

        $this->logEvent('agent.reply.retry_scheduled', [
            'user_id' => $conversation->user_id,
            'conversation_id' => $conversation->id,
            'attempt' => $this->attempt + 1,
            'delay_seconds' => $delay,
        ]);

        return true;
    }

    /**
     * Pulse itself asks for the User and nothing goes to the Lead. What the
     * Lead wrote is still read, for what is detected whoever answers.
     *
     * @param  Collection<int, Message>  $pending
     */
    private function raiseAndDetect(
        AttentionTrigger $trigger,
        Conversation $conversation,
        AgentSetting $setting,
        Collection $pending,
        PromptAgentAction $promptAgent,
        HandleAgentOutcomeAction $handleOutcome,
        RequestAttentionAction $requestAttention,
    ): void {
        $text = $this->textToDetectIn($conversation, $pending);
        $detection = null;

        if ($text->isNotEmpty() && $setting->isConfigured()) {
            try {
                $outcome = $promptAgent->execute($conversation, $setting, $text, AgentCallPurpose::DETECTION);
                $detection = $outcome->outcome->isDetection() ? $outcome : null;
            } catch (AgentProviderException $exception) {
                $this->logFailure($conversation, $exception);
            }
        }

        if (! $this->takeTurn($conversation, $setting, $detection !== null)) {
            return;
        }

        // The User may have taken over while the provider was thinking.
        if ($this->mayAnswer($conversation, $setting)) {
            $requestAttention->execute($conversation, $trigger->reason(), $trigger);
        }

        if ($detection !== null) {
            $this->logDecision($conversation, $detection);
            $handleOutcome->execute($conversation, $detection, ResponseMode::MANUAL, $text);
        }
    }

    /**
     * The text to look for a detection in. This job's own message counts even
     * when something was sent after it was written.
     *
     * @param  Collection<int, Message>  $pending
     * @return Collection<int, Message>
     */
    private function textToDetectIn(Conversation $conversation, Collection $pending): Collection
    {
        return $pending
            ->concat($conversation->messages()->whereKey($this->messageId)->get())
            ->unique('id')
            ->filter(fn (Message $message): bool => filled($message->content))
            ->values();
    }

    private function logDecision(Conversation $conversation, AgentOutcomeData $outcome): void
    {
        $this->logEvent('agent.reply.decided', [
            'user_id' => $conversation->user_id,
            'conversation_id' => $conversation->id,
            'outcome' => $outcome->outcome->value,
        ]);
    }

    private function logFailure(Conversation $conversation, AgentProviderException $exception): void
    {
        $this->logEvent('agent.reply.failed', [
            'user_id' => $conversation->user_id,
            'conversation_id' => $conversation->id,
            'error' => $exception->getMessage(),
        ], 'warning');
    }

    /**
     * Whether to act, claiming the messages when the Agent is the one answering.
     * Checked again right before acting: the provider takes a while, and the
     * Lead may have written again or the User taken over.
     *
     * @param  bool  $isDetection  A detection is acted on even where the Agent
     *                             does not answer, claiming nothing.
     */
    private function takeTurn(Conversation $conversation, AgentSetting $setting, bool $isDetection = false): bool
    {
        $conversation->refresh();

        if (! $this->isLatestFromALead($conversation)) {
            return false;
        }

        return $this->mayAnswer($conversation, $setting) ? $this->claim($conversation) : $isDetection;
    }

    /**
     * Whether this job still speaks for the Conversation. One without a Lead is
     * left alone.
     */
    private function isLatestFromALead(Conversation $conversation): bool
    {
        $hasNewerMessage = $conversation->messages()
            ->where('direction', MessageDirection::INBOUND)
            ->where('id', '>', $this->messageId)
            ->exists();

        return ! $hasNewerMessage && $conversation->lead()->exists();
    }

    /**
     * The Agent stops where the User answers or is needed, or cannot send.
     */
    private function mayAnswer(Conversation $conversation, AgentSetting $setting): bool
    {
        return app(PulseWppClient::class)->ownsConnection($conversation->user_id)
            && $this->modeOf($conversation, $setting) !== ResponseMode::MANUAL
            && ! $conversation->attentionRequest()->exists();
    }

    private function modeOf(Conversation $conversation, AgentSetting $setting): ResponseMode
    {
        return $conversation->effectiveResponseMode($setting->default_response_mode);
    }

    /**
     * The inbound messages nobody has answered, oldest first. Automated
     * greetings need no answer.
     *
     * @return Collection<int, Message>
     */
    private function pendingMessages(Conversation $conversation): Collection
    {
        // The Agent's own replies are tracked by id instead: the Lead may write
        // while one is being sent, which would date that message before it.
        $lastAnsweredAt = $conversation->messages()->sentByOthersThanTheAgent()->max('sent_at');

        return $conversation->messages()
            ->replies()
            ->where('id', '>', $conversation->agent_handled_message_id ?? 0)
            ->when($lastAnsweredAt, fn ($query) => $query->where('sent_at', '>=', $lastAnsweredAt))
            ->orderBy('sent_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Why the Agent must not answer. Audio and images are for the User, and so
     * is a batch with no text at all.
     *
     * @param  Collection<int, Message>  $pending
     */
    private function systemTrigger(Conversation $conversation, AgentSetting $setting, Collection $pending): ?AttentionTrigger
    {
        if ($this->hasLateDelivery($conversation, $pending)) {
            return AttentionTrigger::LATE_DELIVERY;
        }

        if ($pending->isEmpty()) {
            return null;
        }

        if ($this->waitedTooLong($conversation, $setting)) {
            return AttentionTrigger::STALE_MESSAGE;
        }

        return match (true) {
            $pending->contains('type', MessageType::AUDIO) => AttentionTrigger::AUDIO,
            $pending->contains('type', MessageType::IMAGE) => AttentionTrigger::IMAGE,
            $pending->doesntContain(fn (Message $message): bool => filled($message->content)) => AttentionTrigger::UNREADABLE,
            $this->reachedReplyLimit($conversation) => AttentionTrigger::LOOP_LIMIT,
            default => null,
        };
    }

    /**
     * Whether a message reached Pulse more than an hour after it was written.
     * This job's own is checked too: arriving late, it may be older than what
     * was sent meanwhile, and so not pending.
     *
     * @param  Collection<int, Message>  $pending
     */
    private function hasLateDelivery(Conversation $conversation, Collection $pending): bool
    {
        return $pending
            ->concat($conversation->messages()->whereKey($this->messageId)->get())
            ->contains(fn (Message $message): bool => $message->created_at->greaterThan($message->sent_at->addHour()));
    }

    /**
     * Whether a superseded job ran too late with its message still unanswered.
     * The latest job would answer that message along with its own, so the User
     * is asked for first. Nothing is claimed: the latest job still reads it for
     * detections.
     */
    private function leftItsMessageTooLong(Conversation $conversation, AgentSetting $setting): bool
    {
        return $conversation->lead()->exists()
            && $this->mayAnswer($conversation, $setting)
            && $this->waitedTooLong($conversation, $setting)
            && $this->pendingMessages($conversation)->contains('id', $this->messageId);
    }

    /**
     * Whether this job runs so long after its message arrived, as after a
     * stopped worker or a backlog, that an answer would no longer be current.
     */
    private function waitedTooLong(Conversation $conversation, AgentSetting $setting): bool
    {
        return $conversation->messages()
            ->findOrFail($this->messageId)
            ->created_at
            ->addSeconds($setting->reply_delay_seconds)
            // Waiting out a retry's backoff is not a stalled queue.
            ->addSeconds(self::longestRetryDelays($this->attempt - 1))
            ->addMinutes(self::MAX_QUEUE_WAIT_MINUTES)
            ->isPast();
    }

    private function reachedReplyLimit(Conversation $conversation): bool
    {
        return $conversation->messages()
            ->where('author', MessageAuthor::AGENT)
            ->countedAsSent()
            ->where('sent_at', '>', now()->subHour())
            ->count() >= AttentionTrigger::HOURLY_REPLY_LIMIT;
    }

    /**
     * Marks the messages as dealt with, atomically, so they are acted on once.
     */
    private function claim(Conversation $conversation): bool
    {
        return $this->retryOnDatabaseLock(fn (): int => Conversation::query()
            ->whereKey($conversation->id)
            ->where(fn ($query) => $query
                ->whereNull('agent_handled_message_id')
                ->orWhere('agent_handled_message_id', '<', $this->messageId))
            ->update(['agent_handled_message_id' => $this->messageId])) === 1;
    }
}
