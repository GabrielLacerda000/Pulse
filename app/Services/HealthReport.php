<?php

namespace App\Services;

/**
 * The outcome of one HealthCheck run: one result per check plus the overall verdict.
 */
final readonly class HealthReport
{
    /**
     * @param  array<string, HealthCheckResult>  $checks
     */
    public function __construct(public array $checks) {}

    public function healthy(): bool
    {
        return collect($this->checks)->every(fn (HealthCheckResult $check): bool => $check->healthy);
    }

    /**
     * @return list<string> Names of the checks that are degraded.
     */
    public function failing(): array
    {
        return collect($this->checks)->reject(fn (HealthCheckResult $check): bool => $check->healthy)->keys()->all();
    }

    /**
     * @return array{healthy: bool, checks: array<string, array{status: string, detail: string}>}
     */
    public function toArray(): array
    {
        return [
            'healthy' => $this->healthy(),
            'checks' => collect($this->checks)->map(fn (HealthCheckResult $check): array => [
                'status' => $check->healthy ? 'ok' : 'degraded',
                'detail' => $check->detail,
            ])->all(),
        ];
    }
}
