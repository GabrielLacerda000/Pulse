<?php

namespace App\Models;

use App\Enums\MessageAuthor;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\PulseWppErrorCode;
use App\Models\Scopes\MessageOwnerScope;
use Carbon\CarbonImmutable;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $conversation_id
 * @property string|null $whatsapp_message_id
 * @property MessageDirection $direction
 * @property MessageAuthor|null $author
 * @property MessageType $type
 * @property string|null $content
 * @property CarbonImmutable $sent_at
 * @property int|null $lead_id
 * @property MessageStatus $status
 * @property PulseWppErrorCode|null $error_code
 * @property bool $is_automated_greeting
 * @property-read string|null $media_label
 */
#[ScopedBy([MessageOwnerScope::class])]
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    protected $fillable = [
        'conversation_id',
        'whatsapp_message_id',
        'webhook_event_id',
        'direction',
        'author',
        'type',
        'content',
        'sent_at',
        'lead_id',
        'status',
        'error_code',
        'is_automated_greeting',
    ];

    protected $attributes = [
        'status' => MessageStatus::SENT->value,
        'is_automated_greeting' => false,
    ];

    protected $hidden = [
        'webhook_event_id',
        'whatsapp_message_id',
    ];

    protected $appends = [
        'media_label',
    ];

    protected function casts(): array
    {
        return [
            'direction' => MessageDirection::class,
            'author' => MessageAuthor::class,
            'type' => MessageType::class,
            'sent_at' => 'datetime',
            'status' => MessageStatus::class,
            'error_code' => PulseWppErrorCode::class,
            'is_automated_greeting' => 'boolean',
        ];
    }

    /**
     * What the other side said, leaving out its automated greetings.
     *
     * @param  Builder<Message>  $query
     */
    #[Scope]
    protected function replies(Builder $query): void
    {
        $query->where('direction', MessageDirection::INBOUND)
            ->where('is_automated_greeting', false);
    }

    /**
     * Sent, or unconfirmed: what every automatic rule treats as sent.
     *
     * @param  Builder<Message>  $query
     */
    #[Scope]
    protected function countedAsSent(Builder $query): void
    {
        $query->whereIn($query->qualifyColumn('status'), MessageStatus::countingAsSent());
    }

    /**
     * Outbound messages that count as sent and were not the Agent's.
     *
     * @param  Builder<Message>  $query
     */
    #[Scope]
    protected function sentByOthersThanTheAgent(Builder $query): void
    {
        $query->where('direction', MessageDirection::OUTBOUND)
            ->countedAsSent()
            ->where(fn (Builder $query) => $query
                ->whereNull('author')
                ->orWhere('author', '!=', MessageAuthor::AGENT));
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * The Lead the message was sent to. Several can share the Conversation's number.
     *
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function mediaLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->type->mediaLabel($this->direction),
        );
    }
}
