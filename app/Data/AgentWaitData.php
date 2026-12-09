<?php

namespace App\Data;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * Where the Agent is in its wait before answering a Conversation. The server's
 * own clock is sent along, so the page does not trust the browser's.
 */
final class AgentWaitData extends Data
{
    public function __construct(
        public readonly CarbonImmutable $startedAt,
        public readonly CarbonImmutable $dueAt,
        public readonly CarbonImmutable $serverNow,
    ) {}
}
