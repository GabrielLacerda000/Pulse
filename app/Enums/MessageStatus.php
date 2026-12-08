<?php

namespace App\Enums;

/**
 * Whether the gateway accepted the message. Delivery and read receipts are not
 * tracked.
 */
enum MessageStatus: string
{
    case SENT = 'sent';
    case FAILED = 'failed';
}
