<?php

use App\Actions\ResolveAgentWaitAction;
use App\Enums\MessageDirection;
use App\Enums\MessageType;
use App\Enums\ResponseMode;
use App\Jobs\ReplyAsAgentJob;
use App\Models\AgentSetting;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Carbon;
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
            ->has('messages.data', 3)
            ->where('messages.data.0.media_label', 'Áudio recebido')
            ->where('messages.data.1.content', 'segunda')
            ->where('messages.data.2.content', 'primeira'));
    });

    test('an open Conversation keeps the list beside it, with its filter', function () {
        $open = Conversation::factory()->create(['last_message_at' => now()]);
        $waiting = Conversation::factory()->create([
            'last_message_at' => now()->subDay(),
            'attention_requested_at' => now(),
            'attention_reason' => 'quer remarcar',
        ]);

        $this->get(route('conversations.show', $open))->assertInertia(fn (Assert $page) => $page
            ->has('conversations.data', 2)
            ->where('conversations.data.0.id', $open->id)
            ->where('filters.attention', false));

        $this->get(route('conversations.show', [$open, 'attention' => 1]))->assertInertia(fn (Assert $page) => $page
            ->has('conversations.data', 1)
            ->where('conversations.data.0.id', $waiting->id)
            ->where('filters.attention', true));
    });

    test('a page past the last shows the last one, so the filter is not empty while a Conversation waits', function () {
        $open = Conversation::factory()->create();
        $waiting = Conversation::factory()->create([
            'attention_requested_at' => now(),
            'attention_reason' => 'quer remarcar',
        ]);

        $pages = [
            route('conversations.index', ['attention' => 1, 'page' => 2]),
            route('conversations.show', [$open, 'attention' => 1, 'page' => 2]),
        ];

        foreach ($pages as $url) {
            $this->get($url)->assertInertia(fn (Assert $page) => $page
                ->has('conversations.data', 1)
                ->where('conversations.data.0.id', $waiting->id)
                ->where('conversations.current_page', 1));
        }
    });

    test('a page past the last of the unread filter shows the last one', function () {
        Conversation::factory()->create();
        $unread = Conversation::factory()->create();
        Message::factory()->for($unread)->create(['direction' => MessageDirection::INBOUND]);

        $this->get(route('conversations.index', ['unread' => 1, 'page' => 2]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('conversations.data', 1)
                ->where('conversations.data.0.id', $unread->id)
                ->where('conversations.data.0.is_unread', true)
                ->where('conversations.current_page', 1));
    });

    test('a long history opens on its latest messages and pages back to the older ones', function () {
        $conversation = Conversation::factory()->create();

        foreach (range(1, 60) as $number) {
            Message::factory()->create([
                'conversation_id' => $conversation->id,
                'content' => "mensagem {$number}",
                'sent_at' => now()->subMinutes(61 - $number),
            ]);
        }

        $latest = $this->get(route('conversations.show', $conversation))->assertInertia(fn (Assert $page) => $page
            ->has('messages.data', 50)
            ->where('messages.data.0.content', 'mensagem 60')
            ->where('messages.data.49.content', 'mensagem 11'));

        // So a reload of the latest page updates messages instead of repeating them.
        expect($latest->viewData('page')['matchPropsOn'])->toContain('messages.data.id');

        $cursor = $latest->viewData('page')['scrollProps']['messages']['nextPage'];

        $this->get(route('conversations.show', [$conversation, 'cursor' => $cursor]))->assertInertia(fn (Assert $page) => $page
            ->has('messages.data', 10)
            ->where('messages.data.0.content', 'mensagem 10')
            ->where('messages.data.9.content', 'mensagem 1'));
    });

    describe('the Agent wait', function () {
        beforeEach(function () {
            $this->setting = AgentSetting::factory()->create(['reply_delay_seconds' => 30]);
            $this->conversation = Conversation::factory()->create(['lead_id' => Lead::factory()->create()->id]);
        });

        test('counts from the latest message of the Lead, restarting with each one', function () {
            $this->freezeTime();
            Message::factory()->create(['conversation_id' => $this->conversation->id, 'created_at' => now()->subSeconds(20)]);
            $latest = Message::factory()->create(['conversation_id' => $this->conversation->id, 'created_at' => now()->subSeconds(5)]);

            $this->get(route('conversations.show', $this->conversation))->assertInertia(fn (Assert $page) => $page
                ->where('agentWait.startedAt', fn (string $value) => Carbon::parse($value)->equalTo($latest->created_at))
                ->where('agentWait.dueAt', fn (string $value) => Carbon::parse($value)->equalTo($latest->created_at->addSeconds(30)))
                ->where('agentWait.serverNow', fn (string $value) => Carbon::parse($value)->timestamp === now()->timestamp));
        });

        test('stays while the Agent writes after the wait, then gives up', function () {
            $this->freezeTime();
            $message = Message::factory()->create(['conversation_id' => $this->conversation->id, 'created_at' => now()->subSeconds(60)]);

            $this->get(route('conversations.show', $this->conversation))
                ->assertInertia(fn (Assert $page) => $page->has('agentWait'));

            $this->travel(ResolveAgentWaitAction::WRITING_GRACE_SECONDS + ReplyAsAgentJob::retryBudgetSeconds() + 1)->seconds();

            $this->get(route('conversations.show', $this->conversation))
                ->assertInertia(fn (Assert $page) => $page->where('agentWait', null));

            expect($message->exists)->toBeTrue();
        });

        test('stays through the retries of a temporary provider failure', function () {
            $this->freezeTime();
            Message::factory()->create(['conversation_id' => $this->conversation->id, 'created_at' => now()->subSeconds(30 + ResolveAgentWaitAction::WRITING_GRACE_SECONDS + 10)]);

            $this->get(route('conversations.show', $this->conversation))
                ->assertInertia(fn (Assert $page) => $page->has('agentWait'));
        });

        test('is gone once the Agent or the User has answered', function () {
            Message::factory()->create(['conversation_id' => $this->conversation->id]);
            Message::factory()->create(['conversation_id' => $this->conversation->id, 'direction' => MessageDirection::OUTBOUND]);

            $this->get(route('conversations.show', $this->conversation))
                ->assertInertia(fn (Assert $page) => $page->where('agentWait', null));
        });

        test('is absent where the Agent will not answer', function (string $reason) {
            Message::factory()->create(['conversation_id' => $this->conversation->id]);

            match ($reason) {
                'no lead' => $this->conversation->update(['lead_id' => null]),
                'manual mode' => $this->conversation->update(['response_mode' => ResponseMode::MANUAL]),
                'attention' => $this->conversation->update(['attention_requested_at' => now(), 'attention_reason' => 'x']),
                'suggestion' => $this->conversation->suggest('rascunho'),
                'not configured' => $this->setting->update(['model' => null]),
            };

            $this->get(route('conversations.show', $this->conversation))
                ->assertInertia(fn (Assert $page) => $page->where('agentWait', null));
        })->with(['no lead', 'manual mode', 'attention', 'suggestion', 'not configured']);
    });

    test('another user\'s Conversation is not found', function () {
        $conversation = Conversation::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->get(route('conversations.show', $conversation))->assertNotFound();
    });
});
