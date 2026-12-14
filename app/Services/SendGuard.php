<?php

namespace App\Services;

use App\Enums\CampaignStatus;
use App\Enums\FollowUpBatchStatus;
use App\Enums\RunningSend;
use App\Models\Campaign;
use App\Models\FollowUpBatch;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Keeps Campaigns and Follow-up batches mutually exclusive, since they share
 * one WhatsApp connection. Anything starting a bulk send must check running()
 * and mark itself running inside exclusively().
 */
final class SendGuard
{
    public function __construct(private readonly PulseWppClient $client) {}

    /**
     * Why this User cannot start a bulk send now, shown to them, or null.
     */
    public function blockedReason(int $userId): ?string
    {
        if (! $this->client->ownsConnection($userId)) {
            return __(PulseWppClient::NOT_OWNER_MESSAGE);
        }

        return $this->running($userId)?->blockedMessage();
    }

    public function running(int $userId): ?RunningSend
    {
        return match (true) {
            $this->runningCampaign($userId) !== null => RunningSend::CAMPAIGN,
            $this->runningFollowUpBatch($userId) !== null => RunningSend::FOLLOW_UP_BATCH,
            default => null,
        };
    }

    public function runningCampaign(int $userId): ?Campaign
    {
        return Campaign::query()->where('user_id', $userId)->where('status', CampaignStatus::RUNNING)->first();
    }

    public function runningFollowUpBatch(int $userId): ?FollowUpBatch
    {
        return FollowUpBatch::query()->where('user_id', $userId)->where('status', FollowUpBatchStatus::RUNNING)->first();
    }

    /**
     * Runs the callback while no other bulk send of this User can start.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function exclusively(int $userId, Closure $callback): mixed
    {
        return Cache::lock('send-start:'.$userId, 10)->block(5, $callback);
    }
}
