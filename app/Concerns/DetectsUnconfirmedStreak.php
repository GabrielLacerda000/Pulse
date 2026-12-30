<?php

namespace App\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A gateway that stops confirming is not the isolated doubtful send ADR 0011
 * covers: after a few in a row, a run stops instead of counting every remaining
 * one as sent.
 */
trait DetectsUnconfirmedStreak
{
    private const int UNCONFIRMED_STREAK_LIMIT = 3;

    /**
     * @param  HasMany<covariant \Illuminate\Database\Eloquent\Model, covariant \Illuminate\Database\Eloquent\Model>  $attempts  Only those already settled.
     */
    private function hasUnconfirmedStreak(HasMany $attempts): bool
    {
        $latest = $attempts->orderByDesc('id')->limit(self::UNCONFIRMED_STREAK_LIMIT)->pluck('status');

        return $latest->count() === self::UNCONFIRMED_STREAK_LIMIT
            && $latest->every(fn (mixed $status): bool => $status->value === 'unconfirmed');
    }
}
