<?php

namespace App\Models;

use App\Enums\LeadStatus;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Enums\ResponseMode;
use App\Models\Scopes\ConversationOwnerScope;
use Carbon\CarbonImmutable;
use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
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
 * @property CarbonImmutable|null $attention_requested_at
 * @property string|null $attention_reason
 * @property int|null $attention_message_id
 * @property LeadStatus|null $lead_status_before_reply
 * @property int|null $read_message_id
 * @property int|null $opened_by_message_id The send attempt it was opened for, if it was.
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
        'attention_requested_at',
        'attention_reason',
        'attention_message_id',
        'lead_status_before_reply',
        'read_message_id',
        'opened_by_message_id',
    ];

    /**
     * An answered request stays in these columns, so pages read the
     * `attentionRequest` relation instead.
     */
    protected $hidden = [
        'attention_requested_at',
        'attention_reason',
        'attention_message_id',
        'read_message_id',
        'opened_by_message_id',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'response_mode' => ResponseMode::class,
            'attention_requested_at' => 'datetime',
            'lead_status_before_reply' => LeadStatus::class,
            'opened_by_message_id' => 'integer',
        ];
    }

    /**
     * Every Lead messaged on this number: several can share it.
     *
     * @return array<int, int>
     */
    public function messagedLeadIds(): array
    {
        return $this->messages()
            ->whereNotNull('lead_id')
            ->distinct()
            ->pluck('lead_id')
            ->push($this->lead_id)
            ->filter()
            ->unique()
            ->values()
            ->all();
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
     * The mode chosen for this Conversation, or null while it follows the
     * User's default.
     */
    public function selectedResponseMode(): ?ResponseMode
    {
        return $this->isTakenOver() ? ResponseMode::MANUAL : $this->response_mode;
    }

    /**
     * @param  ResponseMode  $default  The User's default mode.
     */
    public function effectiveResponseMode(ResponseMode $default): ResponseMode
    {
        return $this->selectedResponseMode() ?? $default;
    }

    /**
     * @param  ResponseMode|null  $mode  Null follows the User's default.
     */
    public function changeResponseMode(?ResponseMode $mode): void
    {
        $this->resolveAttention();

        $this->update([
            'response_mode' => $mode,
            'handed_back_message_id' => $this->messages()->max('id'),
        ]);
    }

    /**
     * The Conversation turns manual: the Agent stays out until the User picks
     * a mode again.
     */
    public function requestAttention(string $reason): void
    {
        $this->update([
            'response_mode' => ResponseMode::MANUAL,
            'attention_requested_at' => now(),
            'attention_reason' => $reason,
            'attention_message_id' => $this->messages()->max('id') ?? 0,
        ]);
    }

    /**
     * What the Lead wrote while the request was open was for the User, so the
     * Agent will not go back to it.
     */
    public function resolveAttention(): void
    {
        if (! $this->attentionRequest()->exists()) {
            return;
        }

        $latestMessageId = $this->messages()->max('id');

        $this->update([
            'attention_requested_at' => null,
            'attention_reason' => null,
            'attention_message_id' => null,
            'agent_handled_message_id' => $latestMessageId,
        ]);

        // Nor when a draft still pending is superseded later.
        $this->suggestion()->update(['previous_handled_message_id' => $latestMessageId]);
    }

    /**
     * Conversations with an open Attention request. A reply by the User that
     * went out answers it. Read from the messages for the same reason as
     * {@see self::isTakenOver()}.
     *
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function needingAttention(Builder $query): void
    {
        $query->whereNotNull('conversations.attention_requested_at')
            ->whereDoesntHave('messages', fn (Builder $query) => $query
                ->where('author', MessageAuthor::USER)
                ->whereIn('status', MessageStatus::countingAsSent())
                ->whereColumn('messages.id', '>', 'conversations.attention_message_id'));
    }

    /**
     * The open Attention request, if any, as its `reason`.
     *
     * @return HasOne<Conversation, $this>
     */
    public function attentionRequest(): HasOne
    {
        return $this->hasOne(self::class, 'id', 'id')
            ->needingAttention()
            ->select(['conversations.id', 'conversations.attention_reason as reason']);
    }

    /**
     * The User has seen everything the Conversation has so far.
     */
    public function markAsRead(): void
    {
        $this->markReadUpTo($this->messages()->max('id'));
    }

    /**
     * The User answered from the phone. What the other side wrote after that
     * is still unseen, even when the gateway reported it first.
     */
    public function markReadByPhoneReply(Message $reply): void
    {
        $firstWrittenAfter = $this->replies()->where('sent_at', '>', $reply->sent_at)->min('id');

        $this->markReadUpTo($firstWrittenAfter === null ? $reply->id : min($reply->id, $firstWrittenAfter - 1));
    }

    private function markReadUpTo(?int $messageId): void
    {
        if ($messageId > $this->read_message_id) {
            $this->update(['read_message_id' => $messageId]);
        }
    }

    /**
     * Keeps the Agent's reply for the User to approve. Call it on the instance
     * read before the pending messages were marked as handled.
     */
    public function suggest(string $content, bool $isOptOutConfirmation = false): void
    {
        // Replaced rather than updated, so an approval of the old draft misses.
        $this->suggestion()->delete();
        $this->suggestion()->create([
            'content' => $content,
            'previous_handled_message_id' => $this->agent_handled_message_id,
            'is_opt_out_confirmation' => $isOptOutConfirmation,
        ]);
    }

    /**
     * A newer message from the Lead makes the draft stale: it is dropped and
     * the messages it answered await an answer again.
     */
    public function supersedeSuggestion(): void
    {
        $suggestion = $this->suggestion()->first();

        if ($suggestion === null) {
            return;
        }

        $this->update(['agent_handled_message_id' => $suggestion->previous_handled_message_id]);
        $suggestion->delete();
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
     * What the other side said, leaving out its automated greetings.
     *
     * @return HasMany<Message, $this>
     */
    public function replies(): HasMany
    {
        return $this->messages()->replies();
    }

    /**
     * Replies the User has not seen, in any Response mode.
     *
     * @return HasMany<Message, $this>
     */
    public function unreadReplies(): HasMany
    {
        return $this->replies()->whereRaw('messages.id > coalesce(conversations.read_message_id, 0)');
    }

    /**
     * @return HasOne<Suggestion, $this>
     */
    public function suggestion(): HasOne
    {
        return $this->hasOne(Suggestion::class);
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
