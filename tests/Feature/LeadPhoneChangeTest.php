<?php

use App\Enums\CadenceStatus;
use App\Enums\CampaignRecipientStatus;
use App\Enums\LeadStatus;
use App\Enums\LostReason;
use App\Enums\MessageStatus;
use App\Enums\ResponseMode;
use App\Models\CampaignRecipient;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\OptOut;
use App\Models\Suggestion;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

const OLD_PHONE = '5582999998888';

const NEW_PHONE = '5582977776666';

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner);

    config()->set('services.pulse_wpp.webhook_secret', 'testing-webhook-secret');
    config()->set('services.pulse_wpp.owner_id', $this->owner->id);

    Http::fake(['pulse-wpp.test/messages' => fn () => Http::response(['success' => true, 'messageId' => '3EB0'.Str::random(16)])]);

    // A Monday.
    $this->travelTo('2026-12-07 15:00:00');
});

function leadAtOldNumber(array $attributes = []): Lead
{
    return Lead::factory()->create(['phone' => '(82) 99999-8888', 'status' => LeadStatus::NEW, ...$attributes]);
}

function messageFromPulse(Lead $lead, string $phone = OLD_PHONE): Conversation
{
    $conversation = Conversation::query()->firstOrCreate(['phone' => $phone], ['lead_id' => $lead->id]);

    test()->post(route('conversations.messages.store', $conversation), ['content' => 'Olá!'])->assertRedirect();

    return $conversation;
}

/**
 * The webhook has no session, so the test's user is logged out for it.
 */
function inboundFrom(string $phone): void
{
    deliverWebhook(['phone' => $phone, 'direction' => 'inbound', 'origin' => 'phone']);
}

/**
 * @param  array<string, string>  $payload
 */
function deliverWebhook(array $payload): void
{
    $user = Auth::user();
    Auth::logout();

    $body = json_encode([
        'eventId' => (string) Str::uuid(),
        'messageId' => '3EB0'.Str::random(16),
        'type' => 'text',
        'text' => 'Quem é?',
        'timestamp' => now()->toIso8601String(),
        ...$payload,
    ], JSON_THROW_ON_ERROR);

    test()->call('POST', route('webhooks.pulse-wpp'), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PULSE_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, 'testing-webhook-secret'),
    ], content: $body)->assertSuccessful();

    test()->actingAs($user);
}

function changePhone(Lead $lead, array $fields = []): void
{
    test()->put(route('leads.update', $lead), [
        'company_name' => $lead->company_name,
        'phone' => '(82) 97777-6666',
        'phone_correction' => '1',
        ...$fields,
    ])->assertSessionHasNoErrors()->assertRedirect(route('leads.show', $lead));
}

test('a correction unlinks the old Conversation and discards its pending draft', function (array $fields) {
    $lead = leadAtOldNumber();
    $conversation = messageFromPulse($lead);
    Suggestion::factory()->create(['conversation_id' => $conversation->id]);

    changePhone($lead, $fields);

    expect($conversation->fresh()->lead_id)->toBeNull()
        ->and(Suggestion::query()->count())->toBe(0);
})->with([
    'said to be a correction' => [['phone_correction' => '1']],
    'nothing said' => [[]],
]);

test('after a correction, the old number neither ends the Cadence nor changes the status', function () {
    $lead = leadAtOldNumber();
    messageFromPulse($lead);
    changePhone($lead);
    messageFromPulse($lead, NEW_PHONE);

    inboundFrom(OLD_PHONE);

    expect($lead->fresh()->status)->toBe(LeadStatus::CONTACTED)
        ->and(LeadCadence::query()->sole()->status)->toBe(CadenceStatus::ACTIVE);
});

test('after a correction, an unconfirmed send to the old number no longer counts, even once reported', function () {
    $lead = leadAtOldNumber();
    $message = messageFromPulse($lead)->messages()->sole();
    $message->update(['status' => MessageStatus::UNCONFIRMED]);

    changePhone($lead);

    expect($message->fresh()->lead_id)->toBeNull();

    deliverWebhook(['messageId' => $message->whatsapp_message_id, 'phone' => OLD_PHONE, 'direction' => 'outbound', 'origin' => 'gatewayApi']);

    expect($message->fresh()->status)->toBe(MessageStatus::SENT)
        ->and($message->fresh()->lead_id)->toBeNull()
        ->and($lead->fresh()->status)->toBe(LeadStatus::NEW)
        ->and(LeadCadence::query()->count())->toBe(0);
});

test('after a correction, the next send to the new number starts the Cadence at day 1', function () {
    $lead = leadAtOldNumber();
    messageFromPulse($lead);

    // The old number was also in a Campaign, which counts as having messaged the Lead.
    CampaignRecipient::factory()->create([
        'lead_id' => $lead->id,
        'phone' => OLD_PHONE,
        'status' => CampaignRecipientStatus::SENT,
    ]);

    $this->travelTo('2026-12-14 15:00:00');
    changePhone($lead);

    expect(LeadCadence::query()->count())->toBe(0);

    messageFromPulse($lead, NEW_PHONE);

    $cadence = LeadCadence::query()->sole();

    expect($cadence->status)->toBe(CadenceStatus::ACTIVE)
        ->and($cadence->steps_sent)->toBe(0)
        ->and($cadence->step_anchor_on->toDateString())->toBe('2026-12-14')
        ->and($cadence->first_contact_at->toIso8601ZuluString())->toBe('2026-12-14T15:00:00Z');
});

test('a correction resets only the status the old number gave the Lead', function (LeadStatus $status, ?LostReason $reason, LeadStatus $expected) {
    $lead = leadAtOldNumber(['status' => $status, 'lost_reason' => $reason]);

    if ($reason === LostReason::OPT_OUT) {
        OptOut::factory()->create(['phone' => OLD_PHONE]);
    }

    changePhone($lead);

    expect($lead->fresh()->status)->toBe($expected)
        ->and($lead->fresh()->lost_reason)->toBe($expected === LeadStatus::LOST ? $reason : null);
})->with([
    'new' => [LeadStatus::NEW, null, LeadStatus::NEW],
    'contacted' => [LeadStatus::CONTACTED, null, LeadStatus::NEW],
    'conversation' => [LeadStatus::CONVERSATION, null, LeadStatus::NEW],
    'meeting' => [LeadStatus::MEETING, null, LeadStatus::MEETING],
    'proposal' => [LeadStatus::PROPOSAL, null, LeadStatus::PROPOSAL],
    'won' => [LeadStatus::WON, null, LeadStatus::WON],
    'lost for no reply' => [LeadStatus::LOST, LostReason::NO_REPLY, LeadStatus::NEW],
    'lost for an Opt-out of the old number' => [LeadStatus::LOST, LostReason::OPT_OUT, LeadStatus::NEW],
    'lost by the User' => [LeadStatus::LOST, null, LeadStatus::LOST],
]);

test('a Lead lost for an Opt-out of another number stays lost', function () {
    $lead = leadAtOldNumber(['status' => LeadStatus::LOST, 'lost_reason' => LostReason::OPT_OUT]);

    changePhone($lead);

    expect($lead->fresh()->status)->toBe(LeadStatus::LOST);
});

test('after a correction, a Conversation on a shared number goes to the Lead still on it', function () {
    $other = leadAtOldNumber();
    $lead = leadAtOldNumber();
    $conversation = messageFromPulse($lead);

    changePhone($lead);

    expect($conversation->fresh()->lead_id)->toBe($other->id);
});

test('after a number change, the history and Cadence stay and the old Conversation is manual', function () {
    $lead = leadAtOldNumber();
    $conversation = messageFromPulse($lead);
    Suggestion::factory()->create(['conversation_id' => $conversation->id]);
    $new = Conversation::factory()->create(['phone' => NEW_PHONE]);

    changePhone($lead, ['phone_correction' => '0']);

    expect($conversation->fresh()->lead_id)->toBe($lead->id)
        ->and($conversation->fresh()->response_mode)->toBe(ResponseMode::MANUAL)
        ->and($conversation->messages()->sole()->lead_id)->toBe($lead->id)
        ->and(Suggestion::query()->count())->toBe(0)
        ->and(LeadCadence::query()->sole()->status)->toBe(CadenceStatus::ACTIVE)
        ->and($lead->fresh()->status)->toBe(LeadStatus::CONTACTED)
        ->and($new->fresh()->lead_id)->toBe($lead->id);
});

test('saving a Lead with the same phone changes no Conversation', function (string $phone) {
    $lead = leadAtOldNumber();
    $conversation = messageFromPulse($lead);
    $conversation->update(['response_mode' => ResponseMode::AUTOMATIC]);
    $conversation->forceFill(['handed_back_message_id' => $conversation->messages()->max('id')])->save();
    Suggestion::factory()->create(['conversation_id' => $conversation->id]);

    changePhone($lead, ['phone' => $phone]);

    expect($conversation->fresh()->lead_id)->toBe($lead->id)
        ->and($conversation->fresh()->response_mode)->toBe(ResponseMode::AUTOMATIC)
        ->and(Suggestion::query()->count())->toBe(1)
        ->and(LeadCadence::query()->count())->toBe(1);
})->with([
    'untouched' => ['(82) 99999-8888'],
    'written another way' => ['+55 82 99999-8888'],
    'without the ninth digit' => ['(82) 9999-8888'],
]);
