<?php

namespace App\Jobs;

use App\Actions\ApplySentMessageAction;
use App\Concerns\RetriesOnDatabaseLock;
use App\Concerns\RunsAsOwner;
use App\Models\Conversation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Queued before a message is handed to the gateway, for the case in which the
 * request or job sending it dies and so never moves the Lead on: by the time
 * this runs, a message still counting as sent is applied to its Lead (ADR 0011).
 * Where the sender did finish, applying it again changes nothing.
 */
final class ApplyInterruptedSendJob implements ShouldQueue
{
    use Queueable, RetriesOnDatabaseLock, RunsAsOwner;

    /** Longer than any send takes: ReplyAsAgentJob::$timeout is the longest. */
    public const int DELAY_MINUTES = 5;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly int $conversationId,
        public readonly int $messageId,
    ) {}

    public function handle(ApplySentMessageAction $applySentMessage): void
    {
        // Read without the owner scope, since it is what decides who to run as.
        $userId = $this->retryOnDatabaseLock(fn () => Conversation::query()
            ->withoutGlobalScopes()
            ->whereKey($this->conversationId)
            ->value('user_id'));

        if ($userId !== null) {
            $this->runAsOwner((int) $userId, fn () => $this->apply($applySentMessage));
        }
    }

    private function apply(ApplySentMessageAction $applySentMessage): void
    {
        $conversation = Conversation::query()->findOrFail($this->conversationId);
        $message = $conversation->messages()->find($this->messageId);

        // A queue that ignores the delay runs this while the send is under way.
        if ($message === null || ! $message->status->countsAsSent() || $message->created_at->greaterThan(now()->subMinutes(self::DELAY_MINUTES))) {
            return;
        }

        $this->retryOnDatabaseLock(fn () => DB::transaction(fn () => $applySentMessage->execute($conversation, $message)));
    }
}
