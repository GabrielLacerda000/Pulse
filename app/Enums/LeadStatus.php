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
     * Whether the Lead has not got as far as talking with the User.
     */
    public function precedesConversation(): bool
    {
        return $this === self::NEW || $this === self::CONTACTED;
    }

    /**
     * Whether the pipeline ends here, won or lost.
     */
    public function isClosed(): bool
    {
        return $this === self::WON || $this === self::LOST;
    }
}
