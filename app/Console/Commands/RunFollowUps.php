<?php

namespace App\Console\Commands;

use App\Actions\CloseUnansweredLeadsAction;
use App\Actions\StartAutomaticFollowUpsAction;
use App\Concerns\RunsAsOwner;
use App\Enums\CadenceStatus;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Services\HealthCheck;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Drives the Cadence without the User, every minute (see routes/console.php).
 */
#[Signature('follow-ups:run')]
#[Description('Send the automatic Follow-ups that fit now and close unanswered Leads')]
class RunFollowUps extends Command
{
    use RunsAsOwner;

    public function handle(CloseUnansweredLeadsAction $closeUnansweredLeads, StartAutomaticFollowUpsAction $startAutomaticFollowUps): int
    {
        HealthCheck::recordSchedulerHeartbeat();

        foreach ($this->usersWithActiveCadences() as $userId) {
            // One User's failure must not hold back the others.
            rescue(fn () => $this->runAsOwner($userId, function () use ($closeUnansweredLeads, $startAutomaticFollowUps): void {
                $closeUnansweredLeads->execute();
                $startAutomaticFollowUps->execute();
            }));
        }

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, int>
     */
    private function usersWithActiveCadences(): Collection
    {
        return Lead::withoutGlobalScopes()
            ->whereIn('id', LeadCadence::withoutGlobalScopes()->where('status', CadenceStatus::ACTIVE)->select('lead_id'))
            ->distinct()
            ->pluck('user_id')
            ->map(fn (mixed $userId): int => (int) $userId);
    }
}
