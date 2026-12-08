<?php

namespace App\Actions;

use App\Data\DueFollowUpData;
use App\Models\Lead;
use App\Models\LeadCadence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * A User's Follow-ups due today or overdue, the oldest first.
 */
final class ListDueFollowUpsAction
{
    public function __construct(
        private readonly LoadCadenceStepsAction $loadSteps,
        private readonly RenderMessageTemplateAction $renderer,
    ) {}

    /**
     * @return Collection<int, DueFollowUpData>
     */
    public function execute(int $userId): Collection
    {
        $steps = $this->loadSteps->execute($userId);
        $today = LeadCadence::businessDate(now()->toImmutable());

        $cadences = LeadCadence::query()
            ->due()
            ->whereHas('lead', fn (Builder $query) => $query->where('user_id', $userId))
            ->with('lead')
            ->orderBy('next_follow_up_on')
            ->orderBy('id')
            ->get();

        $followUps = [];

        foreach ($cadences as $cadence) {
            /** @var Lead $lead */
            $lead = $cadence->lead;
            $step = $steps->get($cadence->steps_sent);
            $dueOn = $cadence->next_follow_up_on;

            if ($step === null || $dueOn === null || ! $lead->canBeFollowedUp()) {
                continue;
            }

            $followUps[] = new DueFollowUpData(
                lead_id: $lead->id,
                company_name: $lead->company_name,
                phone: (string) $lead->whatsapp_phone,
                step: $cadence->steps_sent,
                step_number: $cadence->steps_sent + 1,
                total_steps: $steps->count(),
                due_on: $dueOn->toDateString(),
                is_overdue: $dueOn->lessThan($today),
                content: $this->renderer->renderContent($step->content, $lead),
            );
        }

        return collect($followUps);
    }
}
