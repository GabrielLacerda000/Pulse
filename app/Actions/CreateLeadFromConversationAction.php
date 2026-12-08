<?php

namespace App\Actions;

use App\Data\LeadData;
use App\Models\Conversation;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

/**
 * Creates a Lead and links it to the Conversation. Must run as the
 * Conversation's owner, who becomes the Lead's.
 */
final class CreateLeadFromConversationAction
{
    public function __construct(private readonly CreateLeadAction $createLead) {}

    public function execute(Conversation $conversation, LeadData $data): Lead
    {
        return DB::transaction(function () use ($conversation, $data): Lead {
            $lead = $this->createLead->execute($data);

            $conversation->update(['lead_id' => $lead->id]);

            return $lead;
        });
    }
}
