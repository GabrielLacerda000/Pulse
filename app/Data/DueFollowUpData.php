<?php

namespace App\Data;

use Spatie\LaravelData\Data;

/**
 * A Follow-up due today or overdue, with the exact text it would send.
 */
final class DueFollowUpData extends Data
{
    public function __construct(
        public readonly int $lead_id,
        public readonly string $company_name,
        public readonly string $phone,
        public readonly int $step,
        public readonly int $step_number,
        public readonly int $total_steps,
        public readonly string $due_on,
        public readonly bool $is_overdue,
        public readonly string $content,
    ) {}
}
