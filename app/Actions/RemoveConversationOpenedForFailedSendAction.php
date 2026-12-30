<?php

namespace App\Actions;

use App\Enums\MessageStatus;
use App\Models\Message;
use Illuminate\Support\Facades\DB;

/**
 * Removes a Conversation that only holds an attempt that certainly failed, with
 * that message: it was opened for it. One with anything else is left alone.
 * Must run as the Conversation's owner.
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

            if ($conversation === null || $conversation->messages()->whereKeyNot($message->id)->exists()) {
                return;
            }

            $message->delete();
            $conversation->delete();
        });
    }
}
