<?php

namespace App\Actions;

use App\Enums\CampaignRecipientStatus;
use App\Enums\LeadStatus;
use App\Enums\LostReason;
use App\Models\CampaignRecipient;
use App\Models\Conversation;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\Message;
use App\Models\OptOut;

/**
 * Applies a Phone correction: the old number was never the Lead's, so nothing
 * exchanged with it counts for the Lead any more, and the Cadence starts over on
 * the next send. Must run as the Lead's owner, inside a transaction.
 */
final class CorrectLeadPhoneAction
{
    public function __construct(
        private readonly MatchLeadByPhoneAction $matchLead,
        private readonly UpdateLeadStatusAction $updateLeadStatus,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  The edit that carries the right phone.
     * @param  list<string>  $oldPhones
     */
    public function execute(Lead $lead, array $attributes, array $oldPhones): void
    {
        $conversations = Conversation::query()
            ->where('user_id', $lead->user_id)
            ->whereIn('phone', $oldPhones)
            ->get();

        // Before saving, so linking the new number does not weigh these.
        $this->forgetExchanges($lead, $conversations->modelKeys(), $oldPhones);

        $lead->update($attributes);

        foreach ($conversations->where('lead_id', $lead->id) as $conversation) {
            // Another Lead may share the number: the Conversation is theirs then.
            $conversation->update([
                'lead_id' => $this->matchLead->execute($conversation->phone)?->id,
                'lead_status_before_reply' => null,
            ]);
            $conversation->suggestion()->delete();
        }

        LeadCadence::query()->where('lead_id', $lead->id)->delete();

        if ($this->owesStatusToOldNumber($lead, $oldPhones)) {
            $this->updateLeadStatus->execute($lead, LeadStatus::NEW);
        }
    }

    /**
     * @param  array<int, mixed>  $conversationIds
     * @param  list<string>  $oldPhones
     */
    private function forgetExchanges(Lead $lead, array $conversationIds, array $oldPhones): void
    {
        Message::query()
            ->where('lead_id', $lead->id)
            ->whereIn('conversation_id', $conversationIds)
            ->update(['lead_id' => null]);

        // A failed recipient stays the Lead's, to be retried on the right number.
        // So does one not attempted, which is then skipped instead of sent.
        CampaignRecipient::query()
            ->where('lead_id', $lead->id)
            ->whereIn('phone', $oldPhones)
            ->whereNotIn('status', [
                CampaignRecipientStatus::FAILED,
                CampaignRecipientStatus::PENDING,
                CampaignRecipientStatus::SKIPPED,
            ])
            ->update(['lead_id' => null]);

        FollowUp::query()
            ->where('lead_id', $lead->id)
            ->whereIn('phone', $oldPhones)
            ->update(['lead_id' => null]);
    }

    /**
     * Whether the status came from what happened on the old number. Those the
     * User set, and any from `meeting` on, stay.
     *
     * @param  list<string>  $oldPhones
     */
    private function owesStatusToOldNumber(Lead $lead, array $oldPhones): bool
    {
        return match ($lead->status) {
            LeadStatus::CONTACTED, LeadStatus::CONVERSATION => true,
            LeadStatus::LOST => $lead->lost_reason === LostReason::NO_REPLY
                || ($lead->lost_reason === LostReason::OPT_OUT && OptOut::covers($lead->user_id, ...$oldPhones)),
            default => false,
        };
    }
}
