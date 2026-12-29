<?php

use App\Actions\RenderMessageTemplateAction;
use App\Enums\CadenceStatus;
use App\Enums\CampaignRecipientStatus;
use App\Enums\CampaignStatus;
use App\Enums\FollowUpStatus;
use App\Enums\LeadStatus;
use App\Enums\LostReason;
use App\Jobs\SendCampaignRecipientJob;
use App\Jobs\SendFollowUpJob;
use App\Models\CadenceStep;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\CampaignRecipient;
use App\Models\Conversation;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\OptOut;
use App\Models\Suggestion;
use App\Models\User;
use App\Services\PulseWppClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

// 2026-12-07 is a Monday.
beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner);
    CadenceStep::factory()->create(['user_id' => $this->owner->id, 'day' => 3, 'content' => 'Dia 3, {nome}']);
    $this->travelTo('2026-12-07 15:00:00');

    Queue::fake();
    Http::preventStrayRequests();
    Http::fake([
        'pulse-wpp.test/whatsapp/status' => Http::response(['status' => 'connected']),
        'pulse-wpp.test/messages' => fn () => Http::response(['success' => true, 'messageId' => '3EB0'.Str::random(16)]),
    ]);
});

/**
 * A Lead with a Follow-up due today.
 *
 * @param  array<string, mixed>  $attributes
 */
function reachableLead(array $attributes = []): Lead
{
    $lead = Lead::factory()->create(['phone' => '(82) 99999-8888', 'status' => LeadStatus::CONTACTED, ...$attributes]);

    LeadCadence::factory()->create(['lead_id' => $lead->id, 'step_anchor_on' => '2026-12-05', 'next_follow_up_on' => '2026-12-07']);

    return $lead;
}

/**
 * The number as WhatsApp reports it, without the ninth digit the Lead has.
 */
function optOutNumber(string $phone = '558299998888'): OptOut
{
    return OptOut::factory()->create(['user_id' => test()->owner->id, 'phone' => $phone]);
}

/**
 * @param  array<int, Lead>  $leads
 */
function draftCampaignFor(array $leads): Campaign
{
    $campaign = Campaign::factory()->create(['status' => CampaignStatus::DRAFT]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);

    foreach ($leads as $lead) {
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'lead_id' => $lead->id, 'phone' => $lead->whatsapp_phone]);
    }

    return $campaign;
}

function sendToRecipient(CampaignRecipient $recipient): void
{
    (new SendCampaignRecipientJob($recipient))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));
}

function sentMessageCount(): int
{
    return Http::recorded(fn ($request) => str_ends_with($request->url(), '/messages'))->count();
}

describe('Campaigns', function () {
    test('an opted-out number is skipped when the Campaign starts', function () {
        $optedOut = reachableLead();
        $other = reachableLead(['phone' => '(82) 98888-7777']);
        $campaign = draftCampaignFor([$optedOut, $other]);
        optOutNumber();

        $this->post(route('campaigns.start', $campaign));

        [$first, $second] = $campaign->recipients()->orderBy('id')->get();
        expect($first->status)->toBe(CampaignRecipientStatus::SKIPPED)
            ->and($second->status)->toBe(CampaignRecipientStatus::PENDING);
        Queue::assertPushed(SendCampaignRecipientJob::class, fn ($job) => $job->recipient->id === $second->id);
    });

    test('a send already queued is skipped and the run goes on', function () {
        $campaign = draftCampaignFor([reachableLead(), reachableLead(['phone' => '(82) 98888-7777'])]);
        $this->post(route('campaigns.start', $campaign));
        [$first, $second] = $campaign->recipients()->orderBy('id')->get();
        optOutNumber();

        sendToRecipient($first);

        expect($first->fresh()->status)->toBe(CampaignRecipientStatus::SKIPPED)
            ->and(sentMessageCount())->toBe(0);
        Queue::assertPushed(SendCampaignRecipientJob::class, fn ($job) => $job->recipient->id === $second->id);

        sendToRecipient($second);

        expect(sentMessageCount())->toBe(1)
            ->and($campaign->fresh()->status)->toBe(CampaignStatus::COMPLETED);
        $this->get(route('campaigns.show', $campaign))
            ->assertInertia(fn ($page) => $page
                ->where('progress.sent', 1)
                ->where('progress.failed', 0)
                ->where('progress.skipped', 1)
                ->where('progress.pending', 0)
                ->where('progress.total', 2));
    });

    test('a Campaign of only opted-out numbers completes without sending', function () {
        $campaign = draftCampaignFor([reachableLead()]);
        optOutNumber();

        $this->post(route('campaigns.start', $campaign));

        expect($campaign->fresh()->status)->toBe(CampaignStatus::COMPLETED);
        Queue::assertNothingPushed();
    });

    test('an opted-out Lead is not offered for a new Campaign', function () {
        reachableLead();
        $other = reachableLead(['phone' => '(82) 98888-7777']);
        optOutNumber();

        $this->get(route('campaigns.create'))->assertInertia(fn (Assert $page) => $page
            ->has('leads', 1)
            ->where('leads.0.id', $other->id));
    });

    test('another User\'s Opt-out does not count', function () {
        $campaign = draftCampaignFor([reachableLead()]);
        OptOut::factory()->create(['user_id' => User::factory()->create()->id, 'phone' => '558299998888']);

        sendToRecipient($campaign->recipients()->sole());

        expect(sentMessageCount())->toBe(1);
    });
});

describe('Follow-ups', function () {
    test('an opted-out number is not listed as due, even on a new Lead', function () {
        optOutNumber();
        reachableLead();

        $this->get(route('follow-ups.index'))->assertInertia(fn (Assert $page) => $page->has('followUps', 0));
    });

    test('a send already queued is skipped', function () {
        $lead = reachableLead();
        $this->post(route('follow-ups.batches.store'), [
            'lead_ids' => [$lead->id],
            'delay_min_seconds' => 30,
            'delay_max_seconds' => 60,
        ]);
        optOutNumber();

        (new SendFollowUpJob(FollowUp::query()->sole()))->handle(app(PulseWppClient::class));

        expect(FollowUp::query()->sole()->status)->toBe(FollowUpStatus::SKIPPED)
            ->and(sentMessageCount())->toBe(0);
    });
});

describe('by hand', function () {
    test('marking moves the Lead to lost, out of the Cadence, sending nothing', function () {
        $lead = reachableLead();

        $this->post(route('leads.opt-out.store', $lead))->assertRedirect();

        expect(OptOut::query()->sole()->phone)->toBe('5582999998888')
            ->and($lead->fresh()->status)->toBe(LeadStatus::LOST)
            ->and($lead->fresh()->lost_reason)->toBe(LostReason::OPT_OUT)
            ->and(LeadCadence::query()->sole()->status)->toBe(CadenceStatus::CLOSED)
            ->and(sentMessageCount())->toBe(0);
        $this->get(route('leads.show', $lead))->assertInertia(fn (Assert $page) => $page
            ->where('isOptedOut', true)
            ->where('cadence.can_add', false));
    });

    test('undoing puts the Lead back and lets it be messaged, without resuming the Cadence', function () {
        $lead = reachableLead();
        $this->post(route('leads.opt-out.store', $lead));

        $this->delete(route('leads.opt-out.destroy', $lead))->assertRedirect();

        expect(OptOut::query()->count())->toBe(0)
            ->and($lead->fresh()->status)->toBe(LeadStatus::CONTACTED)
            ->and($lead->fresh()->lost_reason)->toBeNull()
            ->and(LeadCadence::query()->sole()->status)->toBe(CadenceStatus::CLOSED);
        $this->get(route('leads.show', $lead))->assertInertia(fn (Assert $page) => $page
            ->where('isOptedOut', false)
            ->where('cadence.can_add', true));
    });

    test('undoing leaves a Lead that was already lost, or moved since', function () {
        $alreadyLost = reachableLead(['status' => LeadStatus::LOST]);
        $moved = reachableLead(['status' => LeadStatus::MEETING]);
        $this->post(route('leads.opt-out.store', $moved));
        $moved->refresh()->update(['status' => LeadStatus::PROPOSAL]);

        $this->delete(route('leads.opt-out.destroy', $moved));

        expect($alreadyLost->fresh()->status)->toBe(LeadStatus::LOST)
            ->and($moved->fresh()->status)->toBe(LeadStatus::PROPOSAL);
    });

    test('undoing drops a confirmation still waiting for approval', function () {
        $lead = reachableLead();
        $this->post(route('leads.opt-out.store', $lead));
        $conversation = Conversation::factory()->create(['lead_id' => $lead->id, 'phone' => '558299998888']);
        $conversation->suggest('Não enviaremos mais.', isOptOutConfirmation: true);

        $this->delete(route('leads.opt-out.destroy', $lead));

        expect(Suggestion::query()->count())->toBe(0);
    });

    test('the Conversation shows it', function () {
        $lead = reachableLead();
        $conversation = Conversation::factory()->create(['lead_id' => $lead->id, 'phone' => '558299998888']);
        optOutNumber();

        $this->get(route('conversations.show', $conversation))->assertInertia(fn (Assert $page) => $page
            ->where('isOptedOut', true));
    });

    test('a Lead without a usable phone cannot be marked', function () {
        $lead = Lead::factory()->create(['phone' => null]);

        $this->post(route('leads.opt-out.store', $lead))->assertRedirect();

        expect(OptOut::query()->count())->toBe(0)
            ->and($lead->fresh()->status)->toBe(LeadStatus::NEW);
    });
});
