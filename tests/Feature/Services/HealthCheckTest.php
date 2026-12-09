<?php

use App\Enums\CampaignStatus;
use App\Enums\FollowUpBatchStatus;
use App\Models\Campaign;
use App\Models\FollowUpBatch;
use App\Services\HealthCheck;
use App\Services\PulseWppClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

function healthCheckService(): HealthCheck
{
    return app(HealthCheck::class);
}

function fakeHealthGateway(bool $connected): void
{
    Http::fake(['pulse-wpp.test/whatsapp/status' => Http::response(['status' => $connected ? 'connected' : 'disconnected'])]);
    app()->instance(PulseWppClient::class, new PulseWppClient('http://pulse-wpp.test', 'testing-api-key'));
}

function insertQueuedJob(int $availableAt): void
{
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => $availableAt, 'created_at' => $availableAt]);
}

function insertFailedJob(DateTimeInterface $failedAt): void
{
    DB::table('failed_jobs')->insert(['uuid' => fake()->uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => $failedAt]);
}

beforeEach(function () {
    HealthCheck::recordSchedulerHeartbeat();
});

test('everything is healthy when nothing is wrong', function () {
    $report = healthCheckService()->run();

    expect($report->healthy())->toBeTrue()
        ->and(array_keys($report->checks))->toBe(['scheduler', 'queue', 'failed_jobs', 'database', 'gateway'])
        ->and($report->toArray()['healthy'])->toBeTrue();
});

test('scheduler is degraded without a heartbeat or with an old one', function () {
    Cache::forget(HealthCheck::HEARTBEAT_KEY);
    expect(healthCheckService()->run()->checks['scheduler']->healthy)->toBeFalse();

    HealthCheck::recordSchedulerHeartbeat();
    $this->travel(2)->minutes();
    expect(healthCheckService()->run()->checks['scheduler']->healthy)->toBeTrue();

    $this->travel(2)->minutes();
    $report = healthCheckService()->run();
    expect($report->checks['scheduler']->healthy)->toBeFalse()
        ->and($report->healthy())->toBeFalse();
});

test('scheduler threshold is configurable', function () {
    config(['health.scheduler_max_age_minutes' => 10]);
    $this->travel(5)->minutes();

    expect(healthCheckService()->run()->checks['scheduler']->healthy)->toBeTrue();
});

test('queue is degraded when the oldest job waits more than five minutes', function () {
    insertQueuedJob(now()->subMinutes(4)->timestamp);
    expect(healthCheckService()->run()->checks['queue']->healthy)->toBeTrue();

    insertQueuedJob(now()->subMinutes(6)->timestamp);
    expect(healthCheckService()->run()->checks['queue']->healthy)->toBeFalse();
});

test('queue ignores delayed and reserved jobs', function () {
    insertQueuedJob(now()->addHour()->timestamp);
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 1, 'reserved_at' => now()->subHour()->timestamp, 'available_at' => now()->subHour()->timestamp, 'created_at' => now()->subHour()->timestamp]);

    expect(healthCheckService()->run()->checks['queue']->healthy)->toBeTrue();
});

test('failed jobs in the last hour degrade, older ones do not', function () {
    insertFailedJob(now()->subHours(2));
    expect(healthCheckService()->run()->checks['failed_jobs']->healthy)->toBeTrue();

    insertFailedJob(now()->subMinutes(10));
    expect(healthCheckService()->run()->checks['failed_jobs']->healthy)->toBeFalse();
});

test('database is healthy when reachable', function () {
    expect(healthCheckService()->run()->checks['database']->healthy)->toBeTrue();
});

test('a disconnected gateway does not degrade with nothing running', function () {
    fakeHealthGateway(false);

    expect(healthCheckService()->run()->checks['gateway']->healthy)->toBeTrue();
});

test('a disconnected gateway degrades while a campaign is running', function () {
    fakeHealthGateway(false);
    Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);

    expect(healthCheckService()->run()->checks['gateway']->healthy)->toBeFalse();
});

test('a disconnected gateway degrades while a follow-up batch is running', function () {
    fakeHealthGateway(false);
    FollowUpBatch::factory()->create(['status' => FollowUpBatchStatus::RUNNING]);

    expect(healthCheckService()->run()->checks['gateway']->healthy)->toBeFalse();
});

test('a connected gateway is healthy while a campaign is running', function () {
    fakeHealthGateway(true);
    Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);

    expect(healthCheckService()->run()->checks['gateway']->healthy)->toBeTrue();
});
