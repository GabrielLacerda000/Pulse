<?php

use App\Actions\ListStalledConversationsAction;
use App\Enums\LeadStatus;
use App\Enums\MessageDirection;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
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

test('lists only Conversations the Lead replied to, checking replies per Conversation', function () {
    $user = User::factory()->create();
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

    $conversationQueries = collect($queries)->filter(fn (array $query): bool => str_starts_with($query['sql'], 'select') && str_contains($query['sql'], 'from "conversations"'));
    expect($conversationQueries->contains(fn (array $query): bool => str_contains($query['sql'], 'count(*)')))->toBeTrue()
        ->and($conversationQueries->contains(fn (array $query): bool => str_contains($query['sql'], 'limit')))->toBeTrue();

    foreach ($conversationQueries as $query) {
        $plan = collect(DB::select('EXPLAIN QUERY PLAN '.$query['sql'], $query['bindings']))
            ->pluck('detail')
            ->implode("\n");

        expect($plan)->not->toContain('SCAN messages');
    }
});
