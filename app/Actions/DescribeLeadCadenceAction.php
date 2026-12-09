<?php

namespace App\Actions;

use App\Enums\CadenceStatus;
use App\Models\FollowUpSetting;
use App\Models\Lead;
use App\Models\LeadCadence;
use Carbon\CarbonImmutable;

/**
 * Where a Lead stands in the Cadence, as its page shows it.
 */
final class DescribeLeadCadenceAction
{
    public function __construct(
        private readonly LoadCadenceStepsAction $loadSteps,
        private readonly LeadContactHistoryAction $contactHistory,
    ) {}

    /**
     * @return array{
     *     status: CadenceStatus|null,
     *     first_contact_at: CarbonImmutable|null,
     *     last_contact_at: CarbonImmutable|null,
     *     next_follow_up_on: string|null,
     *     current_step: int|null,
     *     total_steps: int,
     *     can_add: bool,
     *     is_automatic: bool,
     *     automatic_for_all: bool,
     *     timezone: string,
     * }
     */
    public function execute(Lead $lead): array
    {
        $cadence = LeadCadence::query()->where('lead_id', $lead->id)->first();
        $history = $this->contactHistory->execute($lead);
        $nextFollowUpOn = $cadence?->next_follow_up_on?->toDateString();

        return [
            'status' => $cadence?->status,
            'first_contact_at' => $cadence->first_contact_at ?? $history['first'],
            'last_contact_at' => $cadence->last_contact_at ?? $history['last'],
            'next_follow_up_on' => $nextFollowUpOn,
            'current_step' => $nextFollowUpOn === null ? null : $cadence->steps_sent + 1,
            'total_steps' => $this->loadSteps->execute($lead->user_id)->count(),
            'can_add' => $lead->canBeFollowedUp() && $cadence?->status !== CadenceStatus::ACTIVE,
            'is_automatic' => $cadence->is_automatic ?? false,
            'automatic_for_all' => FollowUpSetting::forUser($lead->user_id)->automatic_for_all,
            // The instants above are read on this clock.
            'timezone' => (string) config('app.business_timezone'),
        ];
    }
}
