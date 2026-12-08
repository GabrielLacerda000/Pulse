<?php

namespace App\Jobs;

use App\Actions\HandleAgentOutcomeAction;
use App\Actions\PromptAgentAction;
use App\Actions\RequestAttentionAction;
use App\Concerns\LogsStructuredEvents;
use App\Concerns\RunsAsOwner;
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
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Queued with a delay for every inbound message. Only the one for the latest
 * message of a Conversation acts, so a burst is answered at once.
 */
class ReplyAsAgentJob implements ShouldQueue
{
    use LogsStructuredEvents, Queueable, RunsAsOwner;

    /** A retry could message the Lead twice. */
    public int $tries = 1;

    /** Below the queue's retry_after. */
    public int $timeout = 120;

    /** Agent replies a Conversation may get within an hour, against bot loops. */
    private const int HOURLY_REPLY_LIMIT = 10;

    public function __construct(
        public readonly int $conversationId,
        public readonly int $messageId,
    ) {}

    public function handle(
        PromptAgentAction $promptAgent,
        HandleAgentOutcomeAction $handleOutcome,
        RequestAttentionAction $requestAttention,
    ): void {
        $userId = Conversation::query()->withoutGlobalScopes()->whereKey($this->conversationId)->value('user_id');

        if ($userId === null) {
            return;
        }

        $this->runAsOwner((int) $userId, fn () => $this->answer($promptAgent, $handleOutcome, $requestAttention));
    }

    private function answer(
        PromptAgentAction $promptAgent,
        HandleAgentOutcomeAction $handleOutcome,
        RequestAttentionAction $requestAttention,
    ): void {
        $conversation = Conversation::query()->findOrFail($this->conversationId);
        $setting = $conversation->user()->firstOrFail()->agentSetting()->firstOrNew();

        if (! $this->isLatestFromALead($conversation)) {
            return;
        }

        $mayAnswer = $this->mayAnswer($conversation, $setting);

        // Where the Agent does not answer, it is only asked what it detects.
        if (! $mayAnswer && ! $setting->isConfigured()) {
            return;
        }

        $pending = $this->pendingMessages($conversation);

        $trigger = $mayAnswer ? $this->systemTrigger($conversation, $pending) : null;

        if ($trigger !== null) {
            if ($this->takeTurn($conversation, $setting)) {
                $requestAttention->execute($conversation, $trigger->reason(), $trigger);
            }

            return;
        }

        // Nothing to read.
        if ($pending->doesntContain(fn (Message $message): bool => filled($message->content))) {
            return;
        }

        try {
            $outcome = $promptAgent->execute($conversation, $setting, $pending);
        } catch (AgentProviderException $exception) {
            $this->logEvent('agent.reply.failed', [
                'user_id' => $conversation->user_id,
                'conversation_id' => $conversation->id,
                'error' => $exception->getMessage(),
            ], 'warning');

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

        $this->logEvent('agent.reply.decided', [
            'user_id' => $conversation->user_id,
            'conversation_id' => $conversation->id,
            'outcome' => $outcome->outcome->value,
        ]);

        $handleOutcome->execute($conversation, $outcome, $this->modeOf($conversation, $setting), $pending);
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
     * The Agent stops where the User answers or is needed.
     */
    private function mayAnswer(Conversation $conversation, AgentSetting $setting): bool
    {
        return $this->modeOf($conversation, $setting) !== ResponseMode::MANUAL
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
     * Why the Agent must not even be asked. Audio and images are for the User,
     * and so is a batch with no text at all.
     *
     * @param  Collection<int, Message>  $pending
     */
    private function systemTrigger(Conversation $conversation, Collection $pending): ?AttentionTrigger
    {
        if ($this->hasLateDelivery($conversation, $pending)) {
            return AttentionTrigger::LATE_DELIVERY;
        }

        if ($pending->isEmpty()) {
            return null;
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

    private function reachedReplyLimit(Conversation $conversation): bool
    {
        return $conversation->messages()
            ->where('author', MessageAuthor::AGENT)
            ->where('status', MessageStatus::SENT)
            ->where('sent_at', '>', now()->subHour())
            ->count() >= self::HOURLY_REPLY_LIMIT;
    }

    /**
     * Marks the messages as dealt with, atomically, so they are acted on once.
     */
    private function claim(Conversation $conversation): bool
    {
        return Conversation::query()
            ->whereKey($conversation->id)
            ->where(fn ($query) => $query
                ->whereNull('agent_handled_message_id')
                ->orWhere('agent_handled_message_id', '<', $this->messageId))
            ->update(['agent_handled_message_id' => $this->messageId]) === 1;
    }
}
