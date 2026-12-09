<?php

use App\Enums\CadenceStatus;
use App\Enums\CampaignStatus;
use App\Enums\FollowUpBatchStatus;
use App\Enums\FollowUpStatus;
use App\Enums\LeadStatus;
use App\Enums\LostReason;
use App\Jobs\SendFollowUpJob;
use App\Models\CadenceStep;
use App\Models\Campaign;
use App\Models\FollowUp;
use App\Models\FollowUpSetting;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\OptOut;
use App\Models\User;
use App\Services\PulseWppClient;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

// 2026-12-07 is a Monday. 15:00 UTC is 12:00 in Brasília.
beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner);

    foreach ([3 => 'Dia 3, {nome}', 5 => 'Dia 5, {nome}'] as $day => $content) {
        CadenceStep::factory()->create(['user_id' => $this->owner->id, 'day' => $day, 'content' => $content]);
    }

    $this->travelTo('2026-12-07 15:00:00');
});

/**
 * @param  array<string, mixed>  $cadence
 */
function automationLead(array $cadence = []): Lead
{
    $lead = Lead::factory()->create(['phone' => '(82) 99999-8888', 'status' => LeadStatus::CONTACTED]);

    LeadCadence::factory()->create([
        'lead_id' => $lead->id,
        'step_anchor_on' => '2026-12-05',
        'next_follow_up_on' => '2026-12-07',
        ...$cadence,
    ]);

    return $lead;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function automaticForAll(array $attributes = []): FollowUpSetting
{
    return FollowUpSetting::factory()->create(['user_id' => test()->owner->id, 'automatic_for_all' => true, ...$attributes]);
}

function fakeAutomationGateway(?string $sendError = null): void
{
    Http::fake([
        'pulse-wpp.test/whatsapp/status' => Http::response(['status' => 'connected']),
        'pulse-wpp.test/messages' => fn () => $sendError === null
            ? Http::response(['success' => true, 'messageId' => '3EB0'.Str::random(16)])
            : Http::response(['error' => ['code' => $sendError, 'message' => 'rejected']], 422),
    ]);
}

/**
 * The scheduled command runs with no session.
 */
function runScheduledFollowUps(): void
{
    $user = Auth::user();
    Auth::logout();

    test()->artisan('follow-ups:run')->assertSuccessful();

    expect(Auth::check())->toBeFalse();
    test()->actingAs($user);
}

/**
 * @return array<int, int>
 */
function queuedLeadIds(): array
{
    return FollowUp::query()->orderBy('id')->pluck('lead_id')->all();
}

/**
 * @param  array<int, Lead>  $leads
 */
function sendByHand(array $leads): void
{
    test()->post(route('follow-ups.batches.store'), [
        'lead_ids' => array_column($leads, 'id'),
        'delay_min_seconds' => 30,
        'delay_max_seconds' => 60,
    ])->assertSessionHasNoErrors();
}

function sendFollowUp(FollowUp $followUp): void
{
    (new SendFollowUpJob($followUp))->handle(app(PulseWppClient::class));
}

describe('automatic sending', function () {
    test('is off until the user turns it on', function () {
        fakeAutomationGateway();
        Queue::fake();
        automationLead();

        runScheduledFollowUps();

        Queue::assertNothingPushed();
    });

    test('sends every due Follow-up when on for all Leads, the oldest first', function () {
        fakeAutomationGateway();
        Queue::fake();
        automaticForAll();
        $today = automationLead();
        $overdue = automationLead(['next_follow_up_on' => '2026-12-02']);
        automationLead(['next_follow_up_on' => '2026-12-08']);

        runScheduledFollowUps();

        expect(queuedLeadIds())->toBe([$overdue->id, $today->id]);
        Queue::assertPushed(SendFollowUpJob::class, 1);
    });

    test('skips an opted-out number', function () {
        fakeAutomationGateway();
        Queue::fake();
        automaticForAll();
        OptOut::factory()->create(['user_id' => $this->owner->id, 'phone' => '5582999998888']);
        automationLead();

        runScheduledFollowUps();

        Queue::assertNothingPushed();
    });

    test('sends only to the chosen Leads when not on for all', function () {
        fakeAutomationGateway();
        Queue::fake();
        $chosen = automationLead(['is_automatic' => true]);
        automationLead();

        runScheduledFollowUps();

        expect(queuedLeadIds())->toBe([$chosen->id]);
    });
});

describe('the sending window', function () {
    test('is weekdays from 09:00 to 18:00 in Brasília by default', function (string $utc, bool $sends) {
        fakeAutomationGateway();
        Queue::fake();
        automaticForAll();
        automationLead(['next_follow_up_on' => '2026-12-04']);

        $this->travelTo($utc);
        runScheduledFollowUps();

        Queue::assertPushed(SendFollowUpJob::class, $sends ? 1 : 0);
    })->with([
        'before the start' => ['2026-12-07 11:59:00', false],
        'at the start' => ['2026-12-07 12:00:00', true],
        'before the end' => ['2026-12-07 20:59:00', true],
        'at the end' => ['2026-12-07 21:00:00', false],
        'Saturday' => ['2026-12-12 15:00:00', false],
        'Sunday' => ['2026-12-13 15:00:00', false],
    ]);

    test('follows the configured times', function () {
        fakeAutomationGateway();
        Queue::fake();
        automaticForAll(['start_time' => '13:00', 'end_time' => '14:00']);
        automationLead();

        runScheduledFollowUps();
        Queue::assertNothingPushed();

        $this->travelTo('2026-12-07 16:00:00');
        runScheduledFollowUps();
        Queue::assertPushed(SendFollowUpJob::class, 1);
    });

    test('leaves overdue what had not gone out when it closed', function () {
        fakeAutomationGateway();
        Queue::fake();
        automaticForAll();
        automationLead(['next_follow_up_on' => '2026-12-04']);
        $second = automationLead();
        runScheduledFollowUps();
        [$one, $two] = FollowUp::query()->orderBy('id')->get()->all();
        sendFollowUp($one);

        $this->travelTo('2026-12-07 21:00:00');
        sendFollowUp($two);

        expect($one->refresh()->status)->toBe(FollowUpStatus::SENT)
            ->and($two->refresh()->status)->toBe(FollowUpStatus::SKIPPED)
            ->and($two->batch->status)->toBe(FollowUpBatchStatus::COMPLETED)
            ->and(LeadCadence::query()->where('lead_id', $second->id)->sole()->next_follow_up_on->toDateString())->toBe('2026-12-07');

        $this->travelTo('2026-12-08 15:00:00');
        runScheduledFollowUps();

        expect(FollowUp::query()->latest('id')->first()->lead_id)->toBe($second->id);
    });

    test('does not bind a batch the user started', function () {
        fakeAutomationGateway();
        Queue::fake();
        automaticForAll(['daily_limit' => 1]);
        $leads = [automationLead(), automationLead()];
        $this->travelTo('2026-12-07 23:00:00');
        sendByHand($leads);

        FollowUp::query()->orderBy('id')->get()->each(fn (FollowUp $followUp) => sendFollowUp($followUp));

        expect(FollowUp::query()->where('status', FollowUpStatus::SENT)->count())->toBe(2);
    });
});

describe('the daily limit', function () {
    test('caps what a business day sends, leaving the rest overdue for the next one', function () {
        fakeAutomationGateway();
        automaticForAll(['daily_limit' => 2]);
        $leads = [
            automationLead(['next_follow_up_on' => '2026-12-03']),
            automationLead(['next_follow_up_on' => '2026-12-04']),
            automationLead(),
        ];

        runScheduledFollowUps();
        runScheduledFollowUps();

        expect(queuedLeadIds())->toBe([$leads[0]->id, $leads[1]->id]);
        $this->get(route('follow-ups.index'))->assertInertia(fn (Assert $page) => $page
            ->has('followUps', 1)
            ->where('followUps.0.lead_id', $leads[2]->id)
            ->where('dailyLimit', 2));

        $this->travelTo('2026-12-08 15:00:00');
        runScheduledFollowUps();

        expect(queuedLeadIds())->toBe([$leads[0]->id, $leads[1]->id, $leads[2]->id]);
    });

    test('counts what the user sent by hand that day', function () {
        fakeAutomationGateway();
        automaticForAll(['daily_limit' => 1]);
        $byHand = automationLead();
        sendByHand([$byHand]);
        automationLead();

        runScheduledFollowUps();

        expect(queuedLeadIds())->toBe([$byHand->id]);
    });

    test('stops a running batch when lowered', function () {
        fakeAutomationGateway();
        Queue::fake();
        $setting = automaticForAll();
        automationLead();
        automationLead();
        runScheduledFollowUps();
        [$one, $two] = FollowUp::query()->orderBy('id')->get()->all();
        sendFollowUp($one);

        $setting->update(['daily_limit' => 1]);
        sendFollowUp($two);

        expect($two->refresh()->status)->toBe(FollowUpStatus::SKIPPED);
    });
});

describe('what holds automatic Follow-ups back', function () {
    test('a running Campaign, until it ends', function () {
        fakeAutomationGateway();
        Queue::fake();
        automaticForAll();
        $lead = automationLead();
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);

        runScheduledFollowUps();
        Queue::assertNothingPushed();

        $campaign->update(['status' => CampaignStatus::COMPLETED]);
        $this->travelTo('2026-12-07 20:00:00');
        runScheduledFollowUps();

        expect(queuedLeadIds())->toBe([$lead->id]);
    });

    test('a failed send, until the next day', function () {
        fakeAutomationGateway('SEND_FAILED');
        automaticForAll();
        $lead = automationLead();

        runScheduledFollowUps();
        runScheduledFollowUps();
        expect(queuedLeadIds())->toBe([$lead->id]);

        $this->travelTo('2026-12-08 15:00:00');
        runScheduledFollowUps();
        expect(queuedLeadIds())->toBe([$lead->id, $lead->id]);
    });

    test('turning it off for a Lead before its turn', function () {
        fakeAutomationGateway();
        Queue::fake();
        $lead = automationLead(['is_automatic' => true]);
        runScheduledFollowUps();

        LeadCadence::query()->where('lead_id', $lead->id)->update(['is_automatic' => false]);
        sendFollowUp(FollowUp::query()->sole());

        expect(FollowUp::query()->sole()->status)->toBe(FollowUpStatus::SKIPPED);
    });

    test('another user having it on', function () {
        fakeAutomationGateway();
        Queue::fake();
        automaticForAll();
        $mine = automationLead();

        $this->actingAs(User::factory()->create());
        automationLead();
        $this->actingAs($this->owner);

        runScheduledFollowUps();

        expect(FollowUp::withoutGlobalScopes()->pluck('lead_id')->all())->toBe([$mine->id]);
    });
});

describe('a Lead that never answers', function () {
    /**
     * Both steps sent, the last one on Monday the 7th.
     *
     * @param  array<string, mixed>  $cadence
     */
    function finishedLead(array $cadence = []): Lead
    {
        return automationLead(['steps_sent' => 2, 'step_anchor_on' => '2026-12-07', 'next_follow_up_on' => null, ...$cadence]);
    }

    test('moves to lost as "sem resposta" 3 days after the last step, even with automatic sending off', function () {
        $lead = finishedLead();

        $this->travelTo('2026-12-10 02:00:00');
        runScheduledFollowUps();
        expect($lead->refresh()->status)->toBe(LeadStatus::CONTACTED);

        $this->travelTo('2026-12-10 15:00:00');
        runScheduledFollowUps();

        expect($lead->refresh()->status)->toBe(LeadStatus::LOST)
            ->and($lead->lost_reason)->toBe(LostReason::NO_REPLY)
            ->and(LeadCadence::query()->where('lead_id', $lead->id)->sole()->status)->toBe(CadenceStatus::CLOSED);
        $this->get(route('leads.show', $lead))->assertInertia(fn (Assert $page) => $page->where('lead.lost_reason', 'no_reply'));
    });

    test('counts the 3 days from the actual send of the last step', function () {
        fakeAutomationGateway();
        $lead = automationLead(['steps_sent' => 1, 'next_follow_up_on' => '2026-12-01']);
        sendByHand([$lead]);

        $this->travelTo('2026-12-09 15:00:00');
        runScheduledFollowUps();
        expect($lead->refresh()->status)->toBe(LeadStatus::CONTACTED);

        $this->travelTo('2026-12-10 15:00:00');
        runScheduledFollowUps();
        expect($lead->refresh()->status)->toBe(LeadStatus::LOST);
    });

    test('is not one with a step still to be sent, however late', function () {
        $lead = automationLead(['steps_sent' => 1, 'step_anchor_on' => '2026-11-02', 'next_follow_up_on' => '2026-11-04']);

        runScheduledFollowUps();

        expect($lead->refresh()->status)->toBe(LeadStatus::CONTACTED);
    });

    test('is not one that left the Cadence', function (CadenceStatus $status) {
        $lead = finishedLead(['status' => $status]);

        $this->travelTo('2026-12-20 15:00:00');
        runScheduledFollowUps();

        expect($lead->refresh()->status)->toBe(LeadStatus::CONTACTED);
    })->with([CadenceStatus::REPLIED, CadenceStatus::REMOVED]);

    test('is not one the user already moved further down the pipeline', function () {
        $lead = finishedLead();
        $lead->update(['status' => LeadStatus::MEETING]);

        $this->travelTo('2026-12-20 15:00:00');
        runScheduledFollowUps();

        expect($lead->refresh()->status)->toBe(LeadStatus::MEETING);
    });

    test('loses the reason once moved out of lost', function () {
        $lead = finishedLead();
        $this->travelTo('2026-12-10 15:00:00');
        runScheduledFollowUps();

        $this->patch(route('leads.status.update', $lead), ['status' => 'conversation']);

        expect($lead->refresh()->lost_reason)->toBeNull();
    });
});

describe('configuring it', function () {
    test('starts off, from 09:00 to 18:00, with a daily limit of 30', function () {
        $this->get(route('cadence.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('automation', [
                'automatic_for_all' => false,
                'start_time' => '09:00',
                'end_time' => '18:00',
                'daily_limit' => 30,
            ]));
    });

    test('saves the window, the limit and whether all Leads are covered', function () {
        $this->put(route('cadence.automation.update'), [
            'automatic_for_all' => 'on',
            'start_time' => '08:30',
            'end_time' => '17:00',
            'daily_limit' => '12',
        ])->assertRedirect(route('cadence.edit'));

        $this->get(route('cadence.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('automation', [
                'automatic_for_all' => true,
                'start_time' => '08:30',
                'end_time' => '17:00',
                'daily_limit' => 12,
            ]));

        // An unchecked box is not submitted at all.
        $this->put(route('cadence.automation.update'), ['start_time' => '08:30', 'end_time' => '17:00', 'daily_limit' => 12]);

        $this->get(route('cadence.edit'))->assertInertia(fn (Assert $page) => $page->where('automation.automatic_for_all', false));
        expect(FollowUpSetting::query()->count())->toBe(1);
    });

    test('refuses an unusable window or limit', function (array $input, string $field) {
        $this->put(route('cadence.automation.update'), [
            'start_time' => '09:00',
            'end_time' => '18:00',
            'daily_limit' => 30,
            ...$input,
        ])->assertSessionHasErrors($field);
    })->with([
        'end before start' => [['end_time' => '08:00'], 'end_time'],
        'not a time' => [['start_time' => '9h'], 'start_time'],
        'no limit' => [['daily_limit' => 0], 'daily_limit'],
    ]);

    test('turns on and off for one Lead', function () {
        $lead = automationLead();

        $this->put(route('leads.cadence.automatic.update', $lead), ['is_automatic' => '1']);

        $this->get(route('leads.show', $lead))->assertInertia(fn (Assert $page) => $page
            ->where('cadence.is_automatic', true)
            ->where('cadence.automatic_for_all', false));

        $this->put(route('leads.cadence.automatic.update', $lead), ['is_automatic' => '0']);

        $this->get(route('leads.show', $lead))->assertInertia(fn (Assert $page) => $page->where('cadence.is_automatic', false));
    });

    test('cannot be turned on for a Lead outside the Cadence', function () {
        $lead = Lead::factory()->create();

        $this->put(route('leads.cadence.automatic.update', $lead), ['is_automatic' => '1'])
            ->assertInertiaFlash('toast.type', 'error');

        expect(LeadCadence::query()->count())->toBe(0);
    });

    test('is refused for another user\'s Lead', function () {
        $lead = automationLead();

        $this->actingAs(User::factory()->create())
            ->put(route('leads.cadence.automatic.update', $lead), ['is_automatic' => '1'])
            ->assertNotFound();
    });
});

test('the command is scheduled every minute', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'follow-ups:run'));

    expect($event?->expression)->toBe('* * * * *');
});
