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
    public function running(int $userId): ?RunningSend
    {
        if (Campaign::query()->where('user_id', $userId)->where('status', CampaignStatus::RUNNING)->exists()) {
            return RunningSend::CAMPAIGN;
        }

        if (FollowUpBatch::query()->where('user_id', $userId)->where('status', FollowUpBatchStatus::RUNNING)->exists()) {
            return RunningSend::FOLLOW_UP_BATCH;
        }

        return null;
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
