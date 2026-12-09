<?php

namespace App\Data;

use Spatie\LaravelData\Data;

final class FollowUpBatchData extends Data
{
    /**
     * @param  array<int, int|string>  $lead_ids
     */
    public function __construct(
        public readonly array $lead_ids,
        public readonly int $delay_min_seconds,
        public readonly int $delay_max_seconds,
        public readonly bool $is_automatic = false,
    ) {}
}
