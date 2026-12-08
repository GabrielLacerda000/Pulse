<?php

namespace App\Actions;

use App\Concerns\LogsStructuredEvents;
use App\Enums\LeadStatus;
use App\Enums\LostReason;
use App\Models\OptOut;
use App\Models\Suggestion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Opts a number out, moves its Leads to `lost` and drops the Agent's pending
 * replies to it. Doing it again changes nothing, except for a Lead moved out of
 * `lost` since. Sends nothing. Must run as the owner.
 */
final class RecordOptOutAction
{
    use LogsStructuredEvents;

    public function __construct(
        private readonly MatchLeadByPhoneAction $matchLead,
        private readonly UpdateLeadStatusAction $updateLeadStatus,
        private readonly BrazilianPhoneVariantsAction $phoneVariants,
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
            $this->dropDraftReplies($userId, $phone);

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

    /**
     * A draft written before the Opt-out must not be approved after it. A draft
     * confirmation of the Opt-out stays.
     */
    private function dropDraftReplies(int $userId, string $phone): void
    {
        Suggestion::query()
            ->where('is_opt_out_confirmation', false)
            ->whereHas('conversation', fn (Builder $query) => $query
                ->where('user_id', $userId)
                ->whereIn('phone', $this->phoneVariants->execute($phone)))
            ->delete();
    }
}
