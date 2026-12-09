<?php

namespace App\Actions;

use App\Concerns\LogsStructuredEvents;
use App\Enums\CadenceStatus;
use App\Enums\LeadStatus;
use App\Enums\LostReason;
use App\Models\Lead;
use App\Models\LeadCadence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Moves to `lost` the Leads that stayed silent for 3 days after the last step
 * of the Cadence. Ones the User took further than `conversation` are left
 * alone. Must run as the owner.
 */
final class CloseUnansweredLeadsAction
{
    use LogsStructuredEvents;

    private const int DAYS_TO_REPLY = 3;

    public function __construct(
        private readonly LoadCadenceStepsAction $loadSteps,
        private readonly UpdateLeadStatusAction $updateLeadStatus,
    ) {}

    public function execute(): void
    {
        $userId = (int) Auth::id();
        $deadline = LeadCadence::businessDate(now()->toImmutable())->subDays(self::DAYS_TO_REPLY);

        // A reply ends the Cadence, so one still active has not answered.
        $cadences = LeadCadence::query()
            ->with('lead')
            ->where('status', CadenceStatus::ACTIVE)
            ->whereNull('next_follow_up_on')
            ->where('steps_sent', '>=', $this->loadSteps->execute($userId)->count())
            ->whereDate('step_anchor_on', '<=', $deadline)
            ->whereHas('lead', fn (Builder $query) => $query
                ->where('user_id', $userId)
                ->whereIn('status', [LeadStatus::NEW, LeadStatus::CONTACTED, LeadStatus::CONVERSATION]))
            ->get();

        foreach ($cadences as $cadence) {
            /** @var Lead $lead */
            $lead = $cadence->lead;

            $this->updateLeadStatus->execute($lead, LeadStatus::LOST, LostReason::NO_REPLY);
            $this->logEvent('cadence.lead.lost', [
                'user_id' => $userId,
                'lead_id' => $lead->id,
                'reason' => LostReason::NO_REPLY->value,
            ]);
        }
    }
}
