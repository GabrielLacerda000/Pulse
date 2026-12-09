<?php

namespace App\Actions;

use App\Concerns\LogsStructuredEvents;
use App\Enums\LeadStatus;
use App\Enums\LostReason;
use App\Models\Lead;
use App\Models\OptOut;
use App\Models\Suggestion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Lets a number be messaged again. Leads still lost because of it go back to
 * where they were; the Cadence is not resumed, so nothing goes out on its own.
 * Must run as the owner.
 */
final class UndoOptOutAction
{
    use LogsStructuredEvents;

    public function __construct(
        private readonly UpdateLeadStatusAction $updateLeadStatus,
        private readonly BrazilianPhoneVariantsAction $phoneVariants,
    ) {}

    /**
     * @param  string|null  ...$phones  Digits only, with country code.
     */
    public function execute(?string ...$phones): void
    {
        $userId = (int) Auth::id();

        DB::transaction(function () use ($userId, $phones): void {
            foreach (OptOut::query()->forPhones($userId, ...$phones)->get() as $optOut) {
                $this->restoreLeads($optOut);
                $this->dropDraftConfirmation($userId, $optOut);
                $optOut->delete();

                $this->logEvent('opt_out.undone', ['user_id' => $userId, 'opt_out_id' => $optOut->id]);
            }
        });
    }

    private function restoreLeads(OptOut $optOut): void
    {
        foreach ($optOut->previous_lead_statuses ?? [] as $leadId => $status) {
            $lead = Lead::query()->find($leadId);

            // One the User has moved since stays where it was put.
            if ($lead === null || $lead->lost_reason !== LostReason::OPT_OUT) {
                continue;
            }

            $this->updateLeadStatus->execute($lead, LeadStatus::from($status));
        }
    }

    private function dropDraftConfirmation(int $userId, OptOut $optOut): void
    {
        Suggestion::query()
            ->where('is_opt_out_confirmation', true)
            ->whereHas('conversation', fn (Builder $query) => $query
                ->where('user_id', $userId)
                ->whereIn('phone', $this->phoneVariants->execute($optOut->phone)))
            ->delete();
    }
}
