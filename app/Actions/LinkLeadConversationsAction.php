<?php

namespace App\Actions;

use App\Models\Conversation;
use App\Models\Lead;

/**
 * Links the Conversations with a Lead's number as soon as both exist. Must run
 * as the Lead's owner.
 */
final class LinkLeadConversationsAction
{
    public function __construct(
        private readonly BrazilianPhoneVariantsAction $phoneVariants,
        private readonly MatchLeadByPhoneAction $matchLead,
    ) {}

    public function execute(Lead $lead): void
    {
        if ($lead->normalized_phone === null) {
            return;
        }

        $conversations = Conversation::query()
            ->where('user_id', $lead->user_id)
            ->whereIn('phone', $this->phoneVariants->execute($lead->normalized_phone))
            ->get();

        foreach ($conversations as $conversation) {
            // Several Leads can share the number: this one may not be the match.
            $match = $this->matchLead->execute($conversation->phone, $conversation->lead_id);

            $conversation->update(['lead_id' => $match->id ?? $conversation->lead_id]);
        }
    }
}
