<?php

namespace App\Actions;

use App\Data\LeadData;
use App\Enums\LeadStatus;
use App\Models\Lead;

final class CreateLeadAction
{
    public function execute(LeadData $data, LeadStatus $status = LeadStatus::NEW): Lead
    {
        return Lead::create([
            ...$data->toArray(),
            'status' => $status,
        ]);
    }
}
