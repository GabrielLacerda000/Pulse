<?php

use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

test('saving a new Lead links the Conversation with its number', function (string $conversationPhone, string $leadPhone) {
    $conversation = Conversation::factory()->create(['phone' => $conversationPhone]);

    $this->post(route('leads.store'), ['company_name' => 'Padaria Central', 'phone' => $leadPhone]);

    expect($conversation->fresh()->lead_id)->toBe(Lead::query()->sole()->id);
})->with([
    'same number' => ['5581988887777', '(81) 98888-7777'],
    'the Conversation lacks the ninth digit' => ['558188887777', '(81) 98888-7777'],
    'the Lead lacks the ninth digit' => ['5581988887777', '(81) 8888-7777'],
]);

test('changing a Lead\'s phone links the Conversation with the new number', function () {
    $lead = Lead::factory()->create(['phone' => '(81) 97777-6666']);
    $conversation = Conversation::factory()->create(['phone' => '5581988887777']);

    $this->put(route('leads.update', $lead), ['company_name' => $lead->company_name, 'phone' => '(81) 98888-7777', 'phone_correction' => true]);

    expect($conversation->fresh()->lead_id)->toBe($lead->id);
});

test('among Leads sharing a number the Conversation stays with the one already messaged', function () {
    $messaged = Lead::factory()->create(['phone' => '(81) 98888-7777']);
    $conversation = Conversation::factory()->create(['phone' => '5581988887777', 'lead_id' => $messaged->id]);
    Message::factory()->create(['conversation_id' => $conversation->id, 'lead_id' => $messaged->id, 'status' => MessageStatus::SENT]);

    $this->post(route('leads.store'), ['company_name' => 'Homônima', 'phone' => '(81) 98888-7777']);

    expect(Lead::query()->count())->toBe(2)
        ->and($conversation->fresh()->lead_id)->toBe($messaged->id);
});

test('another user\'s Conversation is not linked', function () {
    $conversation = Conversation::factory()->create([
        'phone' => '5581988887777',
        'user_id' => User::factory()->create()->id,
    ]);

    $this->post(route('leads.store'), ['company_name' => 'Padaria Central', 'phone' => '(81) 98888-7777']);

    expect(Conversation::query()->withoutGlobalScopes()->find($conversation->id)->lead_id)->toBeNull();
});
