<?php

namespace App\Concerns;

use Closure;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * For Jobs and Commands that touch user-owned models. The owner global scopes
 * only filter when a user is authenticated, so this authenticates the owner of
 * the record being worked on for the duration of the callback.
 *
 * The previous state is restored afterwards: a queue worker is long-lived, and
 * a leftover user would leak into the next job it processes.
 */
trait RunsAsOwner
{
    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     *
     * @throws RuntimeException when the owner does not exist, rather than running unscoped.
     */
    protected function runAsOwner(int $userId, Closure $callback): mixed
    {
        $previousUser = Auth::user();

        // Retried because the lookup can hit a busy SQLite database, and is safe to repeat.
        if (retry(3, fn () => Auth::onceUsingId($userId), 200) === false) {
            throw new RuntimeException("Cannot run as missing user [{$userId}].");
        }

        try {
            return $callback();
        } finally {
            $previousUser === null ? Auth::forgetUser() : Auth::setUser($previousUser);
        }
    }
}
