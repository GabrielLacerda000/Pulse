<?php

namespace App\Models;

use App\Enums\FollowUpBatchStatus;
use App\Enums\FollowUpStatus;
use App\Models\Scopes\FollowUpBatchOwnerScope;
use Carbon\CarbonImmutable;
use Database\Factories\FollowUpBatchFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

/**
 * One run of Follow-up sends, delivered one at a time like a Campaign.
 *
 * @property int $user_id
 * @property FollowUpBatchStatus $status
 * @property int $delay_min_seconds
 * @property int $delay_max_seconds
 * @property bool $is_automatic Started by the schedule, so bound to its window and daily limit.
 * @property CarbonImmutable|null $completed_at
 */
#[ScopedBy([FollowUpBatchOwnerScope::class])]
class FollowUpBatch extends Model
{
    /** @use HasFactory<FollowUpBatchFactory> */
    use HasFactory;

    /** Above this many messages in a day, WhatsApp is likelier to block the number. */
    public const int DEFAULT_DAILY_LIMIT = 30;

    /** The delay automatic batches use, and the one offered to the User. */
    public const int DEFAULT_DELAY_MIN_SECONDS = 30;

    public const int DEFAULT_DELAY_MAX_SECONDS = 90;

    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::creating(function (FollowUpBatch $batch): void {
            $batch->user_id ??= (int) Auth::id();
        });
    }

    protected $fillable = [
        'status',
        'delay_min_seconds',
        'delay_max_seconds',
        'completed_at',
        'is_automatic',
    ];

    protected function casts(): array
    {
        return [
            'status' => FollowUpBatchStatus::class,
            'delay_min_seconds' => 'integer',
            'delay_max_seconds' => 'integer',
            'completed_at' => 'datetime',
            'is_automatic' => 'boolean',
        ];
    }

    /**
     * @return HasMany<FollowUp, $this>
     */
    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class);
    }

    /**
     * @return array{sent: int, failed: int, unconfirmed: int, skipped: int, pending: int, total: int}
     */
    public function progressCounts(): array
    {
        $counts = $this->followUps()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $count = fn (FollowUpStatus $status): int => (int) ($counts[$status->value] ?? 0);

        return [
            'sent' => $count(FollowUpStatus::SENT),
            'failed' => $count(FollowUpStatus::FAILED),
            'unconfirmed' => $count(FollowUpStatus::UNCONFIRMED),
            'skipped' => $count(FollowUpStatus::SKIPPED),
            'pending' => $count(FollowUpStatus::PENDING) + $count(FollowUpStatus::PROCESSING),
            'total' => (int) $counts->sum(),
        ];
    }
}
