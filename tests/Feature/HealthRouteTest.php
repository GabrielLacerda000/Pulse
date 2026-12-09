<?php

use App\Services\HealthCheck;
use App\Services\PulseWppClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    config(['health.token' => 'secret-token']);
    Http::fake(['pulse-wpp.test/whatsapp/status' => Http::response(['status' => 'connected'])]);
    app()->instance(PulseWppClient::class, new PulseWppClient('http://pulse-wpp.test', 'testing-api-key'));
});

test('correct token and healthy system returns 200 with the checks', function () {
    HealthCheck::recordSchedulerHeartbeat();

    $this->getJson(route('health'), ['Authorization' => 'Bearer secret-token'])
        ->assertOk()
        ->assertJsonPath('healthy', true)
        ->assertJsonPath('checks.scheduler.status', 'ok')
        ->assertJsonStructure(['checks' => ['scheduler', 'queue', 'failed_jobs', 'database', 'gateway']]);
});

test('correct token and degraded system returns 503 with the checks', function () {
    $this->getJson(route('health'), ['Authorization' => 'Bearer secret-token'])
        ->assertStatus(503)
        ->assertJsonPath('healthy', false)
        ->assertJsonPath('checks.scheduler.status', 'degraded');
});

test('a broken database answers 503, not 500', function () {
    HealthCheck::recordSchedulerHeartbeat();
    Schema::drop('jobs');

    $this->getJson(route('health'), ['Authorization' => 'Bearer secret-token'])
        ->assertStatus(503)
        ->assertJsonPath('checks.queue.status', 'degraded');
});

test('missing or wrong token is rejected without check details', function (?string $header) {
    $response = $this->getJson(route('health'), $header === null ? [] : ['Authorization' => $header]);

    $response->assertUnauthorized()->assertJsonMissingPath('checks')->assertJsonMissingPath('healthy');
})->with([
    'missing' => [null],
    'wrong' => ['Bearer nope'],
    'not bearer' => ['secret-token'],
]);

test('unconfigured token makes the route respond 404', function (?string $token) {
    config(['health.token' => $token]);

    $this->getJson(route('health'), ['Authorization' => 'Bearer '.$token])->assertNotFound();
})->with([null, '']);

test('up stays public', function () {
    $this->get('/up')->assertOk();
});
