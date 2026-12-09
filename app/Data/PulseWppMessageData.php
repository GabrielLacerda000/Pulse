<?php

namespace App\Data;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageType;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * One message as pulse-wpp reports it to the webhook.
 */
class PulseWppMessageData extends Data
{
    public function __construct(
        public readonly string $eventId,
        public readonly string $messageId,
        public readonly string $phone,
        public readonly MessageDirection $direction,
        public readonly ?MessageOrigin $origin,
        public readonly MessageType $type,
        public readonly ?string $text,
        public readonly CarbonImmutable $timestamp,
    ) {}
}
