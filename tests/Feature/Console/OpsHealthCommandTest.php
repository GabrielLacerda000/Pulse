<?php

use App\Services\HealthCheck;
use App\Services\PulseWppClient;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Http::fake(['pulse-wpp.test/whatsapp/status' => Http::response(['status' => 'connected'])]);
    app()->instance(PulseWppClient::class, new PulseWppClient('http://pulse-wpp.test', 'testing-api-key'));
    $this->channel = Mockery::spy();
    Log::shouldReceive('channel')->with('events')->andReturn($this->channel);
});

test('follow-ups:run records the scheduler heartbeat', function () {
    $this->artisan('follow-ups:run')->assertSuccessful();

    expect(Cache::get(HealthCheck::HEARTBEAT_KEY))->toBe(now()->timestamp);
});

test('ops:health exits zero and logs nothing when healthy', function () {
    HealthCheck::recordSchedulerHeartbeat();

    $this->artisan('ops:health')->assertSuccessful();

    $this->channel->shouldNotHaveReceived('error');
    $this->channel->shouldNotHaveReceived('info');
});

test('ops:health exits non-zero and logs degraded once on the state change', function () {
    $this->artisan('ops:health')->assertFailed();
    $this->artisan('ops:health')->assertFailed();

    $this->channel->shouldHaveReceived('error')
        ->withArgs(fn (string $event, array $context) => $event === 'ops.health.degraded' && $context['failing'] === ['scheduler'])
        ->once();
});

test('ops:health logs recovered once when it comes back', function () {
    $this->artisan('ops:health')->assertFailed();

    HealthCheck::recordSchedulerHeartbeat();
    $this->artisan('ops:health')->assertSuccessful();
    $this->artisan('ops:health')->assertSuccessful();

    $this->channel->shouldHaveReceived('info')
        ->withArgs(fn (string $event) => $event === 'ops.health.recovered')
        ->once();
});

test('ops:health still logs degraded when the database is down', function () {
    HealthCheck::recordSchedulerHeartbeat();
    Schema::drop('jobs');

    $this->artisan('ops:health')->assertFailed();

    $this->channel->shouldHaveReceived('error')
        ->withArgs(fn (string $event, array $context) => $event === 'ops.health.degraded' && $context['failing'] === ['queue'])
        ->once();
});

test('ops:health survives a broken cache', function () {
    Cache::shouldReceive('get')->andThrow(new RuntimeException('cache down'));
    Cache::shouldReceive('forever')->andThrow(new RuntimeException('cache down'));
    Cache::shouldReceive('forget')->andThrow(new RuntimeException('cache down'));

    $this->artisan('ops:health')->assertFailed();

    $this->channel->shouldHaveReceived('error')
        ->withArgs(fn (string $event) => $event === 'ops.health.degraded')
        ->once();
});

test('ops:health runs every five minutes without overlapping', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command, 'ops:health'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/5 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});
