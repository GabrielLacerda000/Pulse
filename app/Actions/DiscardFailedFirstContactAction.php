<?php

namespace App\Actions;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\DB;

/**
 * Removes, with its message, a Conversation opened only for an automatic send
 * that then certainly failed. Any other is kept, with the failed message in it.
 * Must run as the Conversation's owner.
 */
final class DiscardFailedFirstContactAction
{
    /**
     * @param  Conversation  $conversation  The instance the attempt was recorded on, which knows whether it opened it.
     * @param  Message  $message  The attempt, with its outcome.
     */
    public function execute(Conversation $conversation, Message $message): void
    {
        if (! $conversation->wasRecentlyCreated || $message->status->countsAsSent()) {
            return;
        }

        // In one statement, so a message reported meanwhile keeps it.
        DB::transaction(fn () => Conversation::query()
            ->whereKey($conversation->id)
            ->whereDoesntHave('messages', fn ($query) => $query->whereKeyNot($message->id))
            ->delete());
    }
}
