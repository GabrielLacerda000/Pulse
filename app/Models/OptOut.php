<?php

namespace App\Models;

use App\Actions\BrazilianPhoneVariantsAction;
use App\Models\Scopes\OptOutOwnerScope;
use Carbon\CarbonImmutable;
use Database\Factories\OptOutFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * A number that asked to stop being messaged: Campaigns and Follow-ups skip it
 * until the User undoes it. The number may be written with or without the
 * Brazilian ninth digit, so look it up with forPhones() or covers().
 *
 * @property int $user_id
 * @property string $phone
 * @property array<int, string>|null $previous_lead_statuses
 * @property CarbonImmutable|null $confirmed_at When the Lead got the confirmation.
 */
#[ScopedBy([OptOutOwnerScope::class])]
class OptOut extends Model
{
    /** @use HasFactory<OptOutFactory> */
    use HasFactory;

    protected $fillable = [
        'phone',
        'previous_lead_statuses',
        'confirmed_at',
    ];

    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::creating(function (OptOut $optOut): void {
            $optOut->user_id ??= (int) Auth::id();
        });
    }

    protected function casts(): array
    {
        return [
            'previous_lead_statuses' => 'array',
            'confirmed_at' => 'datetime',
        ];
    }

    /**
     * Whether any of these numbers is opted out for the User.
     *
     * @param  string|null  ...$phones  Digits only, with country code.
     */
    public static function covers(int $userId, ?string ...$phones): bool
    {
        return self::query()->forPhones($userId, ...$phones)->exists();
    }

    /**
     * Every form of the User's opted-out numbers, as keys, to filter many Leads
     * in one query.
     *
     * @return Collection<string, int>
     */
    public static function numbersOf(int $userId): Collection
    {
        $variants = new BrazilianPhoneVariantsAction;

        return self::query()
            ->where('user_id', $userId)
            ->pluck('phone')
            ->flatMap(fn (string $phone): array => $variants->execute($phone))
            ->flip();
    }

    /**
     * @param  Builder<OptOut>  $query
     * @param  string|null  ...$phones  Digits only, with country code.
     */
    #[Scope]
    protected function forPhones(Builder $query, int $userId, ?string ...$phones): void
    {
        $variants = new BrazilianPhoneVariantsAction;

        $query->where('user_id', $userId)->whereIn('phone', collect($phones)
            ->filter()
            ->flatMap(fn (string $phone): array => $variants->execute($phone))
            ->unique()
            ->values()
            ->all());
    }
}
