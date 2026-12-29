<?php

namespace App\Data;

use App\Enums\MessageDirection;
use Spatie\LaravelData\Data;

/**
 * A Lead on the dashboard's small pipeline board. With no message yet,
 * `direction` is null and `last_activity_at` is when the Lead was created.
 */
final class PipelineCardData extends Data
{
    public function __construct(
        public readonly int $id,
        public readonly string $company_name,
        public readonly ?string $detail,
        public readonly ?MessageDirection $direction,
        public readonly string $last_activity_at,
    ) {}
}
