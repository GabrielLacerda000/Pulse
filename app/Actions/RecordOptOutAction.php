<?php

namespace App\Actions;

use App\Concerns\LogsStructuredEvents;
use App\Enums\LeadStatus;
use App\Enums\LostReason;
use App\Models\OptOut;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Opts a number out and moves its Leads to `lost`. Doing it again changes
 * nothing, except for a Lead moved out of `lost` since. Sends nothing. Must run
 * as the owner.
 */
final class RecordOptOutAction
{
    use LogsStructuredEvents;

    public function __construct(
        private readonly MatchLeadByPhoneAction $matchLead,
        private readonly UpdateLeadStatusAction $updateLeadStatus,
    ) {}

    /**
     * @param  string  $phone  Digits only, with country code.
     * @param  string  $source  Who noticed it: `agent` or `user`.
     */
    public function execute(string $phone, string $source): OptOut
    {
        $userId = (int) Auth::id();

        $optOut = DB::transaction(function () use ($userId, $phone): OptOut {
            $optOut = OptOut::query()->forPhones($userId, $phone)->first()
                ?? OptOut::query()->createOrFirst(['phone' => $phone]);

            $previous = $optOut->previous_lead_statuses ?? [];

            foreach ($this->matchLead->all($phone) as $lead) {
                if ($lead->status === LeadStatus::LOST) {
                    continue;
                }

                $previous[$lead->id] = $lead->status->value;
                $this->updateLeadStatus->execute($lead, LeadStatus::LOST, LostReason::OPT_OUT);
            }

            $optOut->update(['previous_lead_statuses' => $previous]);

            return $optOut;
        });

        if ($optOut->wasRecentlyCreated) {
            $this->logEvent('opt_out.recorded', [
                'user_id' => $userId,
                'opt_out_id' => $optOut->id,
                'source' => $source,
            ]);
        }

        return $optOut;
    }
}
