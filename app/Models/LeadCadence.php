<?php

namespace App\Models;

use App\Enums\CadenceStatus;
use App\Models\Scopes\LeadCadenceOwnerScope;
use Carbon\CarbonImmutable;
use Database\Factories\LeadCadenceFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * One Lead's position in its owner's Cadence. There is never more than one
 * Follow-up pending: the one due on `next_follow_up_on`, for the step at
 * position `steps_sent`. Its date counts from `step_anchor_on`, the day of the
 * previous step (or of the first message). Dates are business-timezone days.
 *
 * @property int $lead_id
 * @property CadenceStatus $status
 * @property int $steps_sent
 * @property CarbonImmutable|null $step_anchor_on
 * @property CarbonImmutable|null $next_follow_up_on
 * @property CarbonImmutable|null $first_contact_at
 * @property CarbonImmutable|null $last_contact_at
 * @property CarbonImmutable|null $ended_at
 * @property int|null $resumed_after_message_id
 * @property bool $is_automatic Chosen for automatic sending on its own, see FollowUpSetting::covers().
 */
#[ScopedBy([LeadCadenceOwnerScope::class])]
class LeadCadence extends Model
{
    /** @use HasFactory<LeadCadenceFactory> */
    use HasFactory;

    protected $fillable = [
        'lead_id',
        'status',
        'steps_sent',
        'step_anchor_on',
        'next_follow_up_on',
        'first_contact_at',
        'last_contact_at',
        'ended_at',
        'is_automatic',
        'resumed_after_message_id',
    ];

    protected $attributes = [
        'steps_sent' => 0,
        'is_automatic' => false,
    ];

    protected function casts(): array
    {
        return [
            'status' => CadenceStatus::class,
            'steps_sent' => 'integer',
            'step_anchor_on' => 'date',
            'next_follow_up_on' => 'date',
            'first_contact_at' => 'datetime',
            'last_contact_at' => 'datetime',
            'ended_at' => 'datetime',
            'is_automatic' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * Cadences whose pending Follow-up is for today or overdue.
     *
     * @param  Builder<LeadCadence>  $query
     * @return Builder<LeadCadence>
     */
    public function scopeDue(Builder $query): Builder
    {
        return $query
            ->where('status', CadenceStatus::ACTIVE)
            ->whereDate('next_follow_up_on', '<=', self::businessDate(now()->toImmutable()));
    }

    /**
     * The calendar day an instant falls on for the business, as a date.
     */
    public static function businessDate(CarbonImmutable $instant): CarbonImmutable
    {
        return CarbonImmutable::parse($instant->setTimezone((string) config('app.business_timezone'))->toDateString());
    }

    /**
     * Days between the previous step and the pending one, or null when every
     * step has been sent.
     *
     * @param  Collection<int, CadenceStep>  $steps  Ordered by day.
     */
    public function daysToNextStep(Collection $steps): ?int
    {
        $next = $steps->get($this->steps_sent);

        if ($next === null) {
            return null;
        }

        $previousDay = $this->steps_sent === 0 ? 1 : $steps->get($this->steps_sent - 1)->day;

        return $next->day - $previousDay;
    }

    /**
     * Sets, without saving, when the pending Follow-up is due. A weekend date
     * moves to the following business day.
     *
     * @param  Collection<int, CadenceStep>  $steps  Ordered by day.
     */
    public function scheduleNextFollowUp(Collection $steps): void
    {
        $days = $this->daysToNextStep($steps);

        if ($days === null || $this->step_anchor_on === null) {
            $this->next_follow_up_on = null;

            return;
        }

        $dueOn = $this->step_anchor_on->addDays($days);

        $this->next_follow_up_on = $dueOn->isWeekend() ? $dueOn->nextWeekday() : $dueOn;
    }
}
