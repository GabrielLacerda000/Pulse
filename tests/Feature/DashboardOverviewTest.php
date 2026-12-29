<?php

use App\Enums\LeadStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\LeadStatusChange;
use App\Models\Message;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner);

    // 12:00 in São Paulo.
    $this->travelTo('2026-12-07 15:00:00');
});

/**
 * As production stores them: only what is sent to a Lead carries it, a reply is
 * reached through its Conversation.
 */
function messageTo(Lead $lead, MessageDirection $direction, string $sentAt, array $attributes = []): Message
{
    $conversation = Conversation::query()->where('lead_id', $lead->id)->first()
        ?? Conversation::factory()->create(['lead_id' => $lead->id]);

    return Message::factory()->create([
        'conversation_id' => $conversation->id,
        'lead_id' => $direction === MessageDirection::OUTBOUND ? $lead->id : null,
        'direction' => $direction,
        'sent_at' => $sentAt,
        ...$attributes,
    ]);
}

test('a Lead keeps the history of the statuses it went through', function () {
    $lead = Lead::factory()->create();
    $lead->update(['status' => LeadStatus::MEETING]);
    $lead->update(['company_name' => 'Outro nome']);

    expect(LeadStatusChange::query()->orderBy('id')->get()->map(
        fn (LeadStatusChange $change) => [$change->from_status, $change->to_status],
    )->all())->toBe([[null, LeadStatus::NEW], [LeadStatus::NEW, LeadStatus::MEETING]]);
});

test('counts the Leads of the period against the one before', function () {
    Lead::factory()->create(['created_at' => '2026-11-25 12:00:00']);
    Lead::factory()->count(2)->create(['created_at' => '2026-12-05 12:00:00']);
    Lead::factory()->create(['user_id' => User::factory()->create()->id]);

    $this->get(route('dashboard', ['period' => 7]))->assertInertia(fn (Assert $page) => $page
        ->where('period', 7)
        ->where('overview.metrics.total', ['value' => 3, 'previous' => 1])
        ->where('overview.metrics.new', ['value' => 2, 'previous' => 1]));
});

test('compares negotiation and conversion only once the history reaches back', function () {
    Lead::factory()->create(['status' => LeadStatus::WON]);

    $this->get(route('dashboard', ['period' => 7]))->assertInertia(fn (Assert $page) => $page
        ->where('overview.metrics.conversion', ['value' => 100, 'previous' => null])
        ->where('overview.metrics.negotiating.previous', null));
});

test('reads where each Lead stood when the period began', function () {
    $this->travelTo('2026-11-20 15:00:00');
    $won = Lead::factory()->create(['status' => LeadStatus::PROPOSAL]);
    Lead::factory()->create(['status' => LeadStatus::MEETING]);

    $this->travelTo('2026-12-07 15:00:00');
    $won->update(['status' => LeadStatus::WON]);

    $this->get(route('dashboard', ['period' => 7]))->assertInertia(fn (Assert $page) => $page
        ->where('overview.metrics.negotiating', ['value' => 1, 'previous' => 2])
        ->where('overview.metrics.conversion', ['value' => 50, 'previous' => 0])
        ->where('overview.funnel', ['new' => 0, 'contacted' => 0, 'negotiating' => 1, 'won' => 1]));
});

test('charts new Leads and first contacts by São Paulo day', function () {
    // 23:00 of 6 December in São Paulo.
    $lead = Lead::factory()->create(['created_at' => '2026-12-07 02:00:00']);
    messageTo($lead, MessageDirection::OUTBOUND, '2026-12-07 13:00:00');
    messageTo($lead, MessageDirection::OUTBOUND, '2026-12-07 14:00:00');

    $this->get(route('dashboard', ['period' => 7]))->assertInertia(fn (Assert $page) => $page
        ->has('overview.series', 7)
        ->where('overview.series.5', ['date' => '2026-12-06', 'new' => 1, 'contacted' => 0])
        ->where('overview.series.6', ['date' => '2026-12-07', 'new' => 0, 'contacted' => 1]));
});

test('does not count again a Lead first contacted before the period', function () {
    $lead = Lead::factory()->create();
    messageTo($lead, MessageDirection::OUTBOUND, '2026-11-01 13:00:00');
    messageTo($lead, MessageDirection::OUTBOUND, '2026-12-07 13:00:00');

    $this->get(route('dashboard', ['period' => 7]))->assertInertia(fn (Assert $page) => $page
        ->where('overview.series.6.contacted', 0));
});

test('falls back to 30 days on an unknown period', function () {
    $this->get(route('dashboard', ['period' => 12]))->assertInertia(fn (Assert $page) => $page
        ->where('period', 30)
        ->has('overview.series', 30));
});

test('lists what happened to the Leads, newest first', function () {
    $lead = Lead::factory()->create(['company_name' => 'Padaria Sol', 'created_at' => '2026-12-07 10:00:00']);
    messageTo($lead, MessageDirection::OUTBOUND, '2026-12-07 11:00:00');
    messageTo($lead, MessageDirection::INBOUND, '2026-12-07 12:00:00');

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('recentActivity', 3)
        ->where('recentActivity.0.type', 'reply_received')
        ->where('recentActivity.1.type', 'message_sent')
        ->where('recentActivity.2.type', 'lead_created')
        ->where('recentActivity.0.company_name', 'Padaria Sol'));
});

test('shows up to 4 Leads in each open stage', function () {
    Lead::factory()->count(5)->create();
    $talking = Lead::factory()->create(['status' => LeadStatus::CONVERSATION]);
    messageTo($talking, MessageDirection::OUTBOUND, '2026-12-07 11:00:00');
    messageTo($talking, MessageDirection::INBOUND, '2026-12-07 12:00:00');
    Lead::factory()->create(['status' => LeadStatus::WON]);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('pipeline', 5)
        ->where('pipeline.0.status', 'new')
        ->where('pipeline.0.total', 5)
        ->has('pipeline.0.leads', 4)
        ->where('pipeline.0.leads.0.direction', null)
        ->where('pipeline.2.leads.0.direction', 'inbound'));
});

test('does not show a failed send as a message sent', function () {
    $lead = Lead::factory()->create();
    messageTo($lead, MessageDirection::OUTBOUND, '2026-12-07 14:00:00', ['status' => MessageStatus::FAILED]);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('pipeline.0.leads.0.direction', null));
});

test('does not show an automated greeting as a reply', function () {
    $lead = Lead::factory()->create();
    messageTo($lead, MessageDirection::OUTBOUND, '2026-12-07 11:00:00');
    messageTo($lead, MessageDirection::INBOUND, '2026-12-07 12:00:00', ['is_automated_greeting' => true]);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('pipeline.0.leads.0.direction', 'outbound')
        ->where('pipeline.0.leads.0.last_activity_at', '2026-12-07T11:00:00+00:00'));
});
