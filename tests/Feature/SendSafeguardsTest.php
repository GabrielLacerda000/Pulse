<?php

use App\Actions\ConfirmSentMessageAction;
use App\Actions\HandleAgentOutcomeAction;
use App\Actions\RenderMessageTemplateAction;
use App\Actions\UpdateLeadAction;
use App\Data\AgentOutcomeData;
use App\Enums\AgentOutcome;
use App\Enums\CadenceStatus;
use App\Enums\CampaignRecipientSkipReason;
use App\Enums\CampaignRecipientStatus;
use App\Enums\CampaignStatus;
use App\Enums\FollowUpBatchStatus;
use App\Enums\FollowUpStatus;
use App\Enums\LeadStatus;
use App\Enums\PulseWppErrorCode;
use App\Enums\ResponseMode;
use App\Jobs\RaiseUnconfirmedReplyAttentionJob;
use App\Jobs\SendCampaignRecipientJob;
use App\Jobs\SendFollowUpJob;
use App\Models\CadenceStep;
use App\Models\Campaign;
use App\Models\Conversation;
use App\Models\FollowUp;
use App\Models\FollowUpBatch;
use App\Models\FollowUpSetting;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner);
    config(['services.pulse_wpp.webhook_secret' => 'secret', 'services.pulse_wpp.owner_id' => $this->owner->id]);
    // A Monday, inside the automatic sending window.
    $this->travelTo('2026-12-07 15:00:00');

    foreach ([3 => 'Dia 3', 5 => 'Dia 5'] as $day => $content) {
        CadenceStep::factory()->create(['user_id' => $this->owner->id, 'day' => $day, 'content' => $content]);
    }

    $this->sends = [];
    $this->isUnconfirmed = fn (int $send): bool => false;
    Http::fake([
        'pulse-wpp.test/whatsapp/status' => Http::response(['status' => 'connected']),
        'pulse-wpp.test/messages' => function (Request $request) {
            $this->sends[] = [$request['phone'], $request['message']];

            return ($this->isUnconfirmed)(count($this->sends))
                ? Http::response(['success' => false, 'error' => ['code' => 'MESSAGE_SEND_UNCONFIRMED', 'message' => 'nope']], 504)
                : Http::response(['success' => true, 'messageId' => $request['messageId']]);
        },
    ]);
    Queue::fake();
});

function safeguardLead(array $attributes = []): Lead
{
    return Lead::factory()->create(['phone' => '(82) 99999-8888', 'status' => LeadStatus::NEW, ...$attributes]);
}

/**
 * @return list<Lead>
 */
function fiveLeads(): array
{
    return array_map(fn (int $i): Lead => safeguardLead(['phone' => "(82) 9999{$i}-000{$i}"]), range(1, 5));
}

function makeDue(Lead $lead): Lead
{
    LeadCadence::factory()->create(['lead_id' => $lead->id, 'steps_sent' => 0, 'step_anchor_on' => '2026-12-05', 'next_follow_up_on' => '2026-12-07']);

    return $lead;
}

/**
 * @param  list<Lead>  $leads
 */
function safeguardCampaign(array $leads, bool $start = true, string $text = 'Olá {nome}'): Campaign
{
    test()->post(route('campaigns.store'), [
        'name' => 'Lançamento',
        'lead_ids' => array_map(fn (Lead $lead): int => $lead->id, $leads),
        'messages' => [$text],
        'delay_min_seconds' => 30,
        'delay_max_seconds' => 90,
        'start' => $start,
    ])->assertSessionHasNoErrors();

    return Campaign::query()->latest('id')->firstOrFail();
}

function workCampaign(): void
{
    for ($next = 0; $next < count($jobs = Queue::pushed(SendCampaignRecipientJob::class)); $next++) {
        $jobs[$next]->handle(app(RenderMessageTemplateAction::class));
    }
}

/**
 * @param  list<Lead>  $leads
 */
function safeguardBatch(array $leads): void
{
    test()->post(route('follow-ups.batches.store'), [
        'lead_ids' => array_map(fn (Lead $lead): int => $lead->id, $leads),
        'delay_min_seconds' => 30,
        'delay_max_seconds' => 60,
    ])->assertRedirect();
}

function workBatch(): void
{
    for ($next = 0; $next < count($jobs = Queue::pushed(SendFollowUpJob::class)); $next++) {
        app()->call([$jobs[$next], 'handle']);
    }
}

function changeNumber(Lead $lead, bool $isCorrection, string $phone = '(82) 97777-6666'): void
{
    test()->put(route('leads.update', $lead), [
        'company_name' => $lead->company_name,
        'city' => $lead->city,
        'phone' => $phone,
        'phone_correction' => $isCorrection,
    ])->assertSessionHasNoErrors();
}

function inboundMessageFrom(string $phone): void
{
    $user = Auth::user();
    Auth::logout();
    $body = json_encode(['eventId' => (string) Str::uuid(), 'messageId' => '3EB0'.Str::random(16), 'type' => 'text', 'text' => 'Quem é?', 'timestamp' => now()->toIso8601String(), 'phone' => $phone, 'direction' => 'inbound', 'origin' => 'phone']);
    test()->call('POST', route('webhooks.pulse-wpp'), server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PULSE_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, 'secret')], content: $body)->assertSuccessful();
    Auth::login($user);
}

describe('a gateway that stops confirming', function () {
    test('stops a Campaign after 3 sends and offers the rest for retry', function () {
        $this->isUnconfirmed = fn (): bool => true;

        $campaign = safeguardCampaign(fiveLeads());
        workCampaign();

        expect($this->sends)->toHaveCount(3)
            ->and($campaign->refresh()->status)->toBe(CampaignStatus::PARTIAL)
            ->and($campaign->canRetryFailed())->toBeTrue()
            ->and($campaign->recipients()->where('error_code', PulseWppErrorCode::SEND_INTERRUPTED)->count())->toBe(2)
            ->and(Lead::query()->where('status', LeadStatus::CONTACTED)->count())->toBe(3);
    });

    test('a confirmed send in between starts the count again', function () {
        $this->isUnconfirmed = fn (int $send): bool => $send !== 3;

        $campaign = safeguardCampaign(fiveLeads());
        workCampaign();

        expect($this->sends)->toHaveCount(5)
            ->and($campaign->refresh()->status)->toBe(CampaignStatus::COMPLETED);
    });

    test('stops a Follow-up batch, leaving the rest due', function () {
        $this->isUnconfirmed = fn (): bool => true;

        safeguardBatch(array_map(makeDue(...), fiveLeads()));
        workBatch();

        expect($this->sends)->toHaveCount(3)
            ->and(FollowUpBatch::sole()->status)->toBe(FollowUpBatchStatus::FAILED)
            ->and(FollowUp::query()->where('status', FollowUpStatus::SKIPPED)->count())->toBe(2)
            ->and(LeadCadence::query()->where('steps_sent', 0)->count())->toBe(2);

        $this->get(route('follow-ups.index'))->assertInertia(fn (Assert $page) => $page->where('wasSendInterruptedToday', true));
    });

    test('holds automatic sending until the next day', function () {
        $this->isUnconfirmed = fn (): bool => true;
        FollowUpSetting::forUser($this->owner->id)->fill(['automatic_for_all' => true])->save();
        array_map(makeDue(...), fiveLeads());

        $this->artisan('follow-ups:run')->assertSuccessful();
        workBatch();
        $this->artisan('follow-ups:run')->assertSuccessful();

        expect($this->sends)->toHaveCount(3)
            ->and(FollowUpBatch::count())->toBe(1);

        $this->travelTo('2026-12-08 15:00:00');
        $this->artisan('follow-ups:run')->assertSuccessful();

        expect(FollowUpBatch::count())->toBe(2);
    });
});

describe('a changed phone', function () {
    test('an incomplete one is refused and the Cadence stays', function () {
        $lead = makeDue(safeguardLead());

        $this->put(route('leads.update', $lead), ['company_name' => 'X', 'phone' => '8199999', 'phone_correction' => true])
            ->assertSessionHasErrors('phone');

        expect(LeadCadence::count())->toBe(1);
    });

    test('is not saved without saying whether the old number was wrong', function () {
        $lead = makeDue(safeguardLead());

        $this->put(route('leads.update', $lead), ['company_name' => 'X', 'phone' => '(82) 97777-6666'])
            ->assertSessionHasErrors('phone_correction');

        expect(LeadCadence::count())->toBe(1);
    });

    test('an incomplete one already saved does not block other edits', function () {
        $lead = safeguardLead(['phone' => '12345']);

        $this->put(route('leads.update', $lead), ['company_name' => 'Novo nome', 'phone' => '12345'])->assertSessionHasNoErrors();

        expect($lead->refresh()->company_name)->toBe('Novo nome');
    });

    test('a running Campaign sends nothing to the old number', function (bool $isCorrection) {
        $lead = safeguardLead(['city' => 'Maceió']);
        $campaign = safeguardCampaign([$lead], text: 'Vi sua empresa em {cidade}');

        changeNumber($lead, $isCorrection);
        workCampaign();

        expect($this->sends)->toBe([])
            ->and($campaign->recipients()->sole()->skip_reason)->toBe(CampaignRecipientSkipReason::PHONE_CHANGED);
    })->with(['correction' => true, 'number change' => false]);

    test('a draft Campaign skips the old number, and saving it again takes the new one', function () {
        $lead = safeguardLead();
        $draft = safeguardCampaign([$lead], start: false);

        changeNumber($lead, true);

        expect($draft->recipients()->sole()->lead_id)->toBe($lead->id);

        $this->post(route('campaigns.start', $draft))->assertSessionHasNoErrors();

        expect($this->sends)->toBe([])
            ->and($draft->recipients()->sole()->status)->toBe(CampaignRecipientStatus::SKIPPED);
    });

    test('a pending Follow-up is not sent to the old number and stays due', function () {
        $lead = makeDue(safeguardLead());
        safeguardBatch([$lead]);

        changeNumber($lead, false);
        workBatch();

        expect($this->sends)->toBe([])
            ->and(FollowUp::sole()->status)->toBe(FollowUpStatus::SKIPPED)
            ->and(LeadCadence::sole()->steps_sent)->toBe(0);
    });

    test('a reply from the old number does not end the Cadence', function () {
        $lead = makeDue(safeguardLead(['status' => LeadStatus::CONTACTED]));
        Conversation::factory()->create(['phone' => '5582999998888', 'lead_id' => $lead->id]);

        changeNumber($lead, false);
        inboundMessageFrom('5582999998888');

        expect($lead->refresh()->status)->toBe(LeadStatus::CONTACTED)
            ->and(LeadCadence::sole()->status)->toBe(CadenceStatus::ACTIVE);
    });

    test('a correction is saved although the database was locked once', function () {
        $lead = safeguardLead(['status' => LeadStatus::CONTACTED]);
        // Before the first write: in a test the outer transaction is not
        // rolled back, as it would be in a request.
        $isLocked = true;
        DB::beforeExecuting(function (string $query) use (&$isLocked): void {
            if ($isLocked && str_starts_with($query, 'update "messages"')) {
                $isLocked = false;

                throw new PDOException('database is locked');
            }
        });

        app(UpdateLeadAction::class)->execute($lead, ['phone' => '(82) 97777-6666'], true);

        expect($isLocked)->toBeFalse()
            ->and($lead->refresh()->status)->toBe(LeadStatus::NEW)
            ->and($lead->phone)->toBe('(82) 97777-6666');
    });
});

describe('a reply that was not recorded', function () {
    test('stays in the field and can be sent again', function () {
        $conversation = Conversation::factory()->create();
        $isBroken = true;
        Message::creating(function () use (&$isBroken): void {
            if ($isBroken) {
                throw new PDOException('disk I/O error');
            }
        });
        $payload = ['content' => 'texto longo', 'submission_id' => 'abc'];

        $this->post(route('conversations.messages.store', $conversation), $payload)->assertSessionHasErrors('content');
        $isBroken = false;
        $this->post(route('conversations.messages.store', $conversation), $payload)->assertSessionHasNoErrors();

        expect($this->sends)->toHaveCount(1);
    });
});

test('an Agent reply confirmed in time raises no Attention request', function () {
    $this->isUnconfirmed = fn (): bool => true;
    $conversation = Conversation::factory()->create();

    app(HandleAgentOutcomeAction::class)->execute($conversation, new AgentOutcomeData(AgentOutcome::REPLY, reply: 'oi'), ResponseMode::AUTOMATIC, $conversation->messages()->get());
    app(ConfirmSentMessageAction::class)->execute($conversation->messages()->sole()->whatsapp_message_id, 'evt-1');
    app()->call([Queue::pushed(RaiseUnconfirmedReplyAttentionJob::class)->sole(), 'handle']);

    expect($conversation->attentionRequest()->exists())->toBeFalse()
        ->and($conversation->refresh()->response_mode)->not->toBe(ResponseMode::MANUAL);
});

test('a poll from a hidden tab leaves the Conversation unread', function () {
    $conversation = Conversation::factory()->create(['phone' => '5582999998888']);
    inboundMessageFrom('5582999998888');
    $isUnread = fn (): bool => Conversation::query()->whereKey($conversation->id)->whereHas('unreadReplies')->exists();

    $this->get(route('conversations.show', $conversation), ['X-Tab-Hidden' => '1'])->assertOk();
    expect($isUnread())->toBeTrue();

    $this->get(route('conversations.show', $conversation), ['X-Tab-Hidden' => '0'])->assertOk();
    expect($isUnread())->toBeFalse();
});
