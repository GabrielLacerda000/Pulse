<?php

namespace App\Models;

use App\Enums\MessageAuthor;
use App\Enums\ResponseMode;
use App\Models\Scopes\ConversationOwnerScope;
use Carbon\CarbonImmutable;
use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Auth;

/**
 * @property int $user_id
 * @property int|null $lead_id
 * @property string $phone
 * @property string $channel
 * @property CarbonImmutable|null $last_message_at
 * @property ResponseMode|null $response_mode
 * @property int|null $handed_back_message_id
 * @property int|null $agent_handled_message_id
 */
#[ScopedBy([ConversationOwnerScope::class])]
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::creating(function (Conversation $conversation): void {
            $conversation->user_id ??= (int) Auth::id();
        });
    }

    protected $fillable = [
        'lead_id',
        'phone',
        'channel',
        'last_message_at',
        'response_mode',
        'handed_back_message_id',
        'agent_handled_message_id',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'response_mode' => ResponseMode::class,
        ];
    }

    /**
     * A reply by the User, from Pulse or the phone, makes the Conversation
     * manual until handed back. Read from the messages rather than stored, so
     * an echo first taken for a phone reply stops counting once the sending
     * code claims it.
     */
    public function isTakenOver(): bool
    {
        return $this->messages()
            ->where('author', MessageAuthor::USER)
            ->where('id', '>', $this->handed_back_message_id ?? 0)
            ->exists();
    }

    /**
     * @param  ResponseMode  $default  The User's default mode.
     */
    public function effectiveResponseMode(ResponseMode $default): ResponseMode
    {
        return $this->isTakenOver() ? ResponseMode::MANUAL : $this->response_mode ?? $default;
    }

    /**
     * @param  ResponseMode|null  $mode  Null follows the User's default.
     */
    public function changeResponseMode(?ResponseMode $mode): void
    {
        $this->update([
            'response_mode' => $mode,
            'handed_back_message_id' => $this->messages()->max('id'),
        ]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * By the time it was written, not delivered: the gateway guarantees no order.
     *
     * @return HasOne<Message, $this>
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany(['sent_at', 'id']);
    }
}
