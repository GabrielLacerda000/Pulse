<?php

namespace App\Actions;

use App\Data\FailedFollowUpData;
use App\Enums\CadenceStatus;
use App\Enums\FollowUpStatus;
use App\Models\FollowUp;
use App\Models\LeadCadence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * A User's Follow-ups that failed and still need action, the latest first. A
 * failure is resolved once the Lead has a newer attempt, has had that step
 * sent, or has left the Cadence.
 */
final class ListFailedFollowUpsAction
{
    /**
     * @return Collection<int, FailedFollowUpData>
     */
    public function execute(int $userId): Collection
    {
        // A skipped Follow-up was never attempted, so it supersedes nothing.
        $latestAttemptIds = FollowUp::query()
            ->selectRaw('max(id)')
            ->whereNotNull('lead_id')
            ->where('status', '!=', FollowUpStatus::SKIPPED)
            ->groupBy('lead_id');

        $failures = FollowUp::query()
            ->whereIn('id', $latestAttemptIds)
            ->where('status', FollowUpStatus::FAILED)
            ->whereHas('batch', fn (Builder $query) => $query->where('user_id', $userId))
            ->latest('id')
            ->get();

        $pendingSteps = LeadCadence::query()
            ->where('status', CadenceStatus::ACTIVE)
            ->whereIn('lead_id', $failures->pluck('lead_id'))
            ->pluck('steps_sent', 'lead_id');

        return $failures
            ->filter(fn (FollowUp $followUp): bool => $pendingSteps->get($followUp->lead_id) === $followUp->step)
            ->map(fn (FollowUp $followUp): FailedFollowUpData => new FailedFollowUpData(
                id: $followUp->id,
                lead_id: (int) $followUp->lead_id,
                company_name: $followUp->company_name,
                step_number: $followUp->step + 1,
                error_code: $followUp->error_code,
            ))
            ->values()
            ->toBase();
    }
}
