<?php

use App\Enums\CadenceStatus;
use App\Enums\CampaignStatus;
use App\Enums\FollowUpBatchStatus;
use App\Enums\FollowUpStatus;
use App\Enums\LeadStatus;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Enums\PulseWppErrorCode;
use App\Jobs\SendFollowUpJob;
use App\Models\CadenceStep;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Conversation;
use App\Models\FollowUp;
use App\Models\FollowUpBatch;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\Message;
use App\Models\User;
use App\Services\PulseWppClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

// 2026-12-07 is a Monday.
beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner);

    foreach ([3 => 'Dia 3, {nome}', 5 => 'Dia 5, {nome}', 9 => 'Dia 9, {nome}'] as $day => $content) {
        CadenceStep::factory()->create(['user_id' => $this->owner->id, 'day' => $day, 'content' => $content]);
    }

    $this->travelTo('2026-12-07 15:00:00');
});

/**
 * @param  array<string, mixed>  $cadence
 * @param  array<string, mixed>  $lead
 */
function dueLead(array $cadence = [], array $lead = []): Lead
{
    $lead = Lead::factory()->create(['company_name' => 'Padaria Sol', 'phone' => '(82) 99999-8888', 'status' => LeadStatus::CONTACTED, ...$lead]);

    LeadCadence::factory()->create([
        'lead_id' => $lead->id,
        'steps_sent' => 0,
        'step_anchor_on' => '2026-12-05',
        'next_follow_up_on' => '2026-12-07',
        ...$cadence,
    ]);

    return $lead;
}

function fakeGateway(string $connection = 'connected', ?string $sendError = null): void
{
    Http::fake([
        'pulse-wpp.test/whatsapp/status' => Http::response(['status' => $connection]),
        'pulse-wpp.test/messages' => fn () => $sendError === null
            ? Http::response(['success' => true, 'messageId' => '3EB0'.Str::random(16)])
            : Http::response(['error' => ['code' => $sendError, 'message' => 'rejected']], 422),
    ]);
}

/**
 * @param  array<int, Lead>  $leads
 * @param  array<string, mixed>  $overrides
 */
function startFollowUps(array $leads, array $overrides = [])
{
    return test()->post(route('follow-ups.batches.store'), [
        'lead_ids' => array_map(fn (Lead $lead): int => $lead->id, $leads),
        'delay_min_seconds' => 30,
        'delay_max_seconds' => 60,
        ...$overrides,
    ]);
}

function cadenceOf(Lead $lead): LeadCadence
{
    return LeadCadence::query()->where('lead_id', $lead->id)->sole();
}

function runFollowUpJob(FollowUp $followUp): void
{
    (new SendFollowUpJob($followUp))->handle(app(PulseWppClient::class));
}

describe('the due list', function () {
    test('shows today and overdue Follow-ups with the text each Lead would receive, and sends nothing', function () {
        Http::fake();
        Queue::fake();
        $today = dueLead();
        $overdue = dueLead(['steps_sent' => 1, 'next_follow_up_on' => '2026-12-02'], ['company_name' => 'Bar Lua']);
        dueLead(['next_follow_up_on' => '2026-12-08']);

        $this->get(route('follow-ups.index'))->assertInertia(fn (Assert $page) => $page
            ->component('follow-ups/Index')
            ->has('followUps', 2)
            ->where('followUps.0.lead_id', $overdue->id)
            ->where('followUps.0.content', 'Dia 5, Bar Lua')
            ->where('followUps.0.step_number', 2)
            ->where('followUps.0.is_overdue', true)
            ->where('followUps.1.lead_id', $today->id)
            ->where('followUps.1.content', 'Dia 3, Padaria Sol')
            ->where('followUps.1.is_overdue', false)
            ->where('dailyLimit', 30)
            ->where('delaySeconds', ['floor' => 30, 'min' => 30, 'max' => 90])
            ->where('blockedReason', null)
            ->where('runningBatch', null));

        Queue::assertNothingPushed();
        Http::assertNothingSent();
    });

    test('leaves out Leads that cannot be followed up and other users\' Leads', function () {
        dueLead(['status' => CadenceStatus::REPLIED]);
        dueLead([], ['status' => LeadStatus::WON]);
        dueLead([], ['phone' => null]);

        $this->actingAs(User::factory()->create());
        dueLead();
        $this->actingAs($this->owner);

        $this->get(route('follow-ups.index'))->assertInertia(fn (Assert $page) => $page->has('followUps', 0));
    });

    test('counts the day in the business timezone', function () {
        dueLead(['next_follow_up_on' => '2026-12-08']);

        // Still the 7th in São Paulo.
        $this->travelTo('2026-12-08 02:00:00');

        $this->get(route('follow-ups.index'))->assertInertia(fn (Assert $page) => $page->has('followUps', 0));
    });
});

describe('starting a batch', function () {
    test('queues only the first selected Follow-up', function () {
        Queue::fake();
        fakeGateway();
        $first = dueLead();
        $second = dueLead();
        $unchecked = dueLead();

        startFollowUps([$first, $second])->assertRedirect(route('follow-ups.index'));

        $batch = FollowUpBatch::query()->sole();

        expect($batch->status)->toBe(FollowUpBatchStatus::RUNNING)
            ->and($batch->delay_min_seconds)->toBe(30)
            ->and($batch->delay_max_seconds)->toBe(60)
            ->and($batch->followUps()->pluck('lead_id')->all())->toBe([$first->id, $second->id])
            ->and(FollowUp::query()->where('lead_id', $unchecked->id)->exists())->toBeFalse();

        Queue::assertPushed(SendFollowUpJob::class, 1);
    });

    test('ignores selected Leads that are not due', function () {
        Queue::fake();
        fakeGateway();
        $future = dueLead(['next_follow_up_on' => '2026-12-09']);

        startFollowUps([$future])->assertInertiaFlash('toast.type', 'error');

        expect(FollowUpBatch::query()->count())->toBe(0);
        Queue::assertNothingPushed();
    });

    test('validates the interval and the Leads', function (array $overrides, string $field) {
        $lead = dueLead();

        startFollowUps([$lead], $overrides)->assertSessionHasErrors($field);
    })->with([
        'interval below the floor' => [['delay_min_seconds' => 10], 'delay_min_seconds'],
        'maximum below minimum' => [['delay_min_seconds' => 90, 'delay_max_seconds' => 60], 'delay_max_seconds'],
        'no Lead selected' => [['lead_ids' => []], 'lead_ids'],
    ]);

    test('rejects another user\'s Lead', function () {
        $this->actingAs(User::factory()->create());
        $foreign = dueLead();
        $this->actingAs($this->owner);

        startFollowUps([$foreign])->assertSessionHasErrors('lead_ids.0');
    });

    test('is blocked while WhatsApp is disconnected', function () {
        Queue::fake();
        fakeGateway(connection: 'disconnected');

        startFollowUps([dueLead()])->assertInertiaFlash('toast.type', 'error');

        expect(FollowUpBatch::query()->count())->toBe(0);
        Queue::assertNothingPushed();
    });
});

describe('a Campaign and a Follow-up batch never run together', function () {
    test('a running Campaign blocks the batch and explains why', function () {
        Queue::fake();
        fakeGateway();
        Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
        $reason = 'Você já tem uma campanha em andamento. Aguarde ela terminar antes de iniciar outro envio.';

        startFollowUps([dueLead()])->assertInertiaFlash('toast', ['type' => 'error', 'message' => $reason]);
        $this->get(route('follow-ups.index'))->assertInertia(fn (Assert $page) => $page->where('blockedReason', $reason));

        Queue::assertNothingPushed();
    });

    test('a running batch blocks a Campaign and explains why', function () {
        Queue::fake();
        fakeGateway();
        FollowUpBatch::factory()->create();
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::DRAFT]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);
        $reason = 'Há um envio de follow-ups em andamento. Aguarde ele terminar antes de iniciar outro envio.';

        $this->post(route('campaigns.start', $campaign))->assertInertiaFlash('toast', ['type' => 'error', 'message' => $reason]);
        $this->get(route('campaigns.index'))->assertInertia(fn (Assert $page) => $page->where('startBlockedReason', $reason));

        expect($campaign->refresh()->status)->toBe(CampaignStatus::DRAFT);
        Queue::assertNothingPushed();
    });

    test('a running batch blocks a second batch', function () {
        Queue::fake();
        fakeGateway();
        FollowUpBatch::factory()->create();

        startFollowUps([dueLead()])->assertInertiaFlash('toast.type', 'error');

        expect(FollowUpBatch::query()->count())->toBe(1);
    });

    test('a finished batch and another user\'s batch block nothing', function () {
        FollowUpBatch::factory()->create(['status' => FollowUpBatchStatus::COMPLETED]);
        $this->actingAs(User::factory()->create());
        FollowUpBatch::factory()->create();
        $this->actingAs($this->owner);

        $this->get(route('campaigns.index'))->assertInertia(fn (Assert $page) => $page->where('startBlockedReason', null));
    });
});

describe('sending', function () {
    test('sends each previewed text and records it in the Conversation', function () {
        fakeGateway();
        $lead = dueLead([], ['status' => LeadStatus::NEW]);
        $other = dueLead([], ['company_name' => 'Bar Lua', 'phone' => '(82) 98888-7777']);

        startFollowUps([$lead, $other]);

        Http::assertSent(fn (Request $request) => $request->url() === 'http://pulse-wpp.test/messages' && $request['phone'] === '5582999998888' && $request['message'] === 'Dia 3, Padaria Sol');
        Http::assertSent(fn (Request $request) => $request->url() === 'http://pulse-wpp.test/messages' && $request['message'] === 'Dia 3, Bar Lua');

        $message = Message::query()->where('lead_id', $lead->id)->sole();

        expect($message->author)->toBe(MessageAuthor::FOLLOW_UP)
            ->and($message->status)->toBe(MessageStatus::SENT)
            ->and($message->content)->toBe('Dia 3, Padaria Sol')
            ->and($lead->refresh()->status)->toBe(LeadStatus::CONTACTED)
            ->and(FollowUpBatch::query()->sole()->status)->toBe(FollowUpBatchStatus::COMPLETED)
            ->and(FollowUp::query()->where('status', FollowUpStatus::SENT)->count())->toBe(2);
    });

    test('a Lead is still marked as contacted when the database is locked once', function () {
        fakeGateway();
        $lead = dueLead([], ['status' => LeadStatus::NEW]);
        lockNextStatusHistoryWrite();

        startFollowUps([$lead]);

        expect($lead->refresh()->status)->toBe(LeadStatus::CONTACTED)
            ->and($lead->statusChanges()->where('to_status', LeadStatus::CONTACTED)->count())->toBe(1);
    });

    test('a late send pushes the following steps by the same interval, leaving one pending', function () {
        fakeGateway();
        // Day 3 was due on the 2nd and only goes out on the 7th.
        $lead = dueLead(['step_anchor_on' => '2026-11-30', 'next_follow_up_on' => '2026-12-02']);

        startFollowUps([$lead]);

        $cadence = cadenceOf($lead);

        expect($cadence->steps_sent)->toBe(1)
            ->and($cadence->step_anchor_on->toDateString())->toBe('2026-12-07')
            ->and($cadence->next_follow_up_on->toDateString())->toBe('2026-12-09');

        $this->get(route('follow-ups.index'))->assertInertia(fn (Assert $page) => $page->has('followUps', 0));
    });

    test('a Lead with no recorded first contact still moves to the next step', function () {
        fakeGateway();
        $lead = dueLead(['first_contact_at' => null, 'last_contact_at' => null]);

        startFollowUps([$lead]);

        expect(cadenceOf($lead)->steps_sent)->toBe(1)
            ->and(cadenceOf($lead)->next_follow_up_on->toDateString())->toBe('2026-12-09');
    });

    test('after the last step nothing is left pending', function () {
        fakeGateway();
        $lead = dueLead(['steps_sent' => 2]);

        startFollowUps([$lead]);

        expect(cadenceOf($lead)->steps_sent)->toBe(3)
            ->and(cadenceOf($lead)->next_follow_up_on)->toBeNull();
    });

    test('a failed send is recorded in the Conversation and stays due', function () {
        fakeGateway(sendError: 'MESSAGE_SEND_FAILED');
        $lead = dueLead();
        Message::factory()->create(['conversation_id' => Conversation::factory()->create(['phone' => '5582999998888'])->id]);

        startFollowUps([$lead]);

        $message = Message::query()->where('lead_id', $lead->id)->sole();

        expect($message->status)->toBe(MessageStatus::FAILED)
            ->and($message->author)->toBe(MessageAuthor::FOLLOW_UP)
            ->and($message->error_code)->toBe(PulseWppErrorCode::MESSAGE_SEND_FAILED)
            ->and(FollowUp::query()->sole()->status)->toBe(FollowUpStatus::FAILED)
            ->and(FollowUpBatch::query()->sole()->status)->toBe(FollowUpBatchStatus::COMPLETED)
            ->and(cadenceOf($lead)->steps_sent)->toBe(0)
            ->and(cadenceOf($lead)->next_follow_up_on->toDateString())->toBe('2026-12-07');
    });

    test('a logged out session aborts the batch without attempting the rest', function () {
        fakeGateway(sendError: 'WHATSAPP_AUTH_REQUIRED');
        $first = dueLead();
        $second = dueLead();

        startFollowUps([$first, $second]);

        expect(FollowUpBatch::query()->sole()->status)->toBe(FollowUpBatchStatus::FAILED)
            ->and(FollowUp::query()->orderBy('id')->pluck('status')->all())->toBe([FollowUpStatus::FAILED, FollowUpStatus::SKIPPED])
            ->and(Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/messages')))->toHaveCount(1);
    });

    test('the next one is delayed within the chosen interval', function () {
        Queue::fake();
        fakeGateway();
        startFollowUps([dueLead(), dueLead()]);
        [$first, $second] = FollowUp::query()->orderBy('id')->get();

        runFollowUpJob($first);

        Queue::assertPushed(SendFollowUpJob::class, fn (SendFollowUpJob $job) => $job->followUp->is($second)
            && $job->delay >= 30 && $job->delay <= 60);
    });

    test('a Follow-up already claimed is not sent again', function () {
        Queue::fake();
        fakeGateway();
        $lead = dueLead();
        startFollowUps([$lead]);
        $followUp = FollowUp::query()->sole();

        runFollowUpJob($followUp);
        runFollowUpJob($followUp);

        expect(Message::query()->count())->toBe(1)
            ->and(cadenceOf($lead)->steps_sent)->toBe(1);
    });

    test('a Lead that replied while waiting its turn is skipped', function () {
        Queue::fake();
        fakeGateway();
        $lead = dueLead();
        startFollowUps([$lead]);

        cadenceOf($lead)->update(['status' => CadenceStatus::REPLIED, 'next_follow_up_on' => null]);
        runFollowUpJob(FollowUp::query()->sole());

        expect(FollowUp::query()->sole()->status)->toBe(FollowUpStatus::SKIPPED)
            ->and(Message::query()->count())->toBe(0)
            ->and(FollowUpBatch::query()->sole()->status)->toBe(FollowUpBatchStatus::COMPLETED);
    });

    test('the job runs as the batch owner when the worker has no session', function () {
        Queue::fake();
        fakeGateway();
        $lead = dueLead();
        startFollowUps([$lead]);
        $followUp = FollowUp::query()->sole();
        Auth::logout();

        runFollowUpJob($followUp);

        expect(Auth::check())->toBeFalse();
        $this->actingAs($this->owner);
        expect(Message::query()->where('lead_id', $lead->id)->count())->toBe(1);
    });

    test('a job that dies mid-send fails its Follow-up and keeps the batch going', function () {
        Queue::fake();
        fakeGateway();
        startFollowUps([dueLead(), dueLead()]);
        [$first, $second] = FollowUp::query()->orderBy('id')->get();
        $first->update(['status' => FollowUpStatus::PROCESSING]);

        (new SendFollowUpJob($first))->failed(new RuntimeException('timeout'));

        expect($first->refresh()->status)->toBe(FollowUpStatus::FAILED)
            ->and($first->error_code)->toBe(PulseWppErrorCode::INTERNAL_ERROR)
            ->and(Message::query()->count())->toBe(0);

        Queue::assertPushed(SendFollowUpJob::class, fn (SendFollowUpJob $job) => $job->followUp->is($second));
    });

    test('a job that dies before claiming is queued again a limited number of times', function () {
        Queue::fake();
        fakeGateway();
        startFollowUps([dueLead()]);
        $followUp = FollowUp::query()->sole();

        (new SendFollowUpJob($followUp))->failed(new RuntimeException('locked'));
        Queue::assertPushed(SendFollowUpJob::class, fn (SendFollowUpJob $job) => $job->requeueCount === 1);

        (new SendFollowUpJob($followUp, 3))->failed(new RuntimeException('locked'));
        Queue::assertNotPushed(SendFollowUpJob::class, fn (SendFollowUpJob $job) => $job->requeueCount > 3);
    });
});

describe('a Lead with a foreign number', function () {
    test('is followed up on that number, not read as a Brazilian one', function () {
        fakeGateway();
        Queue::fake();
        $lead = dueLead([], ['phone' => '+1 (415) 555-1234']);

        startFollowUps([$lead]);
        runFollowUpJob(FollowUp::query()->sole());

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/messages') && $request['phone'] === '14155551234');
    });

    test('goes into a Campaign on that number', function () {
        $lead = Lead::factory()->create(['phone' => '+1 (415) 555-1234']);

        $this->post(route('campaigns.store'), [
            'name' => 'Abroad',
            'lead_ids' => [$lead->id],
            'messages' => ['Oi'],
            'delay_min_seconds' => 30,
            'delay_max_seconds' => 60,
        ])->assertSessionHasNoErrors();

        expect(CampaignRecipient::query()->sole()->phone)->toBe('14155551234');
    });
});
