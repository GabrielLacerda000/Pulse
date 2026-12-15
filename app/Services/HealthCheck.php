<?php

namespace App\Services;

use App\Enums\CampaignStatus;
use App\Enums\FollowUpBatchStatus;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Enums\PulseWppErrorCode;
use App\Enums\ResponseMode;
use App\Models\AgentSetting;
use App\Models\Campaign;
use App\Models\Conversation;
use App\Models\FollowUpBatch;
use App\Models\Message;
use Illuminate\Database\Eloquent\Collection;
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
     * A disconnected gateway only matters while something is sending, which
     * includes an Agent left to answer on its own. A connected one is degraded
     * only when it rejects the Agent in more than one Conversation: a single
     * rejection is that number's, and already asks for the User. Looks across
     * all owners (withoutGlobalScopes) by design: the check is system-wide, not
     * per User. Uses the quiet probe so the check stays out of the WhatsApp
     * call log.
     */
    private function gateway(): HealthCheckResult
    {
        return $this->guarded(function (): HealthCheckResult {
            $failedSends = $this->failedAgentSends();

            $isSending = $failedSends->isNotEmpty()
                || Campaign::withoutGlobalScopes()->where('status', CampaignStatus::RUNNING)->exists()
                || FollowUpBatch::withoutGlobalScopes()->where('status', FollowUpBatchStatus::RUNNING)->exists()
                || $this->isAgentAnsweringOnItsOwn();

            if (! $isSending) {
                return new HealthCheckResult(true, 'nothing sending');
            }

            if (! $this->gateway->probeConnected()) {
                return new HealthCheckResult(false, 'disconnected while sending');
            }

            // Connection errors are over once the gateway is back.
            $rejectedConversations = $failedSends
                ->whereNotIn('error_code', [
                    PulseWppErrorCode::WHATSAPP_NOT_CONNECTED,
                    PulseWppErrorCode::WHATSAPP_AUTH_REQUIRED,
                    PulseWppErrorCode::PROVIDER_UNAVAILABLE,
                    PulseWppErrorCode::PROVIDER_UNREACHABLE,
                ])
                ->unique('conversation_id')
                ->count();

            return $rejectedConversations > 1
                ? new HealthCheckResult(false, 'Agent sends failing')
                : new HealthCheckResult(true, 'connected');
        });
    }

    /**
     * Whether the gateway's owner has a configured Agent in automatic mode, by
     * default or in any Lead's Conversation. It may send at any moment.
     */
    private function isAgentAnsweringOnItsOwn(): bool
    {
        return AgentSetting::withoutGlobalScopes()->get()->contains(
            fn (AgentSetting $setting): bool => $this->gateway->ownsConnection($setting->user_id)
                && $setting->isConfigured()
                && ($setting->default_response_mode === ResponseMode::AUTOMATIC
                    || Conversation::withoutGlobalScopes()
                        ->where('user_id', $setting->user_id)
                        ->whereNotNull('lead_id')
                        ->where('response_mode', ResponseMode::AUTOMATIC)
                        ->exists()),
        );
    }

    /**
     * The Agent's recent sends that failed since its last one to go through.
     *
     * @return Collection<int, Message>
     */
    private function failedAgentSends(): Collection
    {
        return Message::withoutGlobalScopes()
            ->where('author', MessageAuthor::AGENT)
            ->where('sent_at', '>=', now()->subMinutes((int) config('health.agent_send_window_minutes')))
            ->latest('sent_at')
            ->latest('id')
            ->get(['conversation_id', 'status', 'error_code'])
            ->takeWhile(fn (Message $message): bool => $message->status === MessageStatus::FAILED);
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
