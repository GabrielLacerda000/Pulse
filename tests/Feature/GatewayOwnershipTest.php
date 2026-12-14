<?php

use App\Ai\Agents\ConversationAgent;
use App\Enums\CampaignStatus;
use App\Enums\PulseWppErrorCode;
use App\Exceptions\PulseWppException;
use App\Jobs\ReplyAsAgentJob;
use App\Jobs\SendCampaignRecipientJob;
use App\Jobs\SendFollowUpJob;
use App\Models\AgentSetting;
use App\Models\CadenceStep;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\CampaignRecipient;
use App\Models\Conversation;
use App\Models\FollowUpBatch;
use App\Models\FollowUpSetting;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\Message;
use App\Models\Suggestion;
use App\Models\User;
use App\Services\PulseWppClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

const NOT_OWNER = 'A conexão do WhatsApp pertence a outro usuário. Só ele pode enviar mensagens.';

// 2026-12-07 is a Monday.
beforeEach(function () {
    $this->travelTo('2026-12-07 15:00:00');
    Queue::fake();
    Http::preventStrayRequests();
    Http::fake([
        'pulse-wpp.test/whatsapp/status' => Http::response(['status' => 'connected']),
        'pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => '3EB0OWNER']),
    ]);

    config()->set('services.pulse_wpp.owner_id', User::factory()->create()->id);

    $this->intruder = User::factory()->create();
    $this->actingAs($this->intruder);

    $this->lead = Lead::factory()->create(['phone' => '5582999998888']);
    $this->conversation = Conversation::factory()->create(['lead_id' => $this->lead->id, 'phone' => '5582999998888']);
});

function dueFollowUpFor(Lead $lead): void
{
    CadenceStep::factory()->create(['user_id' => $lead->user_id, 'day' => 3]);
    LeadCadence::factory()->create(['lead_id' => $lead->id, 'step_anchor_on' => '2026-12-05', 'next_follow_up_on' => '2026-12-07']);
}

describe('a User who does not own the gateway connection', function () {
    test('cannot reply from a Conversation, which is left as it was', function () {
        $this->post(route('conversations.messages.store', $this->conversation), ['content' => 'Oi'])
            ->assertSessionHasErrors(['content' => NOT_OWNER]);

        expect(Message::query()->count())->toBe(0)
            ->and($this->conversation->refresh()->response_mode)->toBeNull();
        Http::assertNothingSent();
    });

    test('cannot approve a draft, which is kept', function () {
        $suggestion = Suggestion::factory()->create(['conversation_id' => $this->conversation->id]);

        $this->post(route('suggestions.approval.store', $suggestion), ['content' => 'Oi'])
            ->assertSessionHasErrors(['content' => NOT_OWNER]);

        expect(Suggestion::query()->count())->toBe(1);
        Http::assertNothingSent();
    });

    test('cannot start a Campaign', function () {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::DRAFT]);
        CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

        $this->get(route('campaigns.index'))->assertInertia(fn (Assert $page) => $page->where('startBlockedReason', NOT_OWNER));
        $this->post(route('campaigns.start', $campaign))->assertInertiaFlash('toast.message', NOT_OWNER);

        expect($campaign->refresh()->status)->toBe(CampaignStatus::DRAFT);
        Queue::assertNotPushed(SendCampaignRecipientJob::class);
    });

    test('cannot send Follow-ups, by hand or automatically', function () {
        dueFollowUpFor($this->lead);
        FollowUpSetting::factory()->create(['user_id' => $this->intruder->id, 'automatic_for_all' => true]);

        $this->get(route('follow-ups.index'))->assertInertia(fn (Assert $page) => $page->where('blockedReason', NOT_OWNER));
        $this->post(route('follow-ups.batches.store'), [
            'lead_ids' => [$this->lead->id],
            'delay_min_seconds' => 30,
            'delay_max_seconds' => 60,
        ])->assertInertiaFlash('toast.message', NOT_OWNER);

        auth()->logout();
        $this->artisan('follow-ups:run')->assertSuccessful();

        expect(FollowUpBatch::withoutGlobalScopes()->count())->toBe(0);
        Queue::assertNotPushed(SendFollowUpJob::class);
    });

    test('has no Agent answering for them', function () {
        AgentSetting::factory()->create(['user_id' => $this->intruder->id]);
        ConversationAgent::fake([['outcome' => 'reply', 'reply' => 'Olá!', 'reason' => '']]);
        $message = Message::factory()->create(['conversation_id' => $this->conversation->id, 'direction' => 'inbound', 'content' => 'Oi']);

        app()->call([new ReplyAsAgentJob($this->conversation->id, $message->id), 'handle']);

        Http::assertNothingSent();
        expect(Suggestion::query()->count())->toBe(0);
    });

    test('cannot see the connection page, so never gets the QR code', function () {
        $this->get(route('whatsapp.show'))->assertForbidden();

        Http::assertNothingSent();
    });

    test('cannot connect or disconnect the gateway', function (string $route) {
        $this->post(route($route))->assertForbidden();

        Http::assertNothingSent();
    })->with(['whatsapp.connect', 'whatsapp.disconnect']);

    test('is not shown the connection status or number', function () {
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('ownsWhatsAppConnection', false)
            ->loadDeferredProps(fn (Assert $reload) => $reload->where('whatsapp', null)));

        Http::assertNothingSent();
    });

    test('is refused by the gateway client whatever the path', function () {
        expect(fn () => app(PulseWppClient::class)->sendMessage('5582999998888', 'Oi'))
            ->toThrow(fn (PulseWppException $exception) => expect($exception->errorCode)->toBe(PulseWppErrorCode::NOT_GATEWAY_OWNER));

        Http::assertNothingSent();
    });
});

test('with no owner configured any User sends, as before', function () {
    config()->set('services.pulse_wpp.owner_id', null);

    $this->post(route('conversations.messages.store', $this->conversation), ['content' => 'Oi'])
        ->assertSessionHasNoErrors();

    Http::assertSentCount(1);
});

test('the owner reaches the connection screen and sees its status', function () {
    $this->actingAs(User::query()->findOrFail(config('services.pulse_wpp.owner_id')));

    $this->get(route('whatsapp.show'))->assertSuccessful();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('ownsWhatsAppConnection', true)
        ->loadDeferredProps(fn (Assert $reload) => $reload->where('whatsapp.status', 'connected')));
});

test('with no owner configured on a server nobody reaches the gateway', function () {
    config()->set('services.pulse_wpp.owner_id', null);
    $this->app['env'] = 'production';

    $this->get(route('whatsapp.show'))->assertForbidden();
    expect(fn () => app(PulseWppClient::class)->sendMessage('5582999998888', 'Oi'))
        ->toThrow(PulseWppException::class);

    Http::assertNothingSent();
});
