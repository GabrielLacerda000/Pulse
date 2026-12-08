<?php

namespace App\Enums;

/**
 * Who answers a Conversation.
 */
enum ResponseMode: string
{
    case AUTOMATIC = 'automatic';
    case SUGGESTION = 'suggestion';
    case MANUAL = 'manual';
}
