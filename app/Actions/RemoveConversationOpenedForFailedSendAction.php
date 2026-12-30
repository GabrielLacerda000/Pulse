<?php

namespace App\Actions;

use App\Enums\MessageStatus;
use App\Models\Message;
use Illuminate\Support\Facades\DB;

/**
 * Removes the Conversation opened for an attempt that certainly failed, with its
 * message. One that was there before the attempt, empty or not, or that has
 * anything else by now, is left alone. Must run as the Conversation's owner.
 */
final class RemoveConversationOpenedForFailedSendAction
{
    public function execute(Message $message): void
    {
        if ($message->status !== MessageStatus::FAILED) {
            return;
        }

        DB::transaction(function () use ($message): void {
            $conversation = $message->conversation()->first();

            if ($conversation?->opened_by_message_id !== $message->id || $conversation->messages()->whereKeyNot($message->id)->exists()) {
                return;
            }

            $message->delete();
            $conversation->delete();
        });
    }
}
