<?php

namespace App\Actions;

use App\Enums\CadenceStatus;
use App\Models\CadenceStep;
use App\Models\LeadCadence;
use Illuminate\Support\Facades\DB;

/**
 * Replaces a User's Cadence steps. Changing the days moves the pending
 * Follow-up of every Lead still in the Cadence.
 */
final class SaveCadenceStepsAction
{
    public function __construct(private readonly LoadCadenceStepsAction $loadSteps) {}

    /**
     * @param  array<int, array{day: int|string, content: string}>  $steps
     */
    public function execute(int $userId, array $steps): void
    {
        DB::transaction(function () use ($userId, $steps): void {
            $previousDays = $this->loadSteps->execute($userId)->pluck('day')->all();

            CadenceStep::query()->where('user_id', $userId)->delete();

            foreach ($steps as $step) {
                CadenceStep::query()->create(['user_id' => $userId, 'day' => (int) $step['day'], 'content' => $step['content']]);
            }

            $saved = $this->loadSteps->execute($userId);

            if ($saved->pluck('day')->all() === $previousDays) {
                return;
            }

            LeadCadence::query()
                ->where('status', CadenceStatus::ACTIVE)
                ->whereHas('lead', fn ($query) => $query->where('user_id', $userId))
                ->eachById(function (LeadCadence $cadence) use ($saved): void {
                    $cadence->scheduleNextFollowUp($saved);
                    $cadence->save();
                });
        });
    }
}
