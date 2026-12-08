<?php

namespace App\Jobs;

use App\Actions\HandleAgentOutcomeAction;
use App\Actions\PromptAgentAction;
use App\Concerns\LogsStructuredEvents;
use App\Concerns\RunsAsOwner;
use App\Enums\MessageDirection;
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

    public function __construct(
        public readonly int $conversationId,
        public readonly int $messageId,
    ) {}

    public function handle(PromptAgentAction $promptAgent, HandleAgentOutcomeAction $handleOutcome): void
    {
        $userId = Conversation::query()->withoutGlobalScopes()->whereKey($this->conversationId)->value('user_id');

        if ($userId === null) {
            return;
        }

        $this->runAsOwner((int) $userId, fn () => $this->answer($promptAgent, $handleOutcome));
    }

    private function answer(PromptAgentAction $promptAgent, HandleAgentOutcomeAction $handleOutcome): void
    {
        $conversation = Conversation::query()->findOrFail($this->conversationId);
        $setting = $conversation->user()->firstOrFail()->agentSetting()->firstOrNew();

        if (! $this->isStillAwaited($conversation, $setting)) {
            return;
        }

        $pending = $this->pendingMessages($conversation);

        if (! $this->canBeRead($pending)) {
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

            return;
        }

        // The provider takes a while: the Lead may have written again, or the
        // User taken over.
        $conversation->refresh();

        if (! $this->isStillAwaited($conversation, $setting) || ! $this->claim($conversation)) {
            return;
        }

        $this->logEvent('agent.reply.decided', [
            'user_id' => $conversation->user_id,
            'conversation_id' => $conversation->id,
            'outcome' => $outcome->outcome->value,
        ]);

        $handleOutcome->execute($conversation, $outcome, $this->modeOf($conversation, $setting));
    }

    /**
     * Whether this job still speaks for the Conversation. One without a Lead is
     * never answered.
     */
    private function isStillAwaited(Conversation $conversation, AgentSetting $setting): bool
    {
        $hasNewerMessage = $conversation->messages()
            ->where('direction', MessageDirection::INBOUND)
            ->where('id', '>', $this->messageId)
            ->exists();

        return ! $hasNewerMessage
            && $conversation->lead()->exists()
            && $this->modeOf($conversation, $setting) !== ResponseMode::MANUAL;
    }

    private function modeOf(Conversation $conversation, AgentSetting $setting): ResponseMode
    {
        return $conversation->effectiveResponseMode($setting->default_response_mode);
    }

    /**
     * The inbound messages nobody has answered, oldest first.
     *
     * @return Collection<int, Message>
     */
    private function pendingMessages(Conversation $conversation): Collection
    {
        // The Agent's own replies are tracked by id instead: the Lead may write
        // while one is being sent, which would date that message before it.
        $lastAnsweredAt = $conversation->messages()->sentByOthersThanTheAgent()->max('sent_at');

        return $conversation->messages()
            ->where('direction', MessageDirection::INBOUND)
            ->where('id', '>', $conversation->agent_handled_message_id ?? 0)
            ->when($lastAnsweredAt, fn ($query) => $query->where('sent_at', '>=', $lastAnsweredAt))
            ->orderBy('sent_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Audio and images are for the User, and so is a batch with no text at all.
     *
     * @param  Collection<int, Message>  $pending
     */
    private function canBeRead(Collection $pending): bool
    {
        return $pending->doesntContain(fn (Message $message): bool => in_array($message->type, [MessageType::AUDIO, MessageType::IMAGE], true))
            && $pending->contains(fn (Message $message): bool => filled($message->content));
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
