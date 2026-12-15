<?php

use App\Enums\MessageAuthor;
use App\Enums\ResponseMode;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner);
});

function conversationNeedingAttention(string $reason, ?User $owner = null): Conversation
{
    $conversation = Conversation::factory()->create(['user_id' => ($owner ?? test()->owner)->id]);
    Message::factory()->create(['conversation_id' => $conversation->id]);
    $conversation->requestAttention($reason);

    return $conversation;
}

test('the menu counts the Conversations that need the User, on every page and poll', function () {
    conversationNeedingAttention('Primeira');
    conversationNeedingAttention('Segunda');
    $answered = conversationNeedingAttention('Já respondida');
    Message::factory()->create(['conversation_id' => $answered->id, 'direction' => 'outbound', 'author' => MessageAuthor::USER]);
    Conversation::factory()->create(['user_id' => $this->owner->id]);
    conversationNeedingAttention('De outro usuário', User::factory()->create());

    $this->get(route('leads.index'))->assertInertia(fn (Assert $page) => $page->where('attentionCount', 2));

    $this->get(route('conversations.index'))->assertInertia(fn (Assert $page) => $page
        ->reloadOnly('conversations', fn (Assert $reload) => $reload->where('attentionCount', 2)));
});

test('the Conversations list shows each reason and can be filtered to those that need the User', function () {
    $quiet = Conversation::factory()->create(['user_id' => $this->owner->id, 'last_message_at' => now()->addMinute()]);
    $waiting = conversationNeedingAttention('Quer agendar');

    $this->get(route('conversations.index'))->assertInertia(fn (Assert $page) => $page
        ->where('filters.attention', false)
        ->has('conversations.data', 2)
        ->where('conversations.data.0.id', $quiet->id)
        ->where('conversations.data.0.attention_request', null)
        ->where('conversations.data.1.attention_request.reason', 'Quer agendar'));

    $this->get(route('conversations.index', ['attention' => 1]))->assertInertia(fn (Assert $page) => $page
        ->where('filters.attention', true)
        ->has('conversations.data', 1)
        ->where('conversations.data.0.id', $waiting->id));
});

test('the dashboard shows the Conversations that need the User, the longest waiting first', function () {
    $this->travel(-2)->hours();
    $older = conversationNeedingAttention('Reclamação');
    $this->travelBack();
    conversationNeedingAttention('Pediu uma pessoa');
    conversationNeedingAttention('De outro usuário', User::factory()->create());

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('attentionRequests.data', 2)
        ->where('attentionRequests.data.0.id', $older->id)
        ->where('attentionRequests.data.0.attention_request.reason', 'Reclamação')
        ->where('attentionRequests.data.1.attention_request.reason', 'Pediu uma pessoa'));
});

test('choosing a mode where the Agent answers resolves the request', function (ResponseMode $mode) {
    $conversation = conversationNeedingAttention('Pediu uma pessoa');

    $this->put(route('conversations.response-mode.update', $conversation), ['response_mode' => $mode->value])
        ->assertRedirect();

    expect($conversation->attentionRequest()->exists())->toBeFalse()
        ->and($conversation->fresh()->response_mode)->toBe($mode);
})->with([
    'automatic' => ResponseMode::AUTOMATIC,
    'suggestion' => ResponseMode::SUGGESTION,
]);

test('resolving is for the Conversation\'s owner only', function () {
    $conversation = conversationNeedingAttention('De outro usuário', User::factory()->create());

    $this->delete(route('conversations.attention.destroy', $conversation))->assertNotFound();

    expect($conversation->attentionRequest()->withoutGlobalScopes()->exists())->toBeTrue();
});
