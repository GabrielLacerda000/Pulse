<?php

namespace App\Actions;

use App\Enums\ResponseMode;
use App\Models\Conversation;
use App\Models\Lead;

/**
 * Applies to a Lead that moved to a new number: the history stays with it, and
 * the Agent no longer answers whoever has the old one. Must run as the Lead's
 * owner.
 */
final class ChangeLeadNumberAction
{
    /**
     * @param  list<string>  $oldPhones
     */
    public function execute(Lead $lead, array $oldPhones): void
    {
        $conversations = Conversation::query()
            ->where('lead_id', $lead->id)
            ->whereIn('phone', $oldPhones)
            ->get();

        foreach ($conversations as $conversation) {
            $conversation->update(['response_mode' => ResponseMode::MANUAL]);
            $conversation->suggestion()->delete();
        }
    }
}
