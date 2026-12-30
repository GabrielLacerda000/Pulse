<?php

namespace App\Models;

use App\Enums\FollowUpStatus;
use App\Enums\MessageStatus;
use App\Enums\PulseWppErrorCode;
use App\Models\Scopes\FollowUpOwnerScope;
use Carbon\CarbonImmutable;
use Database\Factories\FollowUpFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Cadence step sent, or to be sent, to one Lead within a batch. The phone and
 * text are fixed when the batch starts: they are what the user previewed.
 *
 * @property int $follow_up_batch_id
 * @property int|null $lead_id
 * @property string $company_name
 * @property string $phone
 * @property int $step Position of the Cadence step, as in LeadCadence::$steps_sent.
 * @property CarbonImmutable $due_on
 * @property string $content
 * @property FollowUpStatus $status
 * @property PulseWppErrorCode|null $error_code
 * @property CarbonImmutable|null $sent_at When it was handed to the gateway.
 * @property int|null $message_id The message of the attempt, so null means the gateway was not called.
 */
#[ScopedBy([FollowUpOwnerScope::class])]
class FollowUp extends Model
{
    /** @use HasFactory<FollowUpFactory> */
    use HasFactory;

    protected $fillable = [
        'follow_up_batch_id',
        'lead_id',
        'company_name',
        'phone',
        'step',
        'due_on',
        'content',
        'status',
        'error_code',
        'sent_at',
        'message_id',
    ];

    protected function casts(): array
    {
        return [
            'step' => 'integer',
            'due_on' => 'date',
            'status' => FollowUpStatus::class,
            'error_code' => PulseWppErrorCode::class,
            'sent_at' => 'datetime',
        ];
    }

    /**
     * The User's Follow-ups that went out on the current business day.
     *
     * @param  Builder<FollowUp>  $query
     * @return Builder<FollowUp>
     */
    public function scopeSentToday(Builder $query, int $userId): Builder
    {
        return $query
            ->whereHas('batch', fn (Builder $query) => $query->where('user_id', $userId))
            ->whereIn('status', FollowUpStatus::countingAsSent())
            ->where('sent_at', '>=', self::startOfBusinessDay());
    }

    /**
     * The User's Follow-ups sent, or that failed, on the current business day.
     *
     * @param  Builder<FollowUp>  $query
     * @return Builder<FollowUp>
     */
    public function scopeAttemptedToday(Builder $query, int $userId): Builder
    {
        return $query
            ->whereHas('batch', fn (Builder $query) => $query->where('user_id', $userId))
            ->whereIn('status', [...FollowUpStatus::countingAsSent(), FollowUpStatus::FAILED])
            ->where('updated_at', '>=', self::startOfBusinessDay());
    }

    /**
     * The unconfirmed ones whose message has since been reported sent.
     *
     * @param  Builder<FollowUp>  $query
     */
    #[Scope]
    protected function reportedSent(Builder $query): void
    {
        $query->where('status', FollowUpStatus::UNCONFIRMED)
            ->whereHas('message', fn (Builder $query) => $query->where('status', MessageStatus::SENT));
    }

    /**
     * In UTC, as timestamps are stored.
     */
    private static function startOfBusinessDay(): CarbonImmutable
    {
        return now()->toImmutable()->setTimezone((string) config('app.business_timezone'))->startOfDay()->utc();
    }

    /**
     * @return BelongsTo<FollowUpBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(FollowUpBatch::class, 'follow_up_batch_id');
    }

    /**
     * Null once the Lead has been deleted.
     *
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
