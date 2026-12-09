<?php

namespace App\Services;

use App\Enums\CampaignStatus;
use App\Enums\FollowUpBatchStatus;
use App\Models\Campaign;
use App\Models\FollowUpBatch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runs the operational health checks (scheduler heartbeat, queue, failed jobs,
 * database, WhatsApp gateway). Shared by `ops:health` and the health route.
 */
class HealthCheck
{
    public const string HEARTBEAT_KEY = 'ops:scheduler-heartbeat';

    public function __construct(private readonly PulseWppClient $gateway) {}

    /**
     * Called by the every-minute scheduled command to prove the scheduler is alive.
     */
    public static function recordSchedulerHeartbeat(): void
    {
        Cache::forever(self::HEARTBEAT_KEY, now()->timestamp);
    }

    public function run(): HealthReport
    {
        return new HealthReport([
            'scheduler' => $this->scheduler(),
            'queue' => $this->queue(),
            'failed_jobs' => $this->failedJobs(),
            'database' => $this->database(),
            'gateway' => $this->gateway(),
        ]);
    }

    private function scheduler(): HealthCheckResult
    {
        return $this->guarded(function (): HealthCheckResult {
            $beatAt = Cache::get(self::HEARTBEAT_KEY);

            if ($beatAt === null) {
                return new HealthCheckResult(false, 'no heartbeat recorded');
            }

            $ageMinutes = (now()->getTimestamp() - (int) $beatAt) / 60;

            return new HealthCheckResult(
                $ageMinutes <= (int) config('health.scheduler_max_age_minutes'),
                sprintf('last heartbeat %.1f min ago', $ageMinutes),
            );
        });
    }

    private function queue(): HealthCheckResult
    {
        return $this->guarded(function (): HealthCheckResult {
            $oldest = DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<=', now()->timestamp)->min('available_at');
            $waitMinutes = $oldest === null ? 0 : (now()->getTimestamp() - (int) $oldest) / 60;

            return new HealthCheckResult(
                $waitMinutes <= (int) config('health.queue_max_wait_minutes'),
                sprintf('oldest job waiting %.1f min', $waitMinutes),
            );
        });
    }

    private function failedJobs(): HealthCheckResult
    {
        return $this->guarded(function (): HealthCheckResult {
            $count = DB::table('failed_jobs')
                ->where('failed_at', '>=', now()->subMinutes((int) config('health.failed_jobs_window_minutes')))
                ->count();

            return new HealthCheckResult($count === 0, "{$count} failed in window");
        });
    }

    private function database(): HealthCheckResult
    {
        try {
            DB::select('select 1');

            return new HealthCheckResult(true, 'reachable');
        } catch (Throwable) {
            return new HealthCheckResult(false, 'unreachable');
        }
    }

    /**
     * A disconnected gateway only matters while something is sending. Looks across
     * all owners (withoutGlobalScopes) by design: the check is system-wide, not per User.
     * Uses the quiet probe so the check stays out of the WhatsApp call log.
     */
    private function gateway(): HealthCheckResult
    {
        return $this->guarded(function (): HealthCheckResult {
            $isSending = Campaign::withoutGlobalScopes()->where('status', CampaignStatus::RUNNING)->exists()
                || FollowUpBatch::withoutGlobalScopes()->where('status', FollowUpBatchStatus::RUNNING)->exists();

            if (! $isSending) {
                return new HealthCheckResult(true, 'nothing sending');
            }

            $connected = $this->gateway->probeConnected();

            return new HealthCheckResult($connected, $connected ? 'connected' : 'disconnected while sending');
        });
    }

    /**
     * A check that cannot run is degraded. The exception is dropped: its message may carry secrets.
     *
     * @param  callable(): HealthCheckResult  $check
     */
    private function guarded(callable $check): HealthCheckResult
    {
        try {
            return $check();
        } catch (Throwable) {
            return new HealthCheckResult(false, 'check failed');
        }
    }
}
