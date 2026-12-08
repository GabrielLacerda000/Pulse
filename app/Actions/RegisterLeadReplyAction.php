<?php

namespace App\Actions;

use App\Enums\CadenceStatus;
use App\Enums\LeadStatus;
use App\Models\Conversation;

/**
 * Applies to a Conversation the other side has just written in: whoever was
 * messaged on that number leaves the Cadence, and its Lead, if still `new` or
 * `contacted`, moves to `conversation`. {@see MarkAsAutomatedGreetingAction}
 * takes it back. Must run as the Conversation's owner.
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
        $this->endCadence->execute($conversation->messagedLeadIds(), CadenceStatus::REPLIED);

        $lead = $conversation->lead()->first();

        if ($lead === null || ! in_array($lead->status, [LeadStatus::NEW, LeadStatus::CONTACTED], true)) {
            return;
        }

        $conversation->update(['lead_status_before_reply' => $lead->status]);

        $this->updateLeadStatus->execute($lead, LeadStatus::CONVERSATION);
    }
}
