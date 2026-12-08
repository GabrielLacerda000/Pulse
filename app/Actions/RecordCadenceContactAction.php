<?php

namespace App\Actions;

use App\Enums\CadenceStatus;
use App\Models\Lead;
use App\Models\LeadCadence;
use Carbon\CarbonImmutable;

/**
 * Notes a message that reached a Lead's Cadence state, if it has one. It never
 * puts a Lead in the Cadence, restarts it or ends it.
 */
final class RecordCadenceContactAction
{
    public function __construct(private readonly LoadCadenceStepsAction $loadSteps) {}

    public function execute(Lead $lead, CarbonImmutable $sentAt): void
    {
        $cadence = LeadCadence::query()->where('lead_id', $lead->id)->first();

        if ($cadence === null) {
            return;
        }

        $isFirst = $cadence->first_contact_at === null;

        if ($isFirst || $sentAt->lessThan($cadence->first_contact_at)) {
            $cadence->first_contact_at = $sentAt;
        }

        if ($cadence->last_contact_at === null || $sentAt->greaterThan($cadence->last_contact_at)) {
            $cadence->last_contact_at = $sentAt;
        }

        // Day 1 is the first message, so the days count from it.
        if ($isFirst && $cadence->status === CadenceStatus::ACTIVE && $cadence->steps_sent === 0) {
            $cadence->step_anchor_on = LeadCadence::businessDate($sentAt);
            $cadence->scheduleNextFollowUp($this->loadSteps->execute($lead->user_id));
        }

        $cadence->save();
    }
}
