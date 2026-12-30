<?php

namespace App\Actions;

use App\Enums\CadenceStatus;
use App\Enums\LeadStatus;
use App\Models\Conversation;
use App\Models\Lead;

/**
 * Applies to a Conversation the other side has just written in: whoever was
 * messaged on that number leaves the Cadence, and its Lead, if still `new` or
 * `contacted`, moves to `conversation`. {@see MarkAsAutomatedGreetingAction}
 * takes it back. A Lead that has left the number is not affected. Must run as the Conversation's owner.
 */
final class RegisterLeadReplyAction
{
    public function __construct(
        private readonly EndCadenceAction $endCadence,
        private readonly UpdateLeadStatusAction $updateLeadStatus,
        private readonly BrazilianPhoneVariantsAction $phoneVariants,
    ) {}

    public function execute(Conversation $conversation): void
    {
        // Several Leads can share a number: all of them have been answered.
        $leadIds = Lead::query()
            ->whereKey($conversation->messagedLeadIds())
            ->whereIn('normalized_phone', $this->phoneVariants->execute($conversation->phone))
            ->pluck('id')
            ->all();

        $this->endCadence->execute($leadIds, CadenceStatus::REPLIED);

        $lead = $conversation->lead()->first();

        if ($lead === null || ! in_array($lead->id, $leadIds, true) || ! $lead->status->precedesConversation()) {
            return;
        }

        $conversation->update(['lead_status_before_reply' => $lead->status]);

        $this->updateLeadStatus->execute($lead, LeadStatus::CONVERSATION);
    }
}
