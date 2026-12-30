<?php

namespace App\Enums;

/**
 * What Pulse knows of whether a message went out. Delivery and read receipts
 * are not tracked. A status only ever moves out of unconfirmed (ADR 0011).
 */
enum MessageStatus: string
{
    case SENT = 'sent';
    case FAILED = 'failed';
    /** Handed to WhatsApp without Pulse learning whether it went out. */
    case UNCONFIRMED = 'unconfirmed';

    /**
     * The one definition of "counts as sent", for every automatic rule.
     *
     * @return list<self>
     */
    public static function countingAsSent(): array
    {
        return [self::SENT, self::UNCONFIRMED];
    }

    public function countsAsSent(): bool
    {
        return in_array($this, self::countingAsSent(), true);
    }
}
