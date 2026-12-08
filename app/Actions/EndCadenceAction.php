<?php

namespace App\Actions;

use App\Concerns\LogsStructuredEvents;
use App\Enums\CadenceStatus;
use App\Models\LeadCadence;

/**
 * Takes Leads out of the Cadence. Ones not active in it are left as they are,
 * so the first reason to leave is the one kept.
 */
final class EndCadenceAction
{
    use LogsStructuredEvents;

    /**
     * @param  array<int, int>  $leadIds
     */
    public function execute(array $leadIds, CadenceStatus $reason): void
    {
        LeadCadence::query()
            ->with('lead')
            ->whereIn('lead_id', $leadIds)
            ->where('status', CadenceStatus::ACTIVE)
            ->get()
            ->each(function (LeadCadence $cadence) use ($reason): void {
                $cadence->update([
                    'status' => $reason,
                    'next_follow_up_on' => null,
                    'ended_at' => now(),
                ]);

                $this->logEvent('cadence.lead.ended', [
                    'user_id' => $cadence->lead?->user_id,
                    'lead_id' => $cadence->lead_id,
                    'status' => $reason->value,
                ]);
            });
    }
}
