<?php

namespace App\Actions;

use App\Data\LeadData;
use App\Enums\LeadStatus;
use App\Models\Conversation;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

/**
 * Creates a Lead and links it to the Conversation. One the other side already
 * wrote in starts in `conversation`, so it never enters the Cadence. Must run as
 * the Conversation's owner, who becomes the Lead's.
 */
final class CreateLeadFromConversationAction
{
    public function __construct(private readonly CreateLeadAction $createLead) {}

    public function execute(Conversation $conversation, LeadData $data): Lead
    {
        return DB::transaction(function () use ($conversation, $data): Lead {
            $hasReplied = $conversation->replies()->exists();
            $lead = $this->createLead->execute($data, $hasReplied ? LeadStatus::CONVERSATION : LeadStatus::NEW);

            $conversation->update([
                'lead_id' => $lead->id,
                // Where the Lead goes back to if what was written turns out to be a greeting.
                'lead_status_before_reply' => $hasReplied ? LeadStatus::NEW : null,
            ]);

            return $lead;
        });
    }
}
