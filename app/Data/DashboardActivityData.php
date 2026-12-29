<?php

namespace App\Data;

use Spatie\LaravelData\Data;

/**
 * One line of the dashboard's recent activity.
 */
final class DashboardActivityData extends Data
{
    public function __construct(
        public readonly string $type,
        public readonly int $lead_id,
        public readonly string $company_name,
        public readonly string $occurred_at,
    ) {}
}
