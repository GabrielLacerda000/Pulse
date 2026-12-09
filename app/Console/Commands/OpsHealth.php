<?php

namespace App\Console\Commands;

use App\Concerns\LogsStructuredEvents;
use App\Services\HealthCheck;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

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
        $wasDegraded = (bool) Cache::get(self::DEGRADED_KEY, false);

        if (! $report->healthy()) {
            $failing = collect($report->checks)->reject(fn ($check): bool => $check->healthy)->keys()->all();

            if (! $wasDegraded) {
                $this->logEvent('ops.health.degraded', ['failing' => $failing], 'error');
            }

            Cache::forever(self::DEGRADED_KEY, true);
            $this->error('Degraded: '.implode(', ', $failing));

            return self::FAILURE;
        }

        if ($wasDegraded) {
            $this->logEvent('ops.health.recovered');
        }

        Cache::forget(self::DEGRADED_KEY);
        $this->info('Healthy');

        return self::SUCCESS;
    }
}
