<?php

namespace App\Data;

use Spatie\LaravelData\Data;

/**
 * A dashboard number and what it was one period earlier. `previous` is null
 * when the history does not reach that far.
 */
final class DashboardMetricData extends Data
{
    public function __construct(
        public readonly float $value,
        public readonly ?float $previous,
    ) {}
}
