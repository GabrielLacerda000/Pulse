<?php

namespace App\Enums;

enum LeadStatus: string
{
    case NEW = 'new';
    case CONTACTED = 'contacted';
    case CONVERSATION = 'conversation';
    case MEETING = 'meeting';
    case PROPOSAL = 'proposal';
    case WON = 'won';
    case LOST = 'lost';

    /**
     * Whether the pipeline ends here, won or lost.
     */
    public function isClosed(): bool
    {
        return $this === self::WON || $this === self::LOST;
    }
}
