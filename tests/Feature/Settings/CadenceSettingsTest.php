<?php

use App\Enums\LeadStatus;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

/**
 * @return list<array{day: int, content: string}>
 */
function shownSteps(): array
{
    $steps = [];

    test()->get(route('cadence.edit'))->assertInertia(function (Assert $page) use (&$steps): void {
        $page->component('follow-ups/Cadence');
        $steps = array_map(
            fn (array $step): array => ['day' => $step['day'], 'content' => $step['content']],
            $page->toArray()['props']['steps'],
        );
    });

    return $steps;
}

test('the Cadence starts with steps on days 3, 5, 9 and 14', function () {
    $steps = shownSteps();

    expect(array_column($steps, 'day'))->toBe([3, 5, 9, 14])
        ->and($steps[0]['content'])->toContain('{nome}')
        ->and(shownSteps())->toBe($steps);
});

test('days and texts can be edited, added and removed', function () {
    $this->put(route('cadence.update'), ['steps' => [
        ['day' => 10, 'content' => 'Ainda faz sentido, {nome}?'],
        ['day' => 4, 'content' => 'Oi {nome}, de {cidade}!'],
    ]])->assertRedirect(route('cadence.edit'));

    expect(shownSteps())->toBe([
        ['day' => 4, 'content' => 'Oi {nome}, de {cidade}!'],
        ['day' => 10, 'content' => 'Ainda faz sentido, {nome}?'],
    ]);
});

test('each user has their own Cadence', function () {
    $this->put(route('cadence.update'), ['steps' => [['day' => 2, 'content' => 'Meu']]]);

    $this->actingAs(User::factory()->create());

    expect(array_column(shownSteps(), 'day'))->toBe([3, 5, 9, 14]);
});

test('invalid steps are refused', function (array $steps, string $field) {
    $this->put(route('cadence.update'), ['steps' => $steps])->assertSessionHasErrors($field);

    expect(array_column(shownSteps(), 'day'))->toBe([3, 5, 9, 14]);
})->with([
    'none' => [[], 'steps'],
    'on day 1, the first message itself' => [[['day' => 1, 'content' => 'Oi']], 'steps.0.day'],
    'two on the same day' => [[['day' => 3, 'content' => 'a'], ['day' => 3, 'content' => 'b']], 'steps.1.day'],
    'no text' => [[['day' => 3, 'content' => '']], 'steps.0.content'],
]);

test('changing the days reschedules the Leads in the Cadence', function () {
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => '3EB0A'])]);
    $this->travelTo('2026-12-07 15:00:00');
    $lead = Lead::factory()->create(['status' => LeadStatus::NEW]);
    $conversation = Conversation::factory()->create(['lead_id' => $lead->id]);
    $this->post(route('conversations.messages.store', $conversation), ['content' => 'Oi']);

    $this->put(route('cadence.update'), ['steps' => [['day' => 4, 'content' => 'Oi']]]);

    $this->get(route('leads.show', $lead))->assertInertia(fn (Assert $page) => $page
        ->where('cadence.next_follow_up_on', '2026-12-10')
        ->where('cadence.total_steps', 1));
});
