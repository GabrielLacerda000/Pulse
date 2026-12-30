<?php

namespace App\Actions;

use App\Data\DueFollowUpData;
use App\Data\FollowUpBatchData;
use App\Exceptions\FollowUpBatchBlockedException;
use App\Models\FollowUp;
use App\Models\FollowUpBatch;
use App\Models\FollowUpSetting;
use App\Models\LeadCadence;
use App\Services\SendGuard;
use Illuminate\Support\Facades\Auth;

/**
 * Starts a batch with the due Follow-ups that automatic sending covers and that
 * fit in the daily limit. What is left out simply stays due, so a later run
 * picks it up: after a Campaign ends, or on the next business day. Must run as
 * the owner.
 */
final class StartAutomaticFollowUpsAction
{
    public function __construct(
        private readonly SendGuard $guard,
        private readonly ListDueFollowUpsAction $listDueFollowUps,
        private readonly StartFollowUpBatchAction $startBatch,
        private readonly HasInterruptedSendTodayAction $hasInterruptedSendToday,
    ) {}

    public function execute(): void
    {
        $userId = (int) Auth::id();
        $setting = FollowUpSetting::forUser($userId);

        if (! $setting->isWindowOpen(now()->toImmutable()) || $this->guard->blockedReason($userId) !== null) {
            return;
        }

        // Each run would send a few more into a gateway that is not confirming.
        if ($this->hasInterruptedSendToday->execute($userId)) {
            return;
        }

        $remaining = $setting->daily_limit - FollowUp::query()->sentToday($userId)->count();

        if ($remaining <= 0) {
            return;
        }

        $leadIds = $this->eligibleLeadIds($userId, $setting, $remaining);

        if ($leadIds === []) {
            return;
        }

        try {
            $this->startBatch->execute(new FollowUpBatchData(
                lead_ids: $leadIds,
                delay_min_seconds: FollowUpBatch::DEFAULT_DELAY_MIN_SECONDS,
                delay_max_seconds: FollowUpBatch::DEFAULT_DELAY_MAX_SECONDS,
                is_automatic: true,
            ));
        } catch (FollowUpBatchBlockedException) {
            // Already logged; the next run tries again.
        }
    }

    /**
     * A Lead whose send failed today waits for tomorrow, rather than being
     * tried again on every run.
     *
     * @return array<int, int>
     */
    private function eligibleLeadIds(int $userId, FollowUpSetting $setting, int $limit): array
    {
        $covered = LeadCadence::query()
            ->due()
            ->get()
            ->filter(fn (LeadCadence $cadence): bool => $setting->covers($cadence))
            ->pluck('lead_id');

        $attempted = FollowUp::query()->attemptedToday($userId)->pluck('lead_id');

        return $this->listDueFollowUps->execute($userId)
            ->map(fn (DueFollowUpData $followUp): int => $followUp->lead_id)
            ->filter(fn (int $leadId): bool => $covered->contains($leadId) && ! $attempted->contains($leadId))
            ->take($limit)
            ->values()
            ->all();
    }
}
