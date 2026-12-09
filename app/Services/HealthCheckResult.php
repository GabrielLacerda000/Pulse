<?php

namespace App\Services;

final readonly class HealthCheckResult
{
    public function __construct(public bool $healthy, public string $detail = '') {}
}
