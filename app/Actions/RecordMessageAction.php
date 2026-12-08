<?php

namespace App\Actions;

use App\Data\MessageData;
use App\Models\Conversation;
use App\Models\Message;

/**
 * Stores a message in a Conversation. The WhatsApp message id is unique, so
 * whoever gets there second (the send path or its webhook echo) receives the
 * existing record, with `wasRecentlyCreated` false.
 */
final class RecordMessageAction
{
    public function execute(Conversation $conversation, MessageData $data): Message
    {
        $message = $conversation->messages()->createOrFirst(
            ['whatsapp_message_id' => $data->whatsapp_message_id],
            $data->all(),
        );

        if ($conversation->last_message_at === null || $message->sent_at->greaterThan($conversation->last_message_at)) {
            $conversation->update(['last_message_at' => $message->sent_at]);
        }

        return $message;
    }
}
