<?php

namespace App\Actions;

use App\Enums\LeadStatus;
use App\Enums\LostReason;
use App\Models\Lead;

final class UpdateLeadStatusAction
{
    public function execute(Lead $lead, LeadStatus $status, ?LostReason $lostReason = null): Lead
    {
        $lead->update([
            'status' => $status,
            'lost_reason' => $lostReason,
        ]);

        return $lead->refresh();
    }
}
