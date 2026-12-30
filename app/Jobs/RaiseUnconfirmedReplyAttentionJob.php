<?php

namespace App\Jobs;

use App\Actions\RequestAttentionAction;
use App\Concerns\RetriesOnDatabaseLock;
use App\Concerns\RunsAsOwner;
use App\Enums\AttentionTrigger;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Models\Conversation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Asks for the User about an Agent reply that is still unconfirmed. Queued with
 * a delay, since the gateway often reports a slow send shortly after: asking at
 * once would leave the Conversation manual over a message that went out.
 */
final class RaiseUnconfirmedReplyAttentionJob implements ShouldQueue
{
    use Queueable, RetriesOnDatabaseLock, RunsAsOwner;

    public const int DELAY_MINUTES = 2;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly int $conversationId,
        public readonly int $messageId,
    ) {}

    public function handle(RequestAttentionAction $requestAttention): void
    {
        // Read without the owner scope, since it is what decides who to run as.
        $userId = $this->retryOnDatabaseLock(fn () => Conversation::query()
            ->withoutGlobalScopes()
            ->whereKey($this->conversationId)
            ->value('user_id'));

        if ($userId !== null) {
            $this->runAsOwner((int) $userId, fn () => $this->raise($requestAttention));
        }
    }

    private function raise(RequestAttentionAction $requestAttention): void
    {
        $conversation = Conversation::query()->findOrFail($this->conversationId);
        $message = $conversation->messages()->find($this->messageId);

        if ($message?->status !== MessageStatus::UNCONFIRMED || $conversation->attentionRequest()->exists()) {
            return;
        }

        // The User has answered since, so they have seen the Conversation.
        if ($conversation->messages()->where('author', MessageAuthor::USER)->where('id', '>', $this->messageId)->exists()) {
            return;
        }

        $trigger = AttentionTrigger::UNCONFIRMED_REPLY;

        $requestAttention->execute($conversation, $trigger->reason(), $trigger);
    }
}
