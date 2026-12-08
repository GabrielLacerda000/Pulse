<?php

namespace App\Enums;

/**
 * What the Agent decided to do with the Lead's latest messages.
 */
enum AgentOutcome: string
{
    case REPLY = 'reply';
    case NEEDS_ATTENTION = 'needs_attention';
    case AUTOMATED_GREETING = 'automated_greeting';
    case OPT_OUT_REQUEST = 'opt_out_request';
}
