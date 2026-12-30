<?php

use App\Enums\LeadStatus;
use App\Enums\MessageAuthor;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\PulseWppErrorCode;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

function fakeGatewaySend(): void
{
    Http::fake(['pulse-wpp.test/messages' => fn (Request $request) => Http::response(['success' => true, 'messageId' => $request['messageId'] ?? '3EB0REPLY'])]);
}

test('a reply is sent through the gateway and appears in the history', function () {
    fakeGatewaySend();
    $conversation = Conversation::factory()->create(['phone' => '5582999998888', 'last_message_at' => now()->subDay()]);

    $this->from(route('conversations.show', $conversation))
        ->post(route('conversations.messages.store', $conversation), ['content' => 'Bom dia!'])
        ->assertRedirect(route('conversations.show', $conversation));

    Http::assertSent(fn (Request $request) => $request['phone'] === '5582999998888' && $request['message'] === 'Bom dia!');

    $this->get(route('conversations.show', $conversation))->assertInertia(fn (Assert $page) => $page
        ->has('messages.data', 1)
        ->where('messages.data.0.content', 'Bom dia!')
        ->where('messages.data.0.direction', MessageDirection::OUTBOUND->value)
        ->where('messages.data.0.author', MessageAuthor::USER->value)
        ->where('messages.data.0.status', MessageStatus::SENT->value));

    expect($conversation->fresh()->last_message_at->isToday())->toBeTrue();
});

test('a send failure is visible on the message', function () {
    Http::fake(['pulse-wpp.test/messages' => Http::response([
        'success' => false,
        'error' => ['code' => 'MESSAGE_SEND_FAILED', 'message' => 'nope'],
    ], 502)]);
    $lead = Lead::factory()->create(['status' => LeadStatus::NEW]);
    $conversation = Conversation::factory()->create(['lead_id' => $lead->id]);

    $this->post(route('conversations.messages.store', $conversation), ['content' => 'Bom dia!'])->assertRedirect();

    $this->get(route('conversations.show', $conversation))->assertInertia(fn (Assert $page) => $page
        ->where('messages.data.0.content', 'Bom dia!')
        ->where('messages.data.0.status', MessageStatus::FAILED->value)
        ->where('messages.data.0.error_code', PulseWppErrorCode::MESSAGE_SEND_FAILED->value));

    expect($lead->fresh()->status)->toBe(LeadStatus::NEW);
});

test('each attempt while the gateway refuses connections is kept as a failed message', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect: Connection refused'));
    $conversation = Conversation::factory()->create();

    $this->post(route('conversations.messages.store', $conversation), ['content' => 'um'])->assertRedirect();
    $this->post(route('conversations.messages.store', $conversation), ['content' => 'dois'])->assertRedirect();

    expect($conversation->messages()->pluck('status')->all())->toBe([MessageStatus::FAILED, MessageStatus::FAILED])
        ->and($conversation->messages()->first()->error_code)->toBe(PulseWppErrorCode::PROVIDER_UNREACHABLE);
});

test('the first reply to a new Lead marks it as contacted', function () {
    fakeGatewaySend();
    $lead = Lead::factory()->create(['status' => LeadStatus::NEW]);
    $conversation = Conversation::factory()->create(['lead_id' => $lead->id]);

    $this->post(route('conversations.messages.store', $conversation), ['content' => 'Oi']);

    expect($lead->fresh()->status)->toBe(LeadStatus::CONTACTED)
        ->and(Message::sole()->lead_id)->toBe($lead->id);
});

test('a Lead is still marked as contacted when the database is locked once', function () {
    fakeGatewaySend();
    $lead = Lead::factory()->create(['status' => LeadStatus::NEW]);
    $conversation = Conversation::factory()->create(['lead_id' => $lead->id]);
    lockNextStatusHistoryWrite();

    $this->post(route('conversations.messages.store', $conversation), ['content' => 'Oi']);

    expect($lead->fresh()->status)->toBe(LeadStatus::CONTACTED)
        ->and($lead->statusChanges()->where('to_status', LeadStatus::CONTACTED)->count())->toBe(1);
});

test('a reply does not move back a Lead further in the pipeline', function () {
    fakeGatewaySend();
    $lead = Lead::factory()->create(['status' => LeadStatus::MEETING]);
    $conversation = Conversation::factory()->create(['lead_id' => $lead->id]);

    $this->post(route('conversations.messages.store', $conversation), ['content' => 'Oi']);

    expect($lead->fresh()->status)->toBe(LeadStatus::MEETING);
});

test('a reply links the Conversation to a Lead registered after it was opened', function () {
    fakeGatewaySend();
    $conversation = Conversation::factory()->create(['phone' => '5582999998888']);
    $lead = Lead::factory()->create(['phone' => '(82) 99999-8888', 'status' => LeadStatus::NEW]);

    $this->post(route('conversations.messages.store', $conversation), ['content' => 'Oi']);

    expect($conversation->fresh()->lead_id)->toBe($lead->id)
        ->and($lead->fresh()->status)->toBe(LeadStatus::CONTACTED);
});

test('an empty or oversized reply is not sent', function (string $content) {
    Http::fake();
    $conversation = Conversation::factory()->create();

    $this->post(route('conversations.messages.store', $conversation), ['content' => $content])
        ->assertSessionHasErrors('content');

    Http::assertNothingSent();
    expect(Message::count())->toBe(0);
})->with(['empty' => '', 'blank' => '   ', 'too long' => str_repeat('a', 4097)]);

test('nothing is sent to another user\'s Conversation', function () {
    Http::fake();
    $conversation = Conversation::factory()->create(['user_id' => User::factory()->create()->id]);

    $this->post(route('conversations.messages.store', $conversation), ['content' => 'Oi'])->assertNotFound();

    Http::assertNothingSent();
});

/**
 * @return array{content: string, submission_id: string}
 */
function typedMessage(string $submissionId, string $content = 'Bom dia!'): array
{
    return ['content' => $content, 'submission_id' => $submissionId];
}

test('a repeated request for the same typed message sends it once and shows no error', function () {
    fakeGatewaySend();
    $conversation = Conversation::factory()->create();
    $url = route('conversations.messages.store', $conversation);

    $this->post($url, typedMessage('first'))->assertRedirect();
    $this->post($url, typedMessage('first'))
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertInertiaFlashMissing('toast');

    Http::assertSentCount(1);
    expect(Message::count())->toBe(1);
});

test('a request repeated while the gateway has not answered sends it once', function () {
    $conversation = Conversation::factory()->create();
    $url = route('conversations.messages.store', $conversation);
    $calls = 0;
    Http::fake(['pulse-wpp.test/messages' => function () use ($url, &$calls) {
        if (++$calls === 1) {
            $this->post($url, typedMessage('first'))->assertRedirect()->assertSessionHasNoErrors();
        }

        return Http::response(['success' => true, 'messageId' => '3EB0REPLY'.$calls]);
    }]);

    $this->post($url, typedMessage('first'))->assertRedirect();

    expect($calls)->toBe(1)->and(Message::count())->toBe(1);
});

test('the same text typed again as a new message is sent again', function () {
    Http::fake(['pulse-wpp.test/messages' => Http::sequence()
        ->push(['success' => true, 'messageId' => '3EB0ONE'])
        ->push(['success' => true, 'messageId' => '3EB0TWO'])]);
    $conversation = Conversation::factory()->create();
    $url = route('conversations.messages.store', $conversation);

    $this->post($url, typedMessage('first'));
    $this->post($url, typedMessage('second'));

    Http::assertSentCount(2);
    expect(Message::count())->toBe(2);
});

test('a request that broke after reaching the gateway is not sent again when repeated', function () {
    $conversation = Conversation::factory()->create();
    $url = route('conversations.messages.store', $conversation);
    $calls = 0;
    Http::fake(['pulse-wpp.test/messages' => function () use (&$calls) {
        $calls++;

        throw new RuntimeException('broke mid-send');
    }]);

    $this->post($url, typedMessage('first'))->assertServerError();
    $this->post($url, typedMessage('first'))->assertRedirect();

    expect($calls)->toBe(1)->and(Message::count())->toBe(1);
});

test('a request that failed before reaching the gateway can be repeated', function () {
    fakeGatewaySend();
    $conversation = Conversation::factory()->create();
    $url = route('conversations.messages.store', $conversation);
    $failures = 1;
    Conversation::updating(function () use (&$failures): void {
        throw_if($failures-- > 0, RuntimeException::class, 'database is down');
    });

    $this->post($url, typedMessage('first'))->assertServerError();
    $this->post($url, typedMessage('first'))->assertRedirect();

    Http::assertSentCount(1);
    expect(Message::count())->toBe(1);
});
