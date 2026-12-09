<?php

namespace App\Enums;

/**
 * Who noticed an Opt-out.
 */
enum OptOutSource: string
{
    case AGENT = 'agent';
    case USER = 'user';
}
