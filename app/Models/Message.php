<?php

namespace App\Models;

use App\Enums\MessageAuthor;
use App\Enums\MessageDirection;
use App\Enums\MessageType;
use App\Models\Scopes\MessageOwnerScope;
use Carbon\CarbonImmutable;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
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
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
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
