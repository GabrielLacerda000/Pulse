<?php

namespace App\Actions;

use App\Enums\CadenceStatus;
use App\Models\Lead;
use App\Models\LeadCadence;

/**
 * Applies to a Lead whose pending Follow-up was just sent. The following one
 * counts from today, so a late send pushes the rest by as much.
 */
final class AdvanceCadenceAction
{
    public function __construct(private readonly LoadCadenceStepsAction $loadSteps) {}

    public function execute(Lead $lead): void
    {
        $cadence = LeadCadence::query()->where('lead_id', $lead->id)->first();

        if ($cadence === null) {
            return;
        }

        $cadence->steps_sent++;
        $cadence->step_anchor_on = LeadCadence::businessDate(now()->toImmutable());

        // It may have left the Cadence while the message was on its way.
        if ($cadence->status === CadenceStatus::ACTIVE) {
            $cadence->scheduleNextFollowUp($this->loadSteps->execute($lead->user_id));
        }

        $cadence->save();
    }
}
