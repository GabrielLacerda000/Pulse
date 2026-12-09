<?php

namespace App\Actions;

use App\Enums\LeadStatus;
use App\Models\Lead;

/**
 * Applies to a Lead that was just sent a message. Only a `new` one advances, so
 * one further along the pipeline is never moved back.
 */
final class MarkLeadAsContactedAction
{
    public function __construct(private readonly UpdateLeadStatusAction $updateLeadStatus) {}

    public function execute(Lead $lead): void
    {
        if ($lead->status !== LeadStatus::NEW) {
            return;
        }

        $this->updateLeadStatus->execute($lead, LeadStatus::CONTACTED);
    }
}
