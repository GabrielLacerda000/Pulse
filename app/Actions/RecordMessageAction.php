<?php

namespace App\Actions;

use App\Models\Conversation;
use App\Models\Message;

/**
 * Stores a message in a Conversation. The WhatsApp message id is unique, so
 * whoever gets there second (the send path or its webhook echo) receives the
 * existing record, with `wasRecentlyCreated` false.
 */
final class RecordMessageAction
{
    /**
     * @param  array<string, mixed>  $attributes  Message attributes, including `whatsapp_message_id` and `sent_at`.
     */
    public function execute(Conversation $conversation, array $attributes): Message
    {
        $message = $conversation->messages()->createOrFirst(
            ['whatsapp_message_id' => $attributes['whatsapp_message_id']],
            $attributes,
        );

        if ($conversation->last_message_at === null || $message->sent_at->greaterThan($conversation->last_message_at)) {
            $conversation->update(['last_message_at' => $message->sent_at]);
        }

        return $message;
    }
}
