<?php

use App\Enums\FollowUpBatchStatus;
use App\Enums\FollowUpStatus;
use App\Enums\LeadStatus;
use App\Enums\MessageStatus;
use App\Jobs\SendFollowUpJob;
use App\Models\CadenceStep;
use App\Models\Conversation;
use App\Models\FollowUp;
use App\Models\FollowUpBatch;
use App\Models\FollowUpSetting;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\Message;
use App\Models\User;
use App\Services\PulseWppClient;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

// 2026-12-07 is a Monday.
beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner);
    config(['services.pulse_wpp.webhook_secret' => 'secret', 'services.pulse_wpp.owner_id' => $this->owner->id]);

    foreach ([3 => 'Dia 3, {nome}', 5 => 'Dia 5, {nome}'] as $day => $content) {
        CadenceStep::factory()->create(['user_id' => $this->owner->id, 'day' => $day, 'content' => $content]);
    }

    $this->travelTo('2026-12-07 15:00:00');
});

/**
 * @param  array<string, mixed>  $lead
 */
function leadDueForFollowUp(array $lead = []): Lead
{
    $lead = Lead::factory()->create(['company_name' => 'Padaria Sol', 'phone' => '(82) 99999-8888', 'status' => LeadStatus::NEW, ...$lead]);

    LeadCadence::factory()->create([
        'lead_id' => $lead->id,
        'steps_sent' => 0,
        'step_anchor_on' => '2026-12-05',
        'next_follow_up_on' => '2026-12-07',
    ]);

    return $lead;
}

/**
 * The gateway answers every send with this error, or succeeds when there is none.
 */
function gatewaySending(?string $errorCode = null, int $status = 504): void
{
    Http::fake([
        'pulse-wpp.test/whatsapp/status' => Http::response(['status' => 'connected']),
        'pulse-wpp.test/messages' => fn (Request $request) => $errorCode === null
            ? Http::response(['success' => true, 'messageId' => $request['messageId']])
            : Http::response(['success' => false, 'error' => ['code' => $errorCode, 'message' => 'nope']], $status),
    ]);
}

function startFollowUpBatch(Lead ...$leads): void
{
    test()->post(route('follow-ups.batches.store'), [
        'lead_ids' => array_map(fn (Lead $lead): int => $lead->id, $leads),
        'delay_min_seconds' => 30,
        'delay_max_seconds' => 60,
    ])->assertRedirect();
}

function reportFollowUpSent(string $messageId): void
{
    $body = json_encode([
        'eventId' => 'event-'.$messageId,
        'messageId' => $messageId,
        'phone' => '5582999998888',
        'direction' => 'outbound',
        'origin' => 'gatewayApi',
        'type' => 'text',
        'text' => 'Dia 3, Padaria Sol',
        'timestamp' => now()->toIso8601String(),
    ], JSON_THROW_ON_ERROR);

    test()->call('POST', route('webhooks.pulse-wpp'), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PULSE_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, 'secret'),
    ], content: $body)->assertSuccessful();
}

test('an unconfirmed Follow-up advances the Cadence and is not sent again', function () {
    gatewaySending('MESSAGE_SEND_UNCONFIRMED');
    $lead = leadDueForFollowUp();

    startFollowUpBatch($lead);

    $followUp = FollowUp::query()->sole();
    $cadence = LeadCadence::query()->where('lead_id', $lead->id)->sole();
    expect($followUp->status)->toBe(FollowUpStatus::UNCONFIRMED)
        ->and($followUp->sent_at)->not->toBeNull()
        ->and(Message::query()->sole()->status)->toBe(MessageStatus::UNCONFIRMED)
        ->and($cadence->steps_sent)->toBe(1)
        ->and($cadence->next_follow_up_on->toDateString())->toBe('2026-12-09')
        ->and($lead->refresh()->status)->toBe(LeadStatus::CONTACTED)
        ->and(FollowUpBatch::query()->sole()->status)->toBe(FollowUpBatchStatus::COMPLETED);

    startFollowUpBatch($lead);

    Http::assertSentCount(3); // The two status checks and the one send.
});

test('an unconfirmed Follow-up counts in the daily limit and is not a failed one', function () {
    gatewaySending('MESSAGE_SEND_UNCONFIRMED');
    FollowUpSetting::factory()->create(['user_id' => $this->owner->id, 'daily_limit' => 1, 'automatic_for_all' => true]);
    startFollowUpBatch(leadDueForFollowUp());
    leadDueForFollowUp(['company_name' => 'Bar Lua', 'phone' => '(82) 98888-7777']);

    $this->artisan('follow-ups:run')->assertSuccessful();
    $this->actingAs($this->owner);

    expect(FollowUp::query()->count())->toBe(1);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('failedFollowUps', 0));
});

test('the batch progress shows the unconfirmed ones apart, as processed', function () {
    Queue::fake();
    gatewaySending('MESSAGE_SEND_UNCONFIRMED');
    startFollowUpBatch(leadDueForFollowUp(), leadDueForFollowUp(['phone' => '(82) 98888-7777']));
    (new SendFollowUpJob(FollowUp::query()->oldest('id')->firstOrFail()))->handle(app(PulseWppClient::class));

    $expected = ['sent' => 0, 'failed' => 0, 'unconfirmed' => 1, 'skipped' => 0, 'pending' => 1, 'total' => 2];

    $this->get(route('follow-ups.index'))->assertInertia(fn (Assert $page) => $page->where('runningBatch', $expected));
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('runningSend.unconfirmed', 1));
});

test('a report of the message marks the Follow-up sent', function () {
    gatewaySending('MESSAGE_SEND_UNCONFIRMED');
    $lead = leadDueForFollowUp();
    startFollowUpBatch($lead);

    reportFollowUpSent(Message::query()->sole()->whatsapp_message_id);
    $this->actingAs($this->owner);

    expect(FollowUp::query()->sole()->status)->toBe(FollowUpStatus::SENT)
        ->and(Message::query()->sole()->status)->toBe(MessageStatus::SENT)
        ->and(LeadCadence::query()->where('lead_id', $lead->id)->sole()->steps_sent)->toBe(1);
});

test('a report that beats the gateway answer leaves the Follow-up sent', function () {
    $lead = leadDueForFollowUp();
    Http::fake([
        'pulse-wpp.test/whatsapp/status' => Http::response(['status' => 'connected']),
        'pulse-wpp.test/messages' => function (Request $request) {
            reportFollowUpSent($request['messageId']);
            test()->actingAs(test()->owner);

            return Http::response(['success' => false, 'error' => ['code' => 'MESSAGE_SEND_UNCONFIRMED', 'message' => 'nope']], 504);
        },
    ]);

    startFollowUpBatch($lead);

    expect(FollowUp::query()->sole()->status)->toBe(FollowUpStatus::SENT)
        ->and(Message::query()->count())->toBe(1)
        ->and(LeadCadence::query()->where('lead_id', $lead->id)->sole()->steps_sent)->toBe(1);
});

/**
 * A job stopped while the gateway was being called: nothing after the call ran.
 */
function interruptedDuringTheSend(Lead $lead): FollowUp
{
    Queue::fake();
    Http::fake([
        'pulse-wpp.test/whatsapp/status' => Http::response(['status' => 'connected']),
        'pulse-wpp.test/messages' => fn () => throw new RuntimeException('killed'),
    ]);
    startFollowUpBatch($lead);
    $followUp = FollowUp::query()->sole();

    expect(fn () => (new SendFollowUpJob($followUp))->handle(app(PulseWppClient::class)))->toThrow(RuntimeException::class);
    test()->actingAs(test()->owner);

    return $followUp;
}

test('a job interrupted after the gateway was called leaves it unconfirmed', function () {
    $lead = leadDueForFollowUp();
    $followUp = interruptedDuringTheSend($lead);

    (new SendFollowUpJob($followUp))->failed(new RuntimeException('killed'));
    test()->actingAs($this->owner);
    (new SendFollowUpJob($followUp))->failed(new RuntimeException('killed again'));
    $this->actingAs($this->owner);

    expect($followUp->refresh()->status)->toBe(FollowUpStatus::UNCONFIRMED)
        ->and($followUp->sent_at)->not->toBeNull()
        ->and(Message::query()->sole()->status)->toBe(MessageStatus::UNCONFIRMED)
        ->and(LeadCadence::query()->where('lead_id', $lead->id)->sole()->steps_sent)->toBe(1)
        ->and($lead->refresh()->status)->toBe(LeadStatus::CONTACTED)
        ->and(FollowUpBatch::query()->sole()->status)->toBe(FollowUpBatchStatus::COMPLETED);
});

test('a job interrupted before the gateway was called leaves it failed, with no Conversation', function () {
    Queue::fake();
    gatewaySending();
    $lead = leadDueForFollowUp();
    startFollowUpBatch($lead);
    $followUp = FollowUp::query()->sole();
    $followUp->update(['status' => FollowUpStatus::PROCESSING]);

    (new SendFollowUpJob($followUp))->failed(new RuntimeException('killed'));
    $this->actingAs($this->owner);

    expect($followUp->refresh()->status)->toBe(FollowUpStatus::FAILED)
        ->and(Conversation::query()->count())->toBe(0)
        ->and(LeadCadence::query()->where('lead_id', $lead->id)->sole()->steps_sent)->toBe(0);
});

test('a certain failure to a number without a Conversation leaves none', function () {
    gatewaySending('MESSAGE_SEND_FAILED', 422);

    startFollowUpBatch(leadDueForFollowUp());

    expect(FollowUp::query()->sole()->status)->toBe(FollowUpStatus::FAILED)
        ->and(Conversation::query()->count())->toBe(0)
        ->and(Message::query()->count())->toBe(0);
});

test('a certain failure keeps a Conversation that was there before, even an empty one', function () {
    gatewaySending('MESSAGE_SEND_FAILED', 422);
    $conversation = Conversation::factory()->create(['phone' => '5582999998888']);

    startFollowUpBatch(leadDueForFollowUp());

    expect(FollowUp::query()->sole()->status)->toBe(FollowUpStatus::FAILED)
        ->and(Conversation::query()->sole()->is($conversation))->toBeTrue()
        ->and(Message::query()->sole()->status)->toBe(MessageStatus::FAILED);
});

test('an attempt that cannot be recorded fails, sends nothing and logs no content', function () {
    gatewaySending();
    Message::creating(fn (Message $message) => throw new QueryException('sqlite', 'insert into "messages" ...', [$message->content], new PDOException('disk I/O error')));
    $log = Log::spy();
    $log->shouldReceive('channel')->andReturnSelf();

    startFollowUpBatch(leadDueForFollowUp());

    Http::assertSentCount(1); // The status check.
    expect(FollowUp::query()->sole()->status)->toBe(FollowUpStatus::FAILED)
        ->and(Conversation::query()->count())->toBe(0);
    $log->shouldHaveReceived('error')->once()->withArgs(fn (string $event, array $context) => $event === 'follow_up.record_failed'
        && ! isset($context['exception'])
        && ! str_contains((string) json_encode($context), 'Padaria'));
});
