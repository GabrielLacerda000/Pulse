<?php

use App\Enums\LeadStatus;
use App\Enums\MessageAuthor;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    config(['services.pulse_wpp.webhook_secret' => 'secret', 'services.pulse_wpp.owner_id' => auth()->id()]);
});

function replyTo(Conversation $conversation, string $content = 'Bom dia!'): void
{
    test()->post(route('conversations.messages.store', $conversation), ['content' => $content])->assertRedirect();
}

function gatewayError(string $code, int $status): Closure
{
    return fn () => Http::response(['success' => false, 'error' => ['code' => $code, 'message' => 'nope']], $status);
}

function connectionError(string $message): Closure
{
    return fn () => throw new ConnectionException($message);
}

test('the message is stored as unconfirmed, with a new id, before the gateway is called', function () {
    $stored = [];
    $requested = [];
    Http::fake(function (Request $request) use (&$stored, &$requested) {
        $stored[] = DB::table('messages')->latest('id')->first(['whatsapp_message_id', 'status']);
        $requested[] = $request['messageId'];

        return Http::response(['success' => true, 'messageId' => $request['messageId']]);
    });
    $conversation = Conversation::factory()->create();

    replyTo($conversation, 'um');
    replyTo($conversation, 'dois');

    expect($requested)->each->toMatch('/^3EB0[0-9A-F]{18}$/')
        ->and(array_unique($requested))->toHaveCount(2)
        ->and(array_column($stored, 'whatsapp_message_id'))->toBe($requested)
        ->and(array_column($stored, 'status'))->toBe(['unconfirmed', 'unconfirmed'])
        ->and($conversation->messages()->pluck('status')->all())->toBe([MessageStatus::SENT, MessageStatus::SENT])
        ->and($conversation->messages()->pluck('whatsapp_message_id')->all())->toBe($requested);
});

test('nothing is sent when the message cannot be recorded', function () {
    Http::fake();
    $conversation = Conversation::factory()->create();
    Message::creating(fn () => throw new PDOException('disk I/O error'));

    replyTo($conversation);

    Http::assertNothingSent();
    expect(Message::count())->toBe(0);
});

test('a send of unknown outcome leaves the message unconfirmed', function (Closure $gateway) {
    Http::fake(['pulse-wpp.test/messages' => $gateway]);
    $conversation = Conversation::factory()->create();

    replyTo($conversation);

    expect($conversation->messages()->sole()->status)->toBe(MessageStatus::UNCONFIRMED);
})->with([
    'the gateway does not know' => [gatewayError('MESSAGE_SEND_UNCONFIRMED', 504)],
    'gateway internal error' => [gatewayError('INTERNAL_ERROR', 500)],
    'unrecognised error code' => [gatewayError('SOMETHING_NEW', 500)],
    '5xx without the envelope' => [fn () => Http::response('<h1>Bad Gateway</h1>', 502)],
    'timeout' => [connectionError('cURL error 28: Operation timed out after 30001 milliseconds')],
    'connect timeout' => [connectionError('cURL error 28: Connection timed out after 10001 milliseconds')],
    'dropped connection' => [connectionError('cURL error 52: Empty reply from server')],
    'a 2xx that is not the expected answer' => [fn () => Http::response('<h1>It works</h1>', 200)],
]);

test('a send that certainly did not happen is failed', function (Closure $gateway) {
    Http::fake(['pulse-wpp.test/messages' => $gateway]);
    $conversation = Conversation::factory()->create();

    replyTo($conversation);

    expect($conversation->messages()->sole()->status)->toBe(MessageStatus::FAILED);
})->with([
    'send failed' => [gatewayError('MESSAGE_SEND_FAILED', 502)],
    'not connected' => [gatewayError('WHATSAPP_NOT_CONNECTED', 503)],
    '4xx without the envelope' => [fn () => Http::response('nope', 404)],
    'connection refused' => [connectionError('cURL error 7: Failed to connect to localhost port 3000: Connection refused')],
    'DNS failure' => [connectionError('cURL error 6: Could not resolve host: pulse-wpp.test')],
]);

/**
 * The gateway's report of a message Pulse sent through it.
 */
function reportSent(Conversation $conversation, string $messageId, string $eventId = 'evt-report'): void
{
    $body = json_encode([
        'eventId' => $eventId,
        'messageId' => $messageId,
        'phone' => $conversation->phone,
        'direction' => 'outbound',
        'origin' => 'gatewayApi',
        'type' => 'text',
        'text' => 'Bom dia!',
        'timestamp' => now()->toIso8601String(),
    ]);

    test()->call('POST', route('webhooks.pulse-wpp'), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PULSE_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, 'secret'),
    ], content: $body)->assertSuccessful();
}

function fakeGatewayTimeout(): void
{
    Http::fake(['pulse-wpp.test/messages' => connectionError('cURL error 28: Operation timed out')]);
}

test('a report arriving after a timeout leaves a single message, sent', function () {
    fakeGatewayTimeout();
    $conversation = Conversation::factory()->create();
    replyTo($conversation);
    $messageId = Message::sole()->whatsapp_message_id;

    reportSent($conversation, $messageId);
    reportSent($conversation, $messageId);

    expect(Message::sole()->status)->toBe(MessageStatus::SENT);
});

test('a report arriving before the answer of the gateway is not overwritten by it', function (Closure $answer) {
    $conversation = Conversation::factory()->create();
    Http::fake(function (Request $request) use ($conversation, $answer) {
        reportSent($conversation, $request['messageId']);

        return $answer();
    });

    replyTo($conversation);

    expect(Message::sole()->status)->toBe(MessageStatus::SENT);
})->with([
    'an unknown outcome' => [gatewayError('MESSAGE_SEND_UNCONFIRMED', 504)],
    'a failure' => [gatewayError('MESSAGE_SEND_FAILED', 502)],
]);

test('an unconfirmed reply moves a new Lead to contacted and into the Cadence', function () {
    fakeGatewayTimeout();
    $lead = Lead::factory()->create(['status' => LeadStatus::NEW]);
    $conversation = Conversation::factory()->create(['lead_id' => $lead->id]);

    replyTo($conversation);

    expect($lead->fresh()->status)->toBe(LeadStatus::CONTACTED)
        ->and(LeadCadence::query()->where('lead_id', $lead->id)->value('first_contact_at'))->not->toBeNull();
});

test('a report confirming an unconfirmed reply does not apply it twice', function () {
    fakeGatewayTimeout();
    $lead = Lead::factory()->create(['status' => LeadStatus::NEW]);
    $conversation = Conversation::factory()->create(['lead_id' => $lead->id]);
    replyTo($conversation);

    reportSent($conversation, Message::sole()->whatsapp_message_id);

    expect($lead->statusChanges()->where('to_status', LeadStatus::CONTACTED)->count())->toBe(1)
        ->and(LeadCadence::query()->where('lead_id', $lead->id)->count())->toBe(1);
});

test('a report confirming a send that was interrupted applies what counting it as sent means', function () {
    $lead = Lead::factory()->create(['status' => LeadStatus::NEW]);
    $conversation = Conversation::factory()->create(['lead_id' => $lead->id]);
    Message::factory()->create([
        'conversation_id' => $conversation->id,
        'whatsapp_message_id' => '3EB0INTERRUPTED',
        'direction' => MessageDirection::OUTBOUND,
        'author' => MessageAuthor::USER,
        'lead_id' => $lead->id,
        'status' => MessageStatus::UNCONFIRMED,
    ]);

    reportSent($conversation, '3EB0INTERRUPTED');

    expect(Message::sole()->status)->toBe(MessageStatus::SENT)
        ->and($lead->fresh()->status)->toBe(LeadStatus::CONTACTED)
        ->and(LeadCadence::query()->where('lead_id', $lead->id)->exists())->toBeTrue();
});

test('an unconfirmed reply closes the Attention request', function () {
    fakeGatewayTimeout();
    $conversation = Conversation::factory()->create();
    $conversation->requestAttention('Pediu uma pessoa');

    replyTo($conversation);

    $this->get(route('conversations.show', $conversation))->assertInertia(fn (Assert $page) => $page
        ->where('conversation.attention_request', null));
});

test('an unconfirmed message counts as sent on the dashboard', function () {
    $lead = Lead::factory()->create(['status' => LeadStatus::CONVERSATION]);
    $conversation = Conversation::factory()->create(['lead_id' => $lead->id]);
    Message::factory()->create(['conversation_id' => $conversation->id, 'sent_at' => now()->subDays(10)]);
    fakeGatewayTimeout();

    replyTo($conversation);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('stalledConversations.data', 0)
        ->where('recentActivity', fn ($activity) => collect($activity)->contains('type', 'message_sent')));
});

/**
 * The request dies while the gateway is being called: nothing after the call
 * runs. The worker then gets to whatever was queued before it.
 */
function replyDyingMidSend(Closure $gateway): Lead
{
    config(['queue.default' => 'database']);
    Http::fake(['pulse-wpp.test/messages' => $gateway]);
    $lead = Lead::factory()->create(['status' => LeadStatus::NEW]);
    $conversation = Conversation::factory()->create(['lead_id' => $lead->id]);

    test()->post(route('conversations.messages.store', $conversation), ['content' => 'Bom dia!']);

    return $lead;
}

test('a reply whose request died while sending still counts as sent for the Lead', function () {
    $lead = replyDyingMidSend(fn () => throw new RuntimeException('killed'));

    $this->travel(10)->minutes();
    $this->artisan('queue:work', ['--stop-when-empty' => true, '--memory' => 1024])->assertSuccessful();
    $this->actingAs(User::query()->sole());

    expect($lead->fresh()->status)->toBe(LeadStatus::CONTACTED)
        ->and(LeadCadence::query()->where('lead_id', $lead->id)->value('first_contact_at'))->not->toBeNull();
});

test('nothing is applied to the Lead while the send may still be under way', function () {
    $lead = replyDyingMidSend(fn () => throw new RuntimeException('killed'));

    $this->artisan('queue:work', ['--stop-when-empty' => true, '--memory' => 1024])->assertSuccessful();
    $this->actingAs(User::query()->sole());

    expect($lead->fresh()->status)->toBe(LeadStatus::NEW);
});

test('a reply that certainly failed is never applied to the Lead', function () {
    $lead = replyDyingMidSend(gatewayError('MESSAGE_SEND_FAILED', 502));

    $this->travel(10)->minutes();
    $this->artisan('queue:work', ['--stop-when-empty' => true, '--memory' => 1024])->assertSuccessful();
    $this->actingAs(User::query()->sole());

    expect($lead->fresh()->status)->toBe(LeadStatus::NEW);
});
