<?php

namespace App\Models;

use App\Models\Scopes\FollowUpSettingOwnerScope;
use Carbon\CarbonImmutable;
use Database\Factories\FollowUpSettingFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * A User's single set of automatic Follow-up settings. A User that never saved
 * them gets the defaults, with automatic sending off for all Leads. Times are
 * "H:i" in the business timezone.
 *
 * @property int $user_id
 * @property bool $automatic_for_all
 * @property string $start_time
 * @property string $end_time
 * @property int $daily_limit
 */
#[ScopedBy([FollowUpSettingOwnerScope::class])]
class FollowUpSetting extends Model
{
    /** @use HasFactory<FollowUpSettingFactory> */
    use HasFactory;

    protected $fillable = [
        'automatic_for_all',
        'start_time',
        'end_time',
        'daily_limit',
    ];

    protected $attributes = [
        'automatic_for_all' => false,
        'start_time' => '09:00',
        'end_time' => '18:00',
        'daily_limit' => FollowUpBatch::DEFAULT_DAILY_LIMIT,
    ];

    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::creating(function (FollowUpSetting $setting): void {
            $setting->user_id ??= (int) Auth::id();
        });
    }

    protected function casts(): array
    {
        return [
            'automatic_for_all' => 'boolean',
            'daily_limit' => 'integer',
        ];
    }

    /**
     * The User's saved settings, or unsaved defaults.
     */
    public static function forUser(int $userId): self
    {
        return self::query()->where('user_id', $userId)->first() ?? new self;
    }

    /**
     * Whether automatic sending applies to the Lead of this Cadence.
     */
    public function covers(LeadCadence $cadence): bool
    {
        return $this->automatic_for_all || $cadence->is_automatic;
    }

    /**
     * Weekdays only, from the start time up to but not including the end time.
     */
    public function isWindowOpen(CarbonImmutable $instant): bool
    {
        $local = $instant->setTimezone((string) config('app.business_timezone'));
        $time = $local->format('H:i');

        return $local->isWeekday() && $time >= $this->start_time && $time < $this->end_time;
    }
}
