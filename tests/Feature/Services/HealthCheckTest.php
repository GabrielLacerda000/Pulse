<?php

use App\Enums\CampaignStatus;
use App\Enums\FollowUpBatchStatus;
use App\Enums\MessageAuthor;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\PulseWppErrorCode;
use App\Enums\ResponseMode;
use App\Models\AgentSetting;
use App\Models\Campaign;
use App\Models\Conversation;
use App\Models\FollowUpBatch;
use App\Models\Lead;
use App\Models\Message;
use App\Services\HealthCheck;
use App\Services\PulseWppClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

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

test('a failed Agent send degrades the gateway check', function () {
    fakeHealthGateway(false);
    Message::factory()->create(['author' => MessageAuthor::AGENT, 'direction' => MessageDirection::OUTBOUND, 'status' => MessageStatus::FAILED]);

    expect(healthCheckService()->run()->checks['gateway']->healthy)->toBeFalse();
});

test('an Agent send that goes through afterwards clears the failure', function () {
    $send = ['author' => MessageAuthor::AGENT, 'direction' => MessageDirection::OUTBOUND];
    Message::factory()->create([...$send, 'status' => MessageStatus::FAILED, 'sent_at' => now()->subMinutes(5)]);
    Message::factory()->create([...$send, 'status' => MessageStatus::SENT]);

    expect(healthCheckService()->run()->checks['gateway']->healthy)->toBeTrue();
});

test('failed sends outside the window, or by the User, do not degrade', function () {
    $send = ['direction' => MessageDirection::OUTBOUND, 'status' => MessageStatus::FAILED];
    Message::factory()->create([...$send, 'author' => MessageAuthor::AGENT, 'sent_at' => now()->subHours(2)]);
    Message::factory()->create([...$send, 'author' => MessageAuthor::USER]);

    expect(healthCheckService()->run()->checks['gateway']->healthy)->toBeTrue();
});

test('a disconnected gateway stays degraded after the failed Agent send ages out', function () {
    fakeHealthGateway(false);
    AgentSetting::factory()->create();
    Message::factory()->create(['author' => MessageAuthor::AGENT, 'direction' => MessageDirection::OUTBOUND, 'status' => MessageStatus::FAILED]);

    $this->travel(61)->minutes();

    expect(healthCheckService()->run()->checks['gateway']->healthy)->toBeFalse();
});

test('a disconnected gateway degrades while a Conversation is set to automatic', function () {
    fakeHealthGateway(false);
    $setting = AgentSetting::factory()->create(['default_response_mode' => ResponseMode::MANUAL]);
    Conversation::factory()->create([
        'user_id' => $setting->user_id,
        'lead_id' => Lead::factory()->create(['user_id' => $setting->user_id])->id,
        'response_mode' => ResponseMode::AUTOMATIC,
    ]);

    expect(healthCheckService()->run()->checks['gateway']->healthy)->toBeFalse();
});

test('a disconnected gateway does not degrade when the Agent sends nothing on its own', function (Closure $arrange) {
    fakeHealthGateway(false);
    $arrange();

    expect(healthCheckService()->run()->checks['gateway']->healthy)->toBeTrue();
})->with([
    'suggestion mode' => [fn () => AgentSetting::factory()->create(['default_response_mode' => ResponseMode::SUGGESTION])],
    'no provider configured' => [fn () => AgentSetting::factory()->create(['api_key' => null])],
    'not the gateway owner' => [function () {
        $setting = AgentSetting::factory()->create();
        config()->set('services.pulse_wpp.owner_id', $setting->user_id + 1);
    }],
]);

function failedAgentSend(PulseWppErrorCode $errorCode, array $attributes = []): Message
{
    return Message::factory()->create([
        'author' => MessageAuthor::AGENT,
        'direction' => MessageDirection::OUTBOUND,
        'status' => MessageStatus::FAILED,
        'error_code' => $errorCode,
        ...$attributes,
    ]);
}

test('one Conversation rejected by a connected gateway does not degrade', function () {
    fakeHealthGateway(true);
    $first = failedAgentSend(PulseWppErrorCode::MESSAGE_SEND_FAILED);
    failedAgentSend(PulseWppErrorCode::MESSAGE_SEND_FAILED, ['conversation_id' => $first->conversation_id]);

    expect(healthCheckService()->run()->checks['gateway']->healthy)->toBeTrue();
});

test('a connected gateway rejecting several Conversations degrades', function () {
    fakeHealthGateway(true);
    failedAgentSend(PulseWppErrorCode::MESSAGE_SEND_FAILED);
    failedAgentSend(PulseWppErrorCode::MESSAGE_SEND_FAILED);

    expect(healthCheckService()->run()->checks['gateway']->healthy)->toBeFalse();
});

test('connection failures are forgotten once the gateway is back', function () {
    fakeHealthGateway(true);
    failedAgentSend(PulseWppErrorCode::WHATSAPP_NOT_CONNECTED);
    failedAgentSend(PulseWppErrorCode::PROVIDER_UNREACHABLE);

    expect(healthCheckService()->run()->checks['gateway']->healthy)->toBeTrue();
});

test('the failed Agent sends are found through an index', function () {
    DB::enableQueryLog();
    healthCheckService()->run();
    $query = collect(DB::getQueryLog())->sole(fn (array $query): bool => str_contains($query['query'], 'from "messages"'));

    $plan = collect(DB::select('explain query plan '.$query['query'], $query['bindings']))->pluck('detail')->implode('; ');

    expect($plan)->toContain('messages_author_sent_at_index')
        ->not->toContain('TEMP B-TREE');
});

test('the gateway check leaves no whatsapp.api event in the call log', function () {
    fakeHealthGateway(true);
    Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    $channel = Mockery::spy();
    Log::shouldReceive('channel')->with('events')->andReturn($channel);

    healthCheckService()->run();

    $channel->shouldNotHaveReceived('info');
    $channel->shouldNotHaveReceived('warning');
});

test('an unreachable gateway degrades without leaving a whatsapp.api event', function () {
    Http::fake(['pulse-wpp.test/*' => Http::response([], 500)]);
    app()->instance(PulseWppClient::class, new PulseWppClient('http://pulse-wpp.test', 'testing-api-key'));
    Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    $channel = Mockery::spy();
    Log::shouldReceive('channel')->with('events')->andReturn($channel);

    expect(healthCheckService()->run()->checks['gateway']->healthy)->toBeFalse();
    $channel->shouldNotHaveReceived('warning');
});

test('a broken database degrades the checks instead of throwing', function () {
    Schema::drop('jobs');
    Schema::drop('failed_jobs');

    $report = healthCheckService()->run();

    expect($report->checks['queue']->healthy)->toBeFalse()
        ->and($report->checks['failed_jobs']->healthy)->toBeFalse()
        ->and($report->checks['queue']->detail)->not->toContain('SQLSTATE')
        ->and($report->failing())->toBe(['queue', 'failed_jobs']);
});

test('a broken cache degrades the scheduler check instead of throwing', function () {
    Cache::shouldReceive('get')->andThrow(new RuntimeException('redis password leaked'));

    $check = healthCheckService()->run()->checks['scheduler'];

    expect($check->healthy)->toBeFalse()->and($check->detail)->not->toContain('redis');
});

test('a broken gateway lookup degrades instead of throwing', function () {
    Schema::drop('campaigns');

    $check = healthCheckService()->run()->checks['gateway'];

    expect($check->healthy)->toBeFalse()->and($check->detail)->not->toContain('SQLSTATE');
});

test('a connected gateway is healthy while a campaign is running', function () {
    fakeHealthGateway(true);
    Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);

    expect(healthCheckService()->run()->checks['gateway']->healthy)->toBeTrue();
});
