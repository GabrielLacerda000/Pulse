<?php

namespace App\Data;

use App\Enums\RunningSend;
use Spatie\LaravelData\Data;

/**
 * How far the bulk send in progress has got. The Campaign fields are null for a
 * Follow-up batch.
 */
final class RunningSendData extends Data
{
    public function __construct(
        public readonly RunningSend $type,
        public readonly ?int $campaign_id,
        public readonly ?string $campaign_name,
        public readonly int $sent,
        public readonly int $failed,
        public readonly int $pending,
        public readonly int $total,
        public readonly int $unconfirmed = 0,
    ) {}
}
