<?php

namespace App\Actions;

use App\Concerns\RetriesOnDatabaseLock;
use App\Data\MessageData;
use App\Enums\MessageAuthor;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use Illuminate\Support\Facades\DB;
use PDOException;

/**
 * Stores a message about to be sent, unconfirmed and with the WhatsApp id it is
 * to get, so that no message goes out without a record (ADR 0011). Hand it to
 * DeliverSendAttemptAction. Must run as the Conversation's owner.
 */
final class RecordSendAttemptAction
{
    use RetriesOnDatabaseLock;

    public function __construct(private readonly RecordMessageAction $recordMessage) {}

    /**
     * @param  Lead|null  $lead  The Lead it is sent to, if the number is one.
     *
     * @throws PDOException Nothing may be sent then.
     */
    public function execute(Conversation $conversation, string $content, MessageAuthor $author, ?Lead $lead = null): Message
    {
        $data = new MessageData(
            // New for every attempt, in the form the gateway accepts.
            whatsapp_message_id: '3EB0'.strtoupper(bin2hex(random_bytes(9))),
            direction: MessageDirection::OUTBOUND,
            type: MessageType::TEXT,
            content: $content,
            // When the send starts: the other side's reply may precede the gateway's answer.
            sent_at: now()->toImmutable(),
            author: $author,
            lead_id: $lead?->id,
            status: MessageStatus::UNCONFIRMED,
        );

        return $this->retryOnDatabaseLock(fn (): Message => DB::transaction(function () use ($conversation, $data): Message {
            // Refreshed, as a rolled back attempt leaves the instance ahead of the database.
            $message = $this->recordMessage->execute($conversation->refresh(), $data);

            if ($data->lead_id !== null) {
                $conversation->update(['lead_id' => $data->lead_id]);
            }

            if ($conversation->wasRecentlyCreated) {
                $conversation->update(['opened_by_message_id' => $message->id]);
            }

            return $message;
        }));
    }
}
