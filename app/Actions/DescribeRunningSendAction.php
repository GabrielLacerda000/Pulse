<?php

namespace App\Actions;

use App\Data\RunningSendData;
use App\Enums\CampaignStatus;
use App\Enums\FollowUpBatchStatus;
use App\Enums\RunningSend;
use App\Models\Campaign;
use App\Models\FollowUpBatch;
use App\Services\SendGuard;

/**
 * The progress of a User's bulk send in progress, or null when there is none.
 */
final class DescribeRunningSendAction
{
    public function __construct(private readonly SendGuard $guard) {}

    public function execute(int $userId): ?RunningSendData
    {
        return match ($this->guard->running($userId)) {
            RunningSend::CAMPAIGN => $this->campaign($userId),
            RunningSend::FOLLOW_UP_BATCH => $this->followUpBatch($userId),
            null => null,
        };
    }

    private function campaign(int $userId): ?RunningSendData
    {
        $campaign = Campaign::query()->where('user_id', $userId)->where('status', CampaignStatus::RUNNING)->first();

        // It may have finished since the guard looked.
        if ($campaign === null) {
            return null;
        }

        $progress = $campaign->progressCounts();

        return new RunningSendData(
            type: RunningSend::CAMPAIGN,
            campaign_id: $campaign->id,
            campaign_name: $campaign->name,
            sent: $progress['sent'],
            failed: $progress['failed'],
            pending: $progress['pending'],
            total: $progress['total'],
            unconfirmed: $progress['unconfirmed'],
        );
    }

    private function followUpBatch(int $userId): ?RunningSendData
    {
        $batch = FollowUpBatch::query()->where('user_id', $userId)->where('status', FollowUpBatchStatus::RUNNING)->first();

        if ($batch === null) {
            return null;
        }

        $progress = $batch->progressCounts();

        return new RunningSendData(
            type: RunningSend::FOLLOW_UP_BATCH,
            campaign_id: null,
            campaign_name: null,
            sent: $progress['sent'],
            failed: $progress['failed'],
            pending: $progress['pending'],
            total: $progress['total'],
            unconfirmed: $progress['unconfirmed'],
        );
    }
}
