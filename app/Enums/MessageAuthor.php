<?php

namespace App\Enums;

/**
 * Who wrote an outbound message. Inbound messages have no author: they are
 * the contact's.
 */
enum MessageAuthor: string
{
    case USER = 'user';
    case AGENT = 'agent';
    case CAMPAIGN = 'campaign';
    case FOLLOW_UP = 'follow_up';
}
