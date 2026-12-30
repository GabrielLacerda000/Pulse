<?php

namespace App\Actions;

use App\Enums\CampaignRecipientStatus;
use App\Enums\FollowUpStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\CampaignRecipient;
use App\Models\FollowUp;
use App\Models\Message;
use Illuminate\Support\Facades\DB;

/**
 * Applies the gateway's report of a message Pulse recorded as unconfirmed: it
 * becomes sent. Must run as the gateway's owner.
 *
 * What counting it as sent already did is safe to apply again, and is applied
 * here for a send that was interrupted before it could (ADR 0011).
 */
final class ConfirmSentMessageAction
{
    public function __construct(private readonly ApplySentMessageAction $applySentMessage) {}

    /**
     * @return Message|null Null when no unconfirmed message has this id.
     */
    public function execute(string $whatsappMessageId, string $eventId): ?Message
    {
        return DB::transaction(function () use ($whatsappMessageId, $eventId): ?Message {
            $message = Message::query()
                ->where('whatsapp_message_id', $whatsappMessageId)
                ->where('direction', MessageDirection::OUTBOUND)
                ->where('status', MessageStatus::UNCONFIRMED)
                ->first();

            if ($message === null) {
                return null;
            }

            $message->update(['status' => MessageStatus::SENT, 'webhook_event_id' => $eventId]);

            CampaignRecipient::query()
                ->where('message_id', $message->id)
                ->where('status', CampaignRecipientStatus::UNCONFIRMED)
                ->update(['status' => CampaignRecipientStatus::SENT]);
            FollowUp::query()->where('message_id', $message->id)->reportedSent()->update(['status' => FollowUpStatus::SENT]);

            $this->applySentMessage->execute($message->conversation()->firstOrFail(), $message);

            return $message;
        });
    }
}
