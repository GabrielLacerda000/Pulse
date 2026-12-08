<?php

namespace App\Data;

use App\Enums\AgentOutcome;
use Spatie\LaravelData\Data;

/**
 * The Agent's structured answer.
 */
class AgentOutcomeData extends Data
{
    public function __construct(
        public readonly AgentOutcome $outcome,
        /** The message for the Lead; never blank when the outcome is a reply. */
        public readonly ?string $reply = null,
        /** Why the User is needed. */
        public readonly ?string $reason = null,
    ) {}
}
