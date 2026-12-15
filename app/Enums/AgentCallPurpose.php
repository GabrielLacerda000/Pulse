<?php

namespace App\Enums;

/**
 * What a call to the Agent's provider is for, logged with its token counts so
 * the cost of each kind can be summed.
 */
enum AgentCallPurpose: string
{
    /** Answering a Lead, or drafting the answer. */
    case REPLY = 'reply';

    /** Only looking for a detection, in a Conversation the Agent is not answering. */
    case DETECTION = 'detection';

    case KEY_TEST = 'key_test';
}
