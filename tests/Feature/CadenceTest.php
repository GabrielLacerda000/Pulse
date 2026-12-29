<?php

use App\Actions\RenderMessageTemplateAction;
use App\Enums\CadenceStatus;
use App\Enums\CampaignRecipientStatus;
use App\Enums\CampaignStatus;
use App\Enums\LeadStatus;
use App\Enums\MessageDirection;
use App\Jobs\SendCampaignRecipientJob;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\CampaignRecipient;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\LeadStatusChange;
use App\Models\Message;
use App\Models\User;
use App\Services\PulseWppClient;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

// 2026-12-07 is a Monday.
beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner);

    config()->set('services.pulse_wpp.webhook_secret', 'testing-webhook-secret');
    config()->set('services.pulse_wpp.owner_id', $this->owner->id);

    Http::fake(['pulse-wpp.test/messages' => fn () => Http::response(['success' => true, 'messageId' => '3EB0'.Str::random(16)])]);

    $this->travelTo('2026-12-07 15:00:00');
});

function cadenceLead(array $attributes = []): Lead
{
    return Lead::factory()->create(['phone' => '(82) 99999-8888', 'status' => LeadStatus::NEW, ...$attributes]);
}

function replyFromPulse(Lead $lead, string $content = 'Olá!'): void
{
    $conversation = Conversation::query()->firstOrCreate(['phone' => '5582999998888'], ['lead_id' => $lead->id]);

    test()->post(route('conversations.messages.store', $conversation), ['content' => $content])->assertRedirect();
}

function sendCampaignTo(Lead $lead): void
{
    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
    $recipient = CampaignRecipient::factory()->create([
        'campaign_id' => $campaign->id,
        'lead_id' => $lead->id,
        'phone' => '5582999998888',
    ]);

    (new SendCampaignRecipientJob($recipient))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));
}

/**
 * A message pulse-wpp reports from or to the Lead's number. The webhook has no
 * session, so the test's user is logged out for the request and back in after.
 */
function reportFromGateway(string $direction = 'inbound', string $origin = 'phone'): void
{
    $user = Auth::user();
    Auth::logout();

    $body = json_encode([
        'eventId' => (string) Str::uuid(),
        'messageId' => '3EB0'.Str::random(16),
        'phone' => '5582999998888',
        'direction' => $direction,
        'origin' => $origin,
        'type' => 'text',
        'text' => 'Oi',
        'timestamp' => now()->toIso8601ZuluString(),
    ], JSON_THROW_ON_ERROR);

    test()->call('POST', '/webhooks/pulse-wpp', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PULSE_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, 'testing-webhook-secret'),
    ], content: $body)->assertSuccessful();

    test()->actingAs($user);
}

/**
 * The Cadence as the Lead's page shows it.
 *
 * @return array<string, mixed>
 */
function shownCadence(Lead $lead): array
{
    $cadence = [];

    test()->get(route('leads.show', $lead))->assertInertia(function (Assert $page) use (&$cadence): void {
        $cadence = $page->toArray()['props']['cadence'];
    });

    return $cadence;
}

describe('entry', function () {
    test('the first message sent from Pulse puts the Lead in the Cadence', function () {
        $lead = cadenceLead();

        replyFromPulse($lead);

        expect(shownCadence($lead))->toMatchArray([
            'status' => CadenceStatus::ACTIVE->value,
            'first_contact_at' => '2026-12-07T15:00:00.000000Z',
            'last_contact_at' => '2026-12-07T15:00:00.000000Z',
            'next_follow_up_on' => '2026-12-09',
            'current_step' => 1,
            'total_steps' => 4,
        ]);
    });

    test('a Campaign send puts the Lead in the Cadence', function () {
        $lead = cadenceLead();

        sendCampaignTo($lead);

        expect(shownCadence($lead))->toMatchArray([
            'status' => CadenceStatus::ACTIVE->value,
            'next_follow_up_on' => '2026-12-09',
        ]);
    });

    test('a new Campaign does not restart a Lead already in the Cadence', function () {
        $lead = cadenceLead();
        sendCampaignTo($lead);

        $this->travelTo('2026-12-08 15:00:00');
        sendCampaignTo($lead);

        expect(shownCadence($lead))->toMatchArray([
            'first_contact_at' => '2026-12-07T15:00:00.000000Z',
            'last_contact_at' => '2026-12-08T15:00:00.000000Z',
            'next_follow_up_on' => '2026-12-09',
        ]);
    });

    test('a Lead messaged by a Campaign before the Cadence existed does not enter by itself', function () {
        $lead = cadenceLead(['status' => LeadStatus::CONTACTED]);
        CampaignRecipient::factory()->create([
            'lead_id' => $lead->id,
            'status' => CampaignRecipientStatus::SENT,
            'updated_at' => '2026-11-02 12:00:00',
        ]);

        sendCampaignTo($lead);

        expect(shownCadence($lead))->toMatchArray([
            'status' => null,
            'first_contact_at' => '2026-11-02T12:00:00.000000Z',
            'last_contact_at' => '2026-12-07T15:00:00.000000Z',
            'next_follow_up_on' => null,
        ]);
    });

    test('a rejected send does not put the Lead in the Cadence', function () {
        Http::swap(new Factory);
        Http::fake(['pulse-wpp.test/messages' => Http::response([
            'success' => false,
            'error' => ['code' => 'MESSAGE_SEND_FAILED', 'message' => 'no'],
        ], 502)]);
        $lead = cadenceLead();

        replyFromPulse($lead);

        expect(shownCadence($lead)['status'])->toBeNull();
    });

    test('a Lead further along the pipeline does not enter by itself', function (LeadStatus $status) {
        $lead = cadenceLead(['status' => $status]);

        replyFromPulse($lead);

        expect(shownCadence($lead)['status'])->toBeNull();
    })->with([LeadStatus::CONVERSATION, LeadStatus::MEETING, LeadStatus::WON, LeadStatus::LOST]);

    test('answering a Lead that wrote first does not start chasing it', function () {
        $lead = cadenceLead();
        $conversation = Conversation::factory()->create(['phone' => '5582999998888', 'lead_id' => $lead->id]);
        Message::factory()->create(['conversation_id' => $conversation->id, 'direction' => MessageDirection::INBOUND]);

        replyFromPulse($lead);

        expect(shownCadence($lead))->toMatchArray([
            'status' => CadenceStatus::REPLIED->value,
            'next_follow_up_on' => null,
        ]);
    });
});

test('entering and leaving the Cadence are logged', function () {
    $channel = Mockery::spy();
    Log::shouldReceive('channel')->with('events')->andReturn($channel);
    $lead = cadenceLead();

    replyFromPulse($lead);
    reportFromGateway();

    $context = ['user_id' => $this->owner->id, 'lead_id' => $lead->id];
    $channel->shouldHaveReceived('info')->with('cadence.lead.entered', [...$context, 'status' => 'active'])->once();
    $channel->shouldHaveReceived('info')->with('cadence.lead.ended', [...$context, 'status' => 'replied'])->once();
});

describe('dates', function () {
    test('a Follow-up falling on a weekend moves to the next business day', function (string $sentAt, string $dueOn) {
        $this->travelTo($sentAt);
        $lead = cadenceLead();

        replyFromPulse($lead);

        expect(shownCadence($lead)['next_follow_up_on'])->toBe($dueOn);
    })->with([
        'Saturday' => ['2026-12-10 15:00:00', '2026-12-14'],
        'Sunday' => ['2026-12-11 15:00:00', '2026-12-14'],
        'late Monday in Brasília, already Tuesday in UTC' => ['2026-12-08 01:00:00', '2026-12-09'],
        'late Friday in Brasília, already Saturday in UTC' => ['2026-12-12 02:00:00', '2026-12-14'],
    ]);
});

describe('reply', function () {
    test('a reply ends the Cadence and moves the Lead to conversation', function () {
        $lead = cadenceLead();
        replyFromPulse($lead);

        reportFromGateway();

        expect($lead->fresh()->status)->toBe(LeadStatus::CONVERSATION)
            ->and(shownCadence($lead))->toMatchArray([
                'status' => CadenceStatus::REPLIED->value,
                'next_follow_up_on' => null,
                'current_step' => null,
            ]);
    });

    test('a reply never moves the Lead backwards', function (LeadStatus $status) {
        $lead = cadenceLead(['status' => $status]);

        reportFromGateway();

        expect($lead->fresh()->status)->toBe($status);
    })->with([LeadStatus::MEETING, LeadStatus::PROPOSAL, LeadStatus::WON, LeadStatus::LOST]);

    test('a Lead that replied is not put back by a later message', function () {
        $lead = cadenceLead();
        replyFromPulse($lead);
        reportFromGateway();

        sendCampaignTo($lead);

        expect(shownCadence($lead)['status'])->toBe(CadenceStatus::REPLIED->value);
    });

    test('a reply ends the Cadence of every Lead messaged on that number', function () {
        $first = cadenceLead();
        $second = cadenceLead();
        sendCampaignTo($first);
        $this->travelTo('2026-12-07 16:00:00');
        sendCampaignTo($second);

        reportFromGateway();

        expect(shownCadence($first)['status'])->toBe(CadenceStatus::REPLIED->value)
            ->and(shownCadence($second)['status'])->toBe(CadenceStatus::REPLIED->value);
    });

    test('a message from the user to a Lead that has not replied keeps its Cadence', function (Closure $send) {
        $lead = cadenceLead();
        replyFromPulse($lead);

        $this->travelTo('2026-12-08 15:00:00');
        $send($lead);

        expect(shownCadence($lead))->toMatchArray([
            'status' => CadenceStatus::ACTIVE->value,
            'last_contact_at' => '2026-12-08T15:00:00.000000Z',
            'next_follow_up_on' => '2026-12-09',
        ]);
    })->with([
        'from Pulse' => [fn (Lead $lead) => replyFromPulse($lead, 'Conseguiu ver?')],
        'from the phone' => [fn () => reportFromGateway('outbound')],
    ]);
});

describe('pipeline', function () {
    test('a Lead marked won or lost leaves the Cadence', function (LeadStatus $status) {
        $lead = cadenceLead();
        replyFromPulse($lead);

        $this->patch(route('leads.status.update', $lead), ['status' => $status->value])->assertRedirect();

        expect(shownCadence($lead))->toMatchArray([
            'status' => CadenceStatus::CLOSED->value,
            'next_follow_up_on' => null,
            'can_add' => false,
        ]);
        expect($lead->statusChanges()->where('to_status', $status)->where('from_status', LeadStatus::CONTACTED)->count())->toBe(1);
    })->with([LeadStatus::WON, LeadStatus::LOST]);

    test('other pipeline moves keep the Cadence', function () {
        $lead = cadenceLead();
        replyFromPulse($lead);

        $this->patch(route('leads.status.update', $lead), ['status' => LeadStatus::MEETING->value]);

        expect(shownCadence($lead)['status'])->toBe(CadenceStatus::ACTIVE->value);
    });

    test('a move whose history cannot be written is not saved', function () {
        $lead = cadenceLead(['status' => LeadStatus::MEETING]);
        LeadStatusChange::creating(fn () => throw new RuntimeException('history unavailable'));

        $this->patch(route('leads.status.update', $lead), ['status' => LeadStatus::PROPOSAL->value])
            ->assertServerError();

        expect($lead->fresh()->status)->toBe(LeadStatus::MEETING);
    });

    test('a move that cannot end the Cadence is not saved', function () {
        $lead = cadenceLead();
        replyFromPulse($lead);
        $history = $lead->statusChanges()->get()->toArray();
        $status = $lead->fresh()->status;
        LeadCadence::updating(fn () => throw new RuntimeException('cadence unavailable'));

        $this->patch(route('leads.status.update', $lead), ['status' => LeadStatus::WON->value])
            ->assertServerError();

        expect($lead->fresh()->status)->toBe($status)
            ->and($lead->statusChanges()->get()->toArray())->toBe($history)
            ->and(shownCadence($lead)['status'])->toBe(CadenceStatus::ACTIVE->value);
    });
});

describe('by hand', function () {
    test('a Lead contacted before the Cadence existed can be added', function () {
        $lead = cadenceLead(['status' => LeadStatus::CONTACTED]);
        CampaignRecipient::factory()->create([
            'lead_id' => $lead->id,
            'status' => CampaignRecipientStatus::SENT,
            'updated_at' => '2026-11-02 12:00:00',
        ]);

        $this->post(route('leads.cadence.store', $lead))->assertRedirect();

        expect(shownCadence($lead))->toMatchArray([
            'status' => CadenceStatus::ACTIVE->value,
            'first_contact_at' => '2026-11-02T12:00:00.000000Z',
            'last_contact_at' => '2026-11-02T12:00:00.000000Z',
            'next_follow_up_on' => '2026-12-07',
            'current_step' => 1,
        ]);
    });

    test('a Lead never messaged counts its days from the first message that follows', function () {
        $lead = cadenceLead();
        $this->post(route('leads.cadence.store', $lead));

        expect(shownCadence($lead))->toMatchArray(['first_contact_at' => null, 'next_follow_up_on' => '2026-12-09']);

        $this->travelTo('2026-12-08 15:00:00');
        replyFromPulse($lead);

        expect(shownCadence($lead))->toMatchArray([
            'first_contact_at' => '2026-12-08T15:00:00.000000Z',
            'next_follow_up_on' => '2026-12-10',
        ]);
    });

    test('a Lead can be removed and is not put back by a later message', function () {
        $lead = cadenceLead();
        replyFromPulse($lead);

        $this->delete(route('leads.cadence.destroy', $lead))->assertRedirect();
        sendCampaignTo($lead);

        expect(shownCadence($lead))->toMatchArray([
            'status' => CadenceStatus::REMOVED->value,
            'next_follow_up_on' => null,
            'can_add' => true,
        ]);
    });

    test('a Lead that replied can be put back', function () {
        $lead = cadenceLead();
        replyFromPulse($lead);
        reportFromGateway();

        $this->post(route('leads.cadence.store', $lead));

        expect(shownCadence($lead))->toMatchArray([
            'status' => CadenceStatus::ACTIVE->value,
            'next_follow_up_on' => '2026-12-09',
        ]);
    });

    test('a Lead that cannot be followed up is not added', function (array $attributes) {
        $lead = cadenceLead($attributes);

        $this->post(route('leads.cadence.store', $lead))->assertRedirect();

        expect(shownCadence($lead))->toMatchArray(['status' => null, 'can_add' => false]);
    })->with([
        'won' => [['status' => LeadStatus::WON]],
        'lost' => [['status' => LeadStatus::LOST]],
        'no WhatsApp number' => [['phone' => null]],
    ]);

    test('another user\'s Lead cannot be added or removed', function () {
        $lead = Lead::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->post(route('leads.cadence.store', $lead))->assertNotFound();
        $this->delete(route('leads.cadence.destroy', $lead))->assertNotFound();
    });
});
