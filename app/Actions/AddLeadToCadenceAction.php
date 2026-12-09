<?php

namespace App\Actions;

use App\Concerns\LogsStructuredEvents;
use App\Enums\CadenceStatus;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\Message;

/**
 * Puts a Lead in the Cadence by hand, whatever took it out. It resumes at the
 * step it was on, starting over only when all had been sent. A date already
 * past becomes due today. Must run as the Lead's owner.
 */
final class AddLeadToCadenceAction
{
    use LogsStructuredEvents;

    public function __construct(
        private readonly LoadCadenceStepsAction $loadSteps,
        private readonly LeadContactHistoryAction $contactHistory,
    ) {}

    /**
     * @return bool False when the Lead cannot be followed up.
     */
    public function execute(Lead $lead): bool
    {
        if (! $lead->canBeFollowedUp()) {
            return false;
        }

        $cadence = LeadCadence::query()->firstOrNew(['lead_id' => $lead->id]);

        if ($cadence->exists && $cadence->status === CadenceStatus::ACTIVE) {
            return true;
        }

        $steps = $this->loadSteps->execute($lead->user_id);
        $history = $this->contactHistory->execute($lead);
        $today = LeadCadence::businessDate(now()->toImmutable());

        if ($cadence->steps_sent >= $steps->count()) {
            $cadence->steps_sent = 0;
            $cadence->step_anchor_on = null;
        }

        $cadence->status = CadenceStatus::ACTIVE;
        $cadence->ended_at = null;
        $cadence->resumed_after_message_id = Message::query()->max('id');
        $cadence->first_contact_at ??= $history['first'];
        $cadence->last_contact_at ??= $history['last'];
        $cadence->step_anchor_on ??= $history['last'] ? LeadCadence::businessDate($history['last']) : $today;
        $cadence->scheduleNextFollowUp($steps);

        if ($cadence->next_follow_up_on?->lessThan($today)) {
            $cadence->step_anchor_on = $today->subDays((int) $cadence->daysToNextStep($steps));
            $cadence->scheduleNextFollowUp($steps);
        }

        $cadence->save();

        $this->logEvent('cadence.lead.added', ['user_id' => $lead->user_id, 'lead_id' => $lead->id]);

        return true;
    }
}
