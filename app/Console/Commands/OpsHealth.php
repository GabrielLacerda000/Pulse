<?php

namespace App\Console\Commands;

use App\Concerns\LogsStructuredEvents;
use App\Services\HealthCheck;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Checks the operational health every five minutes (see routes/console.php).
 * Only a change of state is logged, so a long outage is one event, not one per run.
 */
#[Signature('ops:health')]
#[Description('Check scheduler, queue, failed jobs, database and WhatsApp gateway; exits non-zero when degraded')]
class OpsHealth extends Command
{
    use LogsStructuredEvents;

    private const string DEGRADED_KEY = 'ops:health-degraded';

    public function handle(HealthCheck $healthCheck): int
    {
        $report = $healthCheck->run();
        $wasDegraded = $this->wasDegraded();

        if (! $report->healthy()) {
            $failing = $report->failing();

            if (! $wasDegraded) {
                $this->logEvent('ops.health.degraded', ['failing' => $failing], 'error');
            }

            $this->rememberDegraded(true);
            $this->error('Degraded: '.implode(', ', $failing));

            return self::FAILURE;
        }

        if ($wasDegraded) {
            $this->logEvent('ops.health.recovered');
        }

        $this->rememberDegraded(false);
        $this->info('Healthy');

        return self::SUCCESS;
    }

    /**
     * A broken cache must not stop the command: it reads as "was healthy".
     */
    private function wasDegraded(): bool
    {
        try {
            return (bool) Cache::get(self::DEGRADED_KEY, false);
        } catch (Throwable) {
            return false;
        }
    }

    private function rememberDegraded(bool $degraded): void
    {
        try {
            $degraded ? Cache::forever(self::DEGRADED_KEY, true) : Cache::forget(self::DEGRADED_KEY);
        } catch (Throwable) {
            // Without the cache the next run simply logs the state change again.
        }
    }
}
