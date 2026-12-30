<?php

namespace App\Actions;

use App\Enums\LeadStatus;
use App\Models\Lead;

/**
 * Applies to a Lead that was just sent a message. Only a `new` one advances, so
 * one further along the pipeline is never moved back.
 *
 * The status is read from the database, so that a retry after a rolled back
 * attempt does not trust what that attempt left on the instance.
 */
final class MarkLeadAsContactedAction
{
    public function __construct(private readonly UpdateLeadStatusAction $updateLeadStatus) {}

    public function execute(Lead $lead): void
    {
        $current = $lead->fresh();

        if ($current?->status !== LeadStatus::NEW) {
            return;
        }

        $this->updateLeadStatus->execute($current, LeadStatus::CONTACTED);
    }
}
