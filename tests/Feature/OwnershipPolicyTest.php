<?php

use App\Models\Campaign;
use App\Models\CompanyKnowledge;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Suggestion;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;

/*
 * The owner global scopes already turn another user's record into a 404. These
 * tests bind the route parameter without the scope, to prove the policies still
 * deny access if a query ever skips it.
 */

beforeEach(function () {
    $this->actingAs(User::factory()->create());

    foreach (['lead' => Lead::class, 'campaign' => Campaign::class, 'message_template' => MessageTemplate::class, 'conversation' => Conversation::class, 'company_knowledge' => CompanyKnowledge::class, 'suggestion' => Suggestion::class] as $parameter => $model) {
        Route::bind($parameter, fn (string $id) => $model::withoutGlobalScopes()->findOrFail($id));
    }
});

test('another user\'s lead is forbidden even when the owner scope is skipped', function (string $method, string $routeName) {
    $lead = Lead::factory()->create(['user_id' => User::factory()->create()->id, 'notes' => 'original']);
    $original = $lead->fresh()->getAttributes();

    $this->{$method}(route($routeName, $lead))->assertForbidden();

    expect(Lead::withoutGlobalScopes()->find($lead->id)?->getAttributes())->toBe($original);
})->with([
    ['get', 'leads.show'],
    ['get', 'leads.edit'],
    ['put', 'leads.update'],
    ['patch', 'leads.notes.update'],
    ['patch', 'leads.status.update'],
    ['post', 'leads.cadence.store'],
    ['post', 'leads.opt-out.store'],
    ['delete', 'leads.opt-out.destroy'],
    ['delete', 'leads.cadence.destroy'],
    ['put', 'leads.cadence.automatic.update'],
    ['delete', 'leads.destroy'],
]);

test('another user\'s campaign is forbidden even when the owner scope is skipped', function (string $method, string $routeName) {
    $campaign = Campaign::factory()->create(['user_id' => User::factory()->create()->id]);
    $original = $campaign->fresh()->getAttributes();

    $this->{$method}(route($routeName, $campaign))->assertForbidden();

    expect(Campaign::withoutGlobalScopes()->find($campaign->id)?->getAttributes())->toBe($original);
})->with([
    ['get', 'campaigns.show'],
    ['get', 'campaigns.progress'],
    ['get', 'campaigns.edit'],
    ['put', 'campaigns.update'],
    ['post', 'campaigns.start'],
    ['delete', 'campaigns.destroy'],
]);

test('another user\'s message template is forbidden even when the owner scope is skipped', function (string $method, string $routeName) {
    $template = MessageTemplate::factory()->create(['user_id' => User::factory()->create()->id]);
    $original = $template->fresh()->getAttributes();

    $this->{$method}(route($routeName, $template))->assertForbidden();

    expect(MessageTemplate::withoutGlobalScopes()->find($template->id)?->getAttributes())->toBe($original);
})->with([
    ['get', 'message-templates.edit'],
    ['put', 'message-templates.update'],
    ['delete', 'message-templates.destroy'],
]);

test('another user\'s conversation is forbidden even when the owner scope is skipped', function () {
    $conversation = Conversation::factory()->create(['user_id' => User::factory()->create()->id]);

    $this->get(route('conversations.show', $conversation))->assertForbidden();
    $this->post(route('conversations.messages.store', $conversation), ['content' => 'Oi'])->assertForbidden();
    $this->put(route('conversations.response-mode.update', $conversation), ['response_mode' => 'manual'])->assertForbidden();
    $this->delete(route('conversations.attention.destroy', $conversation))->assertForbidden();

    expect($conversation->messages()->withoutGlobalScopes()->count())->toBe(0);
});

test('classifying a message in another user\'s conversation is forbidden even when the owner scope is skipped', function (string $method, string $routeName) {
    $message = Message::factory()->create([
        'conversation_id' => Conversation::factory()->create(['user_id' => User::factory()->create()->id])->id,
    ]);
    // The message is looked up through its Conversation, with the owner scope on.
    Route::bind('message', fn (string $id) => Message::withoutGlobalScopes()->findOrFail($id));

    $this->{$method}(route($routeName, [$message->conversation_id, $message]))->assertForbidden();
})->with([
    ['put', 'conversations.messages.automated-greeting.update'],
    ['delete', 'conversations.messages.automated-greeting.destroy'],
]);

test('another user\'s suggestion is forbidden even when the owner scope is skipped', function () {
    $suggestion = Suggestion::factory()->create([
        'conversation_id' => Conversation::factory()->create(['user_id' => User::factory()->create()->id])->id,
    ]);

    $this->post(route('suggestions.approval.store', $suggestion), ['content' => 'Oi'])->assertForbidden();
    $this->delete(route('suggestions.destroy', $suggestion))->assertForbidden();

    expect(Suggestion::withoutGlobalScopes()->find($suggestion->id))->not->toBeNull();
});

test('creating a lead on another user\'s conversation is forbidden even when the owner scope is skipped', function (string $method, string $routeName) {
    $conversation = Conversation::factory()->create(['user_id' => User::factory()->create()->id]);

    $this->{$method}(route($routeName, $conversation))->assertForbidden();

    expect(Lead::withoutGlobalScopes()->count())->toBe(0);
})->with([
    ['get', 'conversations.lead.create'],
    ['post', 'conversations.lead.store'],
]);

test('removing another user\'s company knowledge is forbidden even when the owner scope is skipped', function () {
    $document = CompanyKnowledge::factory()->pdf()->create(['user_id' => User::factory()->create()->id]);

    $this->delete(route('agent.knowledge.documents.destroy', $document))->assertForbidden();

    expect(CompanyKnowledge::withoutGlobalScopes()->find($document->id))->not->toBeNull();
});

test('bulk delete is forbidden when the owner scope is skipped and another user\'s lead is included', function () {
    $ownLead = Lead::factory()->create();
    $otherLead = Lead::factory()->create(['user_id' => User::factory()->create()->id]);
    $globalScopes = Model::getAllGlobalScopes();
    Model::setAllGlobalScopes(Arr::except($globalScopes, [Lead::class]));

    try {
        $this->delete(route('leads.bulk-destroy'), ['ids' => [$ownLead->id, $otherLead->id]])->assertForbidden();

        expect(Lead::query()->count())->toBe(2);
    } finally {
        Model::setAllGlobalScopes($globalScopes);
    }
});
