<?php

use App\Ai\Agents\ConversationAgent;
use App\Enums\LeadStatus;
use App\Enums\MessageAuthor;
use App\Enums\ResponseMode;
use App\Jobs\ReplyAsAgentJob;
use App\Jobs\SendCampaignRecipientJob;
use App\Models\AgentSetting;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\CampaignRecipient;
use App\Models\CompanyKnowledge;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Ai\Prompts\AgentPrompt;

const LEAD_PHONE = '5582999998888';

/**
 * Delivers one message event to the webhook, as pulse-wpp would.
 *
 * @param  array<string, mixed>  $overrides
 */
function reportToAgent(array $overrides = []): void
{
    $body = json_encode([
        'eventId' => (string) Str::uuid(),
        'messageId' => '3EB0'.Str::upper(Str::random(16)),
        'phone' => LEAD_PHONE,
        'direction' => 'inbound',
        'origin' => 'phone',
        'type' => 'text',
        'text' => 'Vocês entregam em Maceió?',
        'timestamp' => now()->toIso8601ZuluString('millisecond'),
        ...$overrides,
    ], JSON_THROW_ON_ERROR);

    test()->call('POST', '/webhooks/pulse-wpp', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PULSE_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, 'testing-webhook-secret'),
    ], content: $body)->assertNoContent();
}

/**
 * What the Agent will answer, one entry per prompt.
 *
 * @param  array<string, string>  ...$outcomes
 */
function fakeAgentOutcomes(array ...$outcomes): void
{
    ConversationAgent::fake(array_map(
        fn (array $outcome): array => ['outcome' => 'reply', 'reply' => 'Entregamos, sim!', 'reason' => '', ...$outcome],
        $outcomes === [] ? [[]] : $outcomes,
    ))->preventStrayPrompts();
}

/**
 * @return array<int, ReplyAsAgentJob>
 */
function waitingAgentJobs(): array
{
    return Queue::pushed(ReplyAsAgentJob::class)->all();
}

function runAgentJob(?ReplyAsAgentJob $job = null): void
{
    $jobs = waitingAgentJobs();

    app()->call([$job ?? end($jobs), 'handle']);
}

/**
 * @return array<int, string>
 */
function messagesSentToGateway(): array
{
    return Http::recorded(fn ($request) => str_ends_with($request->url(), '/messages'))
        ->map(fn (array $record): string => $record[0]['message'])
        ->all();
}

function theConversation(): Conversation
{
    return Conversation::withoutGlobalScopes()->sole();
}

beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
    Http::fake(['pulse-wpp.test/messages' => fn () => Http::response(['success' => true, 'messageId' => 'SENT'.Str::random(12)])]);

    $this->owner = User::factory()->create();
    $this->setting = AgentSetting::factory()->create(['user_id' => $this->owner->id]);
    $this->lead = Lead::factory()->create(['user_id' => $this->owner->id, 'phone' => LEAD_PHONE, 'status' => LeadStatus::NEW]);

    config()->set('services.pulse_wpp.webhook_secret', 'testing-webhook-secret');
    config()->set('services.pulse_wpp.owner_id', $this->owner->id);
});

describe('debounce', function () {
    test('an inbound message queues the Agent for 15 seconds later without prompting it in the request', function () {
        reportToAgent();

        expect(waitingAgentJobs())->toHaveCount(1)
            ->and(waitingAgentJobs()[0]->delay)->toBe(15)
            ->and(messagesSentToGateway())->toBe([]);

        ConversationAgent::assertNeverPrompted();
    });

    test('the wait is configurable', function () {
        $this->setting->update(['reply_delay_seconds' => 40]);

        reportToAgent();

        expect(waitingAgentJobs()[0]->delay)->toBe(40);
    });

    test('only the job for the last message answers, and it answers everything at once', function () {
        fakeAgentOutcomes();

        reportToAgent(['text' => 'Oi']);
        $this->travel(5)->seconds();
        reportToAgent(['text' => 'Vocês entregam?']);

        [$first, $second] = waitingAgentJobs();
        runAgentJob($first);

        ConversationAgent::assertNeverPrompted();

        runAgentJob($second);

        ConversationAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === "Oi\nVocês entregam?");
        expect(messagesSentToGateway())->toBe(['Entregamos, sim!']);
    });

    test('a message that arrives while the Agent is thinking drops that answer', function () {
        reportToAgent(['text' => 'Oi']);

        ConversationAgent::fake(function () {
            reportToAgent(['text' => 'Mais uma coisa']);

            return ['outcome' => 'reply', 'reply' => 'Olá!', 'reason' => ''];
        })->preventStrayPrompts();

        runAgentJob(waitingAgentJobs()[0]);

        expect(messagesSentToGateway())->toBe([]);
    });

    test('running the same job twice sends one reply', function () {
        fakeAgentOutcomes([], []);
        reportToAgent();

        runAgentJob();
        runAgentJob();

        expect(messagesSentToGateway())->toHaveCount(1);
    });
});

describe('reply', function () {
    test('the reply is sent and recorded as the Agent\'s, using the User\'s provider and model', function () {
        fakeAgentOutcomes();
        reportToAgent();

        runAgentJob();

        $reply = Message::query()->where('direction', 'outbound')->sole();

        expect($reply->author)->toBe(MessageAuthor::AGENT)
            ->and($reply->content)->toBe('Entregamos, sim!');
        ConversationAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->model === 'test-model'
            && $prompt->provider->name() === 'agent-user-'.$this->owner->id);
    });

    test('the context is Pulse\'s own messages and the instructions carry the Company knowledge and Agent settings', function () {
        fakeAgentOutcomes();
        $this->setting->update(['name' => 'Bia', 'tone' => 'Cordial', 'instructions' => 'Nunca prometa prazos.']);
        CompanyKnowledge::factory()->create(['user_id' => $this->owner->id, 'content' => 'Entregamos em toda Alagoas.']);
        $conversation = Conversation::factory()->create(['user_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'phone' => LEAD_PHONE]);
        Message::factory()->create(['conversation_id' => $conversation->id, 'direction' => 'outbound', 'author' => MessageAuthor::CAMPAIGN, 'content' => 'Conheça nossa loja', 'sent_at' => now()->subHour()]);
        Message::factory()->create(['conversation_id' => $conversation->id, 'direction' => 'outbound', 'status' => 'failed', 'content' => 'Nunca chegou', 'sent_at' => now()->subHour()]);

        reportToAgent();
        runAgentJob();

        ConversationAgent::assertPrompted(function (AgentPrompt $prompt): bool {
            $instructions = (string) $prompt->agent->instructions();
            $history = collect($prompt->agent->messages())->map(fn ($message) => [$message->role->value, $message->content])->all();

            return str_contains($instructions, 'Bia')
                && str_contains($instructions, 'Cordial')
                && str_contains($instructions, 'Nunca prometa prazos.')
                && str_contains($instructions, 'Entregamos em toda Alagoas.')
                && str_contains($instructions, 'virtual assistant')
                && $history === [['assistant', 'Conheça nossa loja']];
        });
    });

    test('the pipeline stage is left as the Lead\'s own reply put it', function () {
        fakeAgentOutcomes();
        reportToAgent();
        $this->lead->refresh()->update(['status' => LeadStatus::NEW]);

        runAgentJob();

        expect(messagesSentToGateway())->toHaveCount(1)
            ->and($this->lead->refresh()->status)->toBe(LeadStatus::NEW);
    });

    test('a Conversation without a Lead is never answered', function () {
        $this->lead->delete();
        reportToAgent();

        runAgentJob();

        ConversationAgent::assertNeverPrompted();
        expect(messagesSentToGateway())->toBe([]);
    });

    test('audio and image messages are not answered', function (string $type) {
        reportToAgent(['text' => 'Segue']);
        reportToAgent(['type' => $type, 'text' => null]);

        runAgentJob();

        ConversationAgent::assertNeverPrompted();
        expect(messagesSentToGateway())->toBe([]);
    })->with(['audio', 'image']);

    test('nothing is sent for the other outcomes', function (string $outcome) {
        fakeAgentOutcomes(['outcome' => $outcome]);
        reportToAgent();

        runAgentJob();

        expect(messagesSentToGateway())->toBe([]);
    })->with(['needs_attention', 'automated_greeting', 'opt_out_request']);

    test('a provider failure or an unusable answer sends nothing and is logged', function (array $outcome) {
        Log::shouldReceive('channel')->with('campaigns')->andReturn($log = Mockery::spy());
        fakeAgentOutcomes($outcome);
        reportToAgent();

        runAgentJob();

        expect(messagesSentToGateway())->toBe([]);
        $log->shouldHaveReceived('warning')->with('agent.reply.failed', Mockery::on(
            fn (array $context): bool => $context['conversation_id'] === theConversation()->id,
        ));
    })->with([
        'unknown outcome' => [['outcome' => 'move_to_won']],
        'empty reply' => [['reply' => '  ']],
    ]);

    test('without a configured provider nothing is prompted or sent', function () {
        $this->setting->delete();
        reportToAgent();

        runAgentJob();

        ConversationAgent::assertNeverPrompted();
        expect(messagesSentToGateway())->toBe([]);
    });
});

describe('response mode', function () {
    test('the default mode applies unless the Conversation overrides it', function (ResponseMode $default, ?ResponseMode $override, int $replies) {
        fakeAgentOutcomes();
        $this->setting->update(['default_response_mode' => $default]);
        reportToAgent();
        theConversation()->update(['response_mode' => $override]);

        runAgentJob();

        expect(messagesSentToGateway())->toHaveCount($replies);
    })->with([
        'automatic default' => [ResponseMode::AUTOMATIC, null, 1],
        'suggestion default' => [ResponseMode::SUGGESTION, null, 0],
        'manual default' => [ResponseMode::MANUAL, null, 0],
        'overridden to automatic' => [ResponseMode::MANUAL, ResponseMode::AUTOMATIC, 1],
        'overridden to suggestion' => [ResponseMode::AUTOMATIC, ResponseMode::SUGGESTION, 0],
        'overridden to manual' => [ResponseMode::AUTOMATIC, ResponseMode::MANUAL, 0],
    ]);

    test('a reply from Pulse makes the Conversation manual until handed back', function () {
        fakeAgentOutcomes();
        reportToAgent(['text' => 'Oi']);

        $this->actingAs($this->owner)
            ->post(route('conversations.messages.store', theConversation()), ['content' => 'Eu respondo']);
        $this->travel(1)->minutes();
        reportToAgent(['text' => 'Obrigado']);
        runAgentJob();

        ConversationAgent::assertNeverPrompted();
        $this->get(route('conversations.show', theConversation()))
            ->assertInertia(fn ($page) => $page->where('responseMode.selected', 'manual'));

        $this->put(route('conversations.response-mode.update', theConversation()), ['response_mode' => null])
            ->assertRedirect();
        $this->travel(1)->minutes();
        reportToAgent(['text' => 'Ainda aí?']);
        runAgentJob();

        expect(messagesSentToGateway())->toBe(['Eu respondo', 'Entregamos, sim!']);
    });

    test('a reply typed on the phone makes the Conversation manual until handed back', function () {
        fakeAgentOutcomes();
        reportToAgent(['text' => 'Oi']);
        reportToAgent(['direction' => 'outbound', 'text' => 'Respondi do celular']);
        $this->travel(1)->minutes();
        reportToAgent(['text' => 'Obrigado']);

        runAgentJob();

        ConversationAgent::assertNeverPrompted();

        $this->actingAs($this->owner)
            ->put(route('conversations.response-mode.update', theConversation()), ['response_mode' => 'automatic']);
        runAgentJob();

        expect(messagesSentToGateway())->toBe(['Entregamos, sim!']);
    });

    test('a phone reply while the Agent is thinking drops its answer', function () {
        reportToAgent();

        ConversationAgent::fake(function () {
            reportToAgent(['direction' => 'outbound', 'text' => 'Deixa comigo']);

            return ['outcome' => 'reply', 'reply' => 'Olá!', 'reason' => ''];
        })->preventStrayPrompts();

        runAgentJob();

        expect(messagesSentToGateway())->toBe([]);
    });

    test('the echo of the Agent\'s own message does not, even arriving before the send response', function (string $origin) {
        fakeAgentOutcomes([], []);
        // Replaces the fake from beforeEach, to report the echo mid-send.
        Http::swap(new Factory);
        Http::fake(['pulse-wpp.test/messages' => function ($request) use ($origin) {
            $messageId = 'ECHO'.Str::random(12);
            reportToAgent(['messageId' => $messageId, 'direction' => 'outbound', 'origin' => $origin, 'text' => $request['message']]);

            return Http::response(['success' => true, 'messageId' => $messageId]);
        }]);

        reportToAgent(['text' => 'Oi']);
        runAgentJob();
        $this->travel(1)->minutes();
        reportToAgent(['text' => 'E o preço?']);
        runAgentJob();

        expect(messagesSentToGateway())->toHaveCount(2);
    })->with(['gatewayApi', 'phone']);

    test('a Campaign send does not', function () {
        fakeAgentOutcomes();
        $campaign = Campaign::factory()->create(['user_id' => $this->owner->id, 'status' => 'running']);
        CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
        $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'lead_id' => $this->lead->id, 'phone' => LEAD_PHONE]);
        app()->call([new SendCampaignRecipientJob($recipient), 'handle']);

        $this->travel(1)->minutes();
        reportToAgent();
        runAgentJob();

        expect(messagesSentToGateway())->toHaveCount(2);
    });

    test('only a known mode can be chosen', function () {
        reportToAgent();

        $this->actingAs($this->owner)
            ->put(route('conversations.response-mode.update', theConversation()), ['response_mode' => 'loud'])
            ->assertSessionHasErrors('response_mode');
    });
});
