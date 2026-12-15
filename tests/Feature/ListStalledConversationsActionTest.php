<?php

use App\Actions\ListStalledConversationsAction;
use App\Enums\LeadStatus;
use App\Enums\MessageDirection;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @param  array<string, mixed>  $message
 */
function stalledConversationFor(User $user, array $message): Conversation
{
    $conversation = Conversation::factory()->create([
        'user_id' => $user->id,
        'lead_id' => Lead::factory()->create(['status' => LeadStatus::CONVERSATION])->id,
        'last_message_at' => now()->subDays(10),
    ]);

    Message::factory()->create([
        'conversation_id' => $conversation->id,
        'direction' => MessageDirection::INBOUND,
        'sent_at' => now()->subDays(10),
        ...$message,
    ]);

    return $conversation;
}

/**
 * The count and the page of the Conversations list, out of everything the action ran
 * (the eager loads also mention conversations through the owner scopes).
 *
 * @param  list<array{sql: string, bindings: array<int, mixed>}>  $queries
 * @return Collection<int, array{sql: string, bindings: array<int, mixed>}>
 */
function conversationListQueries(array $queries): Collection
{
    $grammar = DB::connection()->getQueryGrammar();
    $conversations = $grammar->wrap('conversations');

    return collect($queries)->filter(fn (array $query): bool => str_starts_with($query['sql'], "select * from {$conversations}")
        || str_starts_with($query['sql'], 'select count(*) as '.$grammar->wrap('aggregate')." from {$conversations}"));
}

test('lists only Conversations the Lead replied to, without collecting every User\'s replies', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $replied = stalledConversationFor($user, []);
    stalledConversationFor($user, ['is_automated_greeting' => true]);
    stalledConversationFor(User::factory()->create(), []);

    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = ['sql' => $query->sql, 'bindings' => $query->bindings];
    });

    $stalled = app(ListStalledConversationsAction::class)->execute($user->id);

    expect($stalled->total())->toBe(1)
        ->and($stalled->pluck('id')->all())->toBe([$replied->id]);

    $grammar = DB::connection()->getQueryGrammar();
    $conversationQueries = conversationListQueries($queries);
    expect($conversationQueries->contains(fn (array $query): bool => str_contains($query['sql'], 'count(*)')))->toBeTrue()
        ->and($conversationQueries->contains(fn (array $query): bool => str_contains($query['sql'], 'limit')))->toBeTrue();

    // Portable guard: no subquery collecting the replies of every User. It does not
    // depend on the order of the wheres, so only a return to that subquery breaks it.
    $everyUsersReplies = 'in (select '.$grammar->wrap('conversation_id').' from '.$grammar->wrap('messages');
    foreach ($conversationQueries as $query) {
        expect($query['sql'])->not->toContain($everyUsersReplies);
    }
});

test('the replies lookup does not scan messages in the query plan', function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('The plan format is driver specific; the portable test above guards the query shape.');
    }

    $user = User::factory()->create();
    $this->actingAs($user);
    stalledConversationFor($user, []);

    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = ['sql' => $query->sql, 'bindings' => $query->bindings];
    });

    app(ListStalledConversationsAction::class)->execute($user->id);

    $conversationQueries = conversationListQueries($queries);
    expect($conversationQueries)->not->toBeEmpty();

    foreach ($conversationQueries as $query) {
        $plan = collect(DB::select('EXPLAIN QUERY PLAN '.$query['sql'], $query['bindings']))->pluck('detail')->implode("\n");

        expect($plan)->not->toContain('SCAN messages');
    }
});

test('the replies lookup narrows by direction in the index, not row by row', function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('The plan format is driver specific.');
    }

    $user = User::factory()->create();
    $this->actingAs($user);
    stalledConversationFor($user, []);

    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = ['sql' => $query->sql, 'bindings' => $query->bindings];
    });

    app(ListStalledConversationsAction::class)->execute($user->id);

    foreach (conversationListQueries($queries) as $query) {
        $plan = collect(DB::select('EXPLAIN QUERY PLAN '.$query['sql'], $query['bindings']))->pluck('detail')->implode("\n");

        expect($plan)->toContain('conversation_id=? AND direction=? AND is_automated_greeting=?');
    }
});
