<?php

namespace App\Data;

use App\Enums\PulseWppErrorCode;
use Spatie\LaravelData\Data;

/**
 * A Follow-up whose send was rejected and has not gone out since.
 */
final class FailedFollowUpData extends Data
{
    public function __construct(
        public readonly int $id,
        public readonly int $lead_id,
        public readonly string $company_name,
        public readonly int $step_number,
        public readonly ?PulseWppErrorCode $error_code,
    ) {}
}
