<?php

namespace App\Data;

use App\Enums\MessageAuthor;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\PulseWppErrorCode;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * A message to store in a Conversation.
 */
final class MessageData extends Data
{
    /**
     * @param  string|null  $whatsapp_message_id  Null when a send failed.
     * @param  CarbonImmutable  $sent_at  When it was written, or when Pulse started sending it.
     */
    public function __construct(
        public readonly ?string $whatsapp_message_id,
        public readonly MessageDirection $direction,
        public readonly MessageType $type,
        public readonly ?string $content,
        public readonly CarbonImmutable $sent_at,
        public readonly ?MessageAuthor $author = null,
        public readonly ?string $webhook_event_id = null,
        public readonly ?int $lead_id = null,
        public readonly MessageStatus $status = MessageStatus::SENT,
        public readonly ?PulseWppErrorCode $error_code = null,
    ) {}
}
