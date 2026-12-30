<?php

namespace App\Enums;

enum CampaignRecipientStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case SENT = 'sent';
    case FAILED = 'failed';
    /** May have gone out, see MessageStatus::UNCONFIRMED. Never retried. */
    case UNCONFIRMED = 'unconfirmed';
    /** Never attempted, see CampaignRecipientSkipReason. */
    case SKIPPED = 'skipped';

    /**
     * The statuses of MessageStatus::countingAsSent(), for recipients.
     *
     * @return list<self>
     */
    public static function countingAsSent(): array
    {
        return [self::SENT, self::UNCONFIRMED];
    }

    public static function fromMessageStatus(MessageStatus $status): self
    {
        return match ($status) {
            MessageStatus::SENT => self::SENT,
            MessageStatus::FAILED => self::FAILED,
            MessageStatus::UNCONFIRMED => self::UNCONFIRMED,
        };
    }
}
