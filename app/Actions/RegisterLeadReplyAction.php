<?php

namespace App\Actions;

use App\Enums\CadenceStatus;
use App\Enums\LeadStatus;
use App\Models\Conversation;

/**
 * Applies to a Conversation the other side has just written in: whoever was
 * messaged on that number leaves the Cadence, and its Lead, if still `new` or
 * `contacted`, moves to `conversation`. Must run as the Conversation's owner.
 */
final class RegisterLeadReplyAction
{
    public function __construct(
        private readonly EndCadenceAction $endCadence,
        private readonly UpdateLeadStatusAction $updateLeadStatus,
    ) {}

    public function execute(Conversation $conversation): void
    {
        // Several Leads can share a number: all of them have been answered.
        $leadIds = $conversation->messages()
            ->whereNotNull('lead_id')
            ->distinct()
            ->pluck('lead_id')
            ->push($conversation->lead_id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $this->endCadence->execute($leadIds, CadenceStatus::REPLIED);

        $lead = $conversation->lead()->first();

        if ($lead === null || ! in_array($lead->status, [LeadStatus::NEW, LeadStatus::CONTACTED], true)) {
            return;
        }

        $this->updateLeadStatus->execute($lead, LeadStatus::CONVERSATION);
    }
}
