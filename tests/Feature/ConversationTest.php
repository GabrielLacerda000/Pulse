<?php

use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are sent to login', function () {
    $this->get(route('conversations.index'))->assertRedirect(route('login'));
});

describe('as a user', function () {
    beforeEach(function () {
        $this->actingAs(User::factory()->create());
    });

    test('Conversations are listed by latest activity with their Lead and last message', function () {
        $lead = Lead::factory()->create(['company_name' => 'Padaria Central']);
        $older = Conversation::factory()->create(['last_message_at' => now()->subDay()]);
        $newer = Conversation::factory()->create(['lead_id' => $lead->id, 'last_message_at' => now()]);
        Message::factory()->create(['conversation_id' => $newer->id, 'content' => 'antiga', 'sent_at' => now()->subHour()]);
        Message::factory()->create(['conversation_id' => $newer->id, 'content' => 'a última', 'sent_at' => now()]);
        Conversation::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->get(route('conversations.index'))->assertInertia(fn (Assert $page) => $page
            ->component('conversations/Index')
            ->has('conversations.data', 2)
            ->where('conversations.data.0.id', $newer->id)
            ->where('conversations.data.0.lead.company_name', 'Padaria Central')
            ->where('conversations.data.0.latest_message.content', 'a última')
            ->where('conversations.data.1.id', $older->id)
            ->where('conversations.data.1.lead', null));
    });

    test('a Conversation shows its history in the order it was written', function () {
        $conversation = Conversation::factory()->create();
        Message::factory()->create(['conversation_id' => $conversation->id, 'content' => 'segunda', 'sent_at' => now()]);
        Message::factory()->create(['conversation_id' => $conversation->id, 'content' => 'primeira', 'sent_at' => now()->subHour()]);
        Message::factory()->create(['conversation_id' => $conversation->id, 'type' => MessageType::AUDIO, 'content' => null, 'sent_at' => now()->addMinute()]);
        Message::factory()->create();

        $this->get(route('conversations.show', $conversation))->assertInertia(fn (Assert $page) => $page
            ->component('conversations/Show')
            ->where('conversation.id', $conversation->id)
            ->has('messages', 3)
            ->where('messages.0.content', 'primeira')
            ->where('messages.1.content', 'segunda')
            ->where('messages.2.media_label', 'Áudio recebido'));
    });

    test('another user\'s Conversation is not found', function () {
        $conversation = Conversation::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->get(route('conversations.show', $conversation))->assertNotFound();
    });
});
