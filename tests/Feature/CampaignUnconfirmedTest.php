<?php

use App\Actions\RenderMessageTemplateAction;
use App\Enums\CadenceStatus;
use App\Enums\CampaignRecipientStatus;
use App\Enums\CampaignStatus;
use App\Enums\LeadStatus;
use App\Enums\MessageStatus;
use App\Jobs\SendCampaignRecipientJob;
use App\Models\Campaign;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    config(['services.pulse_wpp.webhook_secret' => 'secret', 'services.pulse_wpp.owner_id' => auth()->id()]);
    Queue::fake();
});

/**
 * Fakes the gateway, answering every send with what $send gives.
 */
function fakeCampaignGateway(Closure $send): void
{
    Http::fake([
        'pulse-wpp.test/whatsapp/status' => Http::response(['status' => 'connected']),
        'pulse-wpp.test/messages' => $send,
    ]);
}

function sendIsUnconfirmed(): Closure
{
    return fn () => Http::response(['success' => false, 'error' => ['code' => 'MESSAGE_SEND_UNCONFIRMED', 'message' => 'nope']], 504);
}

function startCampaignTo(Lead ...$leads): Campaign
{
    test()->post(route('campaigns.store'), [
        'name' => 'Lançamento',
        'lead_ids' => array_map(fn (Lead $lead): int => $lead->id, $leads),
        'messages' => ['Olá {nome}'],
        'delay_min_seconds' => 30,
        'delay_max_seconds' => 90,
        'start' => true,
    ])->assertSessionHasNoErrors();

    return Campaign::query()->latest('id')->firstOrFail();
}

/**
 * Works through every job the Campaign queues.
 */
function workCampaignJobs(): void
{
    for ($next = 0; $next < count($jobs = Queue::pushed(SendCampaignRecipientJob::class)); $next++) {
        $jobs[$next]->handle(app(RenderMessageTemplateAction::class));
    }
}

function runCampaign(Lead ...$leads): Campaign
{
    $campaign = startCampaignTo(...$leads);
    workCampaignJobs();

    return $campaign->refresh();
}

/**
 * The first job dies in the middle of the gateway call, and Laravel reports it.
 */
function interruptCampaignSend(Lead $lead): Campaign
{
    fakeCampaignGateway(fn () => throw new RuntimeException('killed'));
    $campaign = startCampaignTo($lead);
    $job = Queue::pushed(SendCampaignRecipientJob::class)->sole();

    rescue(fn () => $job->handle(app(RenderMessageTemplateAction::class)), report: false);
    (new SendCampaignRecipientJob($job->recipient->fresh()))->failed(new RuntimeException('killed'));

    return $campaign->refresh();
}

function reportDelivery(string $messageId, string $phone): void
{
    $body = json_encode([
        'eventId' => fake()->uuid(),
        'messageId' => $messageId,
        'phone' => $phone,
        'direction' => 'outbound',
        'origin' => 'api',
        'type' => 'text',
        'text' => 'Olá',
        'timestamp' => now()->toIso8601String(),
    ], JSON_THROW_ON_ERROR);

    test()->call('POST', route('webhooks.pulse-wpp'), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PULSE_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, 'secret'),
    ], content: $body)->assertSuccessful();
}

test('the message is recorded as unconfirmed before the gateway is called', function () {
    $stored = null;
    fakeCampaignGateway(function (Request $request) use (&$stored) {
        $stored = DB::table('messages')->first(['whatsapp_message_id', 'status']);

        return Http::response(['success' => true, 'messageId' => $request['messageId']]);
    });

    runCampaign(Lead::factory()->create(['phone' => '(82) 99999-8888']));

    Http::assertSent(fn (Request $request) => ! str_ends_with($request->url(), '/messages')
        || $request['messageId'] === $stored->whatsapp_message_id);
    expect($stored->status)->toBe('unconfirmed')
        ->and(Message::sole()->status)->toBe(MessageStatus::SENT);
});

test('a send of unknown outcome leaves the recipient unconfirmed, counted as sent', function (Closure $gateway) {
    fakeCampaignGateway($gateway);
    $lead = Lead::factory()->create(['phone' => '(82) 99999-8888', 'status' => LeadStatus::NEW]);

    $campaign = runCampaign($lead);

    expect($campaign->status)->toBe(CampaignStatus::COMPLETED)
        ->and(Message::sole()->status)->toBe(MessageStatus::UNCONFIRMED)
        ->and($lead->fresh()->status)->toBe(LeadStatus::CONTACTED)
        ->and(LeadCadence::where('lead_id', $lead->id)->value('status'))->toBe(CadenceStatus::ACTIVE);
    $this->get(route('campaigns.show', $campaign))->assertInertia(fn (Assert $page) => $page
        ->where('recipients.data.0.status', 'unconfirmed')
        ->where('progress.sent', 0)
        ->where('progress.failed', 0)
        ->where('progress.unconfirmed', 1)
        ->where('progress.pending', 0)
        ->where('progress.total', 1)
        ->where('campaign.can_retry_failed', false)
        ->has('failedRecipients', 0));
    $this->get(route('campaigns.index'))->assertInertia(fn (Assert $page) => $page
        ->where('campaigns.data.0.unconfirmed_count', 1)
        ->where('campaigns.data.0.sent_count', 0));
})->with([
    'the gateway does not know' => [sendIsUnconfirmed()],
    'timeout' => [fn () => fn () => throw new ConnectionException('cURL error 28: Operation timed out')],
]);

test('a report turns the unconfirmed recipient and message into sent ones', function () {
    fakeCampaignGateway(sendIsUnconfirmed());
    $campaign = runCampaign(Lead::factory()->create(['phone' => '(82) 99999-8888']));

    reportDelivery(Message::sole()->whatsapp_message_id, '5582999998888');

    expect(Message::sole()->status)->toBe(MessageStatus::SENT)
        ->and($campaign->recipients()->sole()->status)->toBe(CampaignRecipientStatus::SENT);
});

test('a job that dies after calling the gateway leaves the recipient unconfirmed', function () {
    $lead = Lead::factory()->create(['phone' => '(82) 99999-8888', 'status' => LeadStatus::NEW]);

    $campaign = interruptCampaignSend($lead);

    expect($campaign->recipients()->sole()->status)->toBe(CampaignRecipientStatus::UNCONFIRMED)
        ->and($campaign->status)->toBe(CampaignStatus::COMPLETED)
        ->and(Message::sole()->status)->toBe(MessageStatus::UNCONFIRMED)
        ->and($lead->fresh()->status)->toBe(LeadStatus::CONTACTED)
        ->and(LeadCadence::where('lead_id', $lead->id)->exists())->toBeTrue();
});

test('a certain failure to a new number leaves no Conversation behind', function () {
    fakeCampaignGateway(fn () => Http::response(['success' => false, 'error' => ['code' => 'MESSAGE_SEND_FAILED', 'message' => 'nope']], 502));

    $campaign = runCampaign(Lead::factory()->create(['phone' => '(82) 99999-8888']));

    expect($campaign->recipients()->sole()->status)->toBe(CampaignRecipientStatus::FAILED)
        ->and(Conversation::count())->toBe(0)
        ->and(Message::count())->toBe(0);
});

test('a Phone correction takes the Lead from an unconfirmed recipient of the old number', function () {
    fakeCampaignGateway(sendIsUnconfirmed());
    $lead = Lead::factory()->create(['phone' => '(82) 99999-8888', 'status' => LeadStatus::NEW]);
    $campaign = runCampaign($lead);

    $this->put(route('leads.update', $lead), [
        ...$lead->fresh()->only(['company_name', 'phone']),
        'status' => $lead->fresh()->status->value,
        'phone' => '(82) 98888-7777',
        'is_phone_correction' => true,
    ])->assertSessionHasNoErrors();

    expect($campaign->recipients()->sole()->lead_id)->toBeNull()
        ->and($lead->fresh()->status)->toBe(LeadStatus::NEW);
});

test('a report turns an interrupted send into a sent one', function () {
    $campaign = interruptCampaignSend(Lead::factory()->create(['phone' => '(82) 99999-8888']));

    reportDelivery(Message::sole()->whatsapp_message_id, '5582999998888');

    expect($campaign->recipients()->sole()->status)->toBe(CampaignRecipientStatus::SENT)
        ->and(Message::count())->toBe(1);
});

test('an interrupted attempt that certainly failed keeps a Conversation that was there before', function () {
    $conversation = Conversation::factory()->create(['phone' => '5582999998888']);
    fakeCampaignGateway(fn () => throw new RuntimeException('killed'));
    startCampaignTo(Lead::factory()->create(['phone' => '(82) 99999-8888']));
    $job = Queue::pushed(SendCampaignRecipientJob::class)->sole();
    rescue(fn () => $job->handle(app(RenderMessageTemplateAction::class)), report: false);
    Message::sole()->update(['status' => MessageStatus::FAILED]);

    (new SendCampaignRecipientJob($job->recipient->fresh()))->failed(new RuntimeException('killed'));
    $this->actingAs(User::query()->sole());

    expect(Conversation::query()->sole()->is($conversation))->toBeTrue()
        ->and(Message::sole()->status)->toBe(MessageStatus::FAILED);
});
