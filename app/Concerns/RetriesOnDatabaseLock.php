<?php

namespace App\Concerns;

use Closure;
use Illuminate\Database\QueryException;
use Throwable;

/**
 * Retries a write on SQLite's transient "database is locked" error (see
 * docs/adr/0004-retry-sqlite-lock-errors-in-send-campaign-job.md).
 */
trait RetriesOnDatabaseLock
{
    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    protected function retryOnDatabaseLock(Closure $callback): mixed
    {
        return retry(
            3,
            $callback,
            200,
            fn (Throwable $exception) => $exception instanceof QueryException
                && str_contains($exception->getMessage(), 'database is locked'),
        );
    }
}
