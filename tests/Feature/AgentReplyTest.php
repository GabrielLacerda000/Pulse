<?php

use App\Ai\Agents\ConversationAgent;
use App\Enums\LeadStatus;
use App\Enums\LostReason;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Enums\ResponseMode;
use App\Exceptions\AgentProviderException;
use App\Jobs\RaiseUnconfirmedReplyAttentionJob;
use App\Jobs\ReplyAsAgentJob;
use App\Jobs\SendCampaignRecipientJob;
use App\Models\AgentSetting;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\CampaignRecipient;
use App\Models\CompanyKnowledge;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\Message;
use App\Models\OptOut;
use App\Models\Suggestion;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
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
        fakeAgentOutcomes();
        reportToAgent(['text' => 'Segue']);
        reportToAgent(['type' => $type, 'text' => null]);

        runAgentJob();

        expect(messagesSentToGateway())->toBe([]);
    })->with(['audio', 'image']);

    test('nothing is sent for the other outcomes', function (string $outcome) {
        fakeAgentOutcomes(['outcome' => $outcome]);
        reportToAgent();

        runAgentJob();

        expect(messagesSentToGateway())->toBe([]);
    })->with(['automated_greeting']);

    test('a provider failure or an unusable answer sends nothing and is logged', function (array $outcome) {
        Log::shouldReceive('channel')->with('events')->andReturn($log = Mockery::spy());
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

/**
 * Makes writing a model fail as a busy SQLite does, with the content bound.
 *
 * @param  class-string<Model>  $model
 */
function lockDatabaseOnCreating(string $model, int $times = PHP_INT_MAX, ?string $direction = null): void
{
    $model::creating(function (Model $record) use (&$times, $direction): void {
        if ($direction !== null && $record->direction->value !== $direction) {
            return;
        }

        if ($times-- > 0) {
            throw new QueryException('sqlite', 'insert into ...', [$record->content], new PDOException('database is locked'));
        }
    });
}

describe('a busy database', function () {
    beforeEach(function () {
        Sleep::fake();
        fakeAgentOutcomes();
    });

    test('a brief lock while recording the Agent\'s reply is retried', function () {
        reportToAgent();
        lockDatabaseOnCreating(Message::class, times: 1, direction: 'outbound');

        runAgentJob();

        expect(Message::query()->where('direction', 'outbound')->sole()->author)->toBe(MessageAuthor::AGENT)
            ->and(attentionReason())->toBeNull();
    });

    test('a reply that cannot be recorded is not sent and asks for the User, without logging its text', function () {
        Log::shouldReceive('channel')->with('events')->andReturn($log = Mockery::spy());
        reportToAgent();
        lockDatabaseOnCreating(Message::class, direction: 'outbound');

        runAgentJob();

        expect(messagesSentToGateway())->toBe([])
            ->and(attentionReason())->toBe('A resposta do Agente não foi enviada pelo WhatsApp.');
        $log->shouldHaveReceived('error')->with('conversation.message.record_failed', Mockery::on(
            fn (array $context): bool => $context['conversation_id'] === theConversation()->id
                && ! str_contains(json_encode($context), 'Entregamos'),
        ));
    });

    test('a draft that cannot be saved raises an Attention request, and the error is not thrown', function () {
        Log::shouldReceive('channel')->with('events')->andReturn($log = Mockery::spy());
        $this->setting->update(['default_response_mode' => ResponseMode::SUGGESTION]);
        reportToAgent();
        lockDatabaseOnCreating(Suggestion::class);

        runAgentJob();

        expect(attentionReason())->toBe('O Agente não conseguiu concluir a resposta.');
        $log->shouldHaveReceived('error')->with('agent.reply.write_failed', Mockery::on(
            fn (array $context): bool => ! str_contains(json_encode($context), 'Entregamos'),
        ));
    });

    test('a job that dies after claiming the messages raises an Attention request', function () {
        reportToAgent();
        theConversation()->update(['agent_handled_message_id' => Message::query()->sole()->id]);

        waitingAgentJobs()[0]->failed(new RuntimeException('timeout'));

        expect(attentionReason())->toBe('O Agente não conseguiu concluir a resposta.')
            ->and(messagesSentToGateway())->toBe([]);
    });

    test('a job that dies after the reply went out raises nothing', function () {
        reportToAgent();
        runAgentJob();

        waitingAgentJobs()[0]->failed(new RuntimeException('timeout'));

        expect(attentionReason())->toBeNull();
    });

    test('a reply by the User that cannot be recorded is not sent and the User is told', function () {
        reportToAgent();
        lockDatabaseOnCreating(Message::class, direction: 'outbound');

        $this->actingAs($this->owner)
            ->post(route('conversations.messages.store', theConversation()), ['content' => 'Eu respondo'])
            ->assertRedirect()
            ->assertSessionHasErrors(['content' => 'Não foi possível enviar a mensagem.']);

        expect(messagesSentToGateway())->toBe([]);
    });
});

/**
 * Every send from here on ends without Pulse learning whether it went out.
 *
 * @return ArrayObject<int, string> What was handed to the gateway.
 */
function loseSendAnswers(): ArrayObject
{
    $handedOver = new ArrayObject;

    Http::swap(new Factory);
    Http::fake(['pulse-wpp.test/messages' => function ($request) use ($handedOver) {
        $handedOver[] = $request['message'];

        return Http::response(['success' => false, 'error' => ['code' => 'MESSAGE_SEND_UNCONFIRMED', 'message' => 'x']], 504);
    }]);

    return $handedOver;
}

const UNCONFIRMED_REASON = 'A resposta do Agente pode não ter sido enviada. Confira no WhatsApp antes de reenviar.';

describe('unconfirmed send', function () {
    test('an unconfirmed Agent reply asks for the User and is not sent again', function () {
        fakeAgentOutcomes([], []);
        $handedOver = loseSendAnswers();
        reportToAgent();

        runAgentJob();
        runAgentJob();

        // Time is left for a report before the User is asked.
        expect(attentionReason())->toBeNull();

        app()->call([Queue::pushed(RaiseUnconfirmedReplyAttentionJob::class)->sole(), 'handle']);

        expect($handedOver->getArrayCopy())->toBe(['Entregamos, sim!'])
            ->and(attentionReason())->toBe(UNCONFIRMED_REASON);
    });

    test('a job that dies while its reply is on the way asks for the User to check it', function () {
        reportToAgent();
        Message::factory()->create(['conversation_id' => theConversation()->id, 'direction' => 'outbound', 'author' => MessageAuthor::AGENT, 'status' => MessageStatus::UNCONFIRMED]);

        waitingAgentJobs()[0]->failed(new RuntimeException('timeout'));

        expect(attentionReason())->toBe(UNCONFIRMED_REASON);
    });

    test('an approved draft whose send is unconfirmed does not come back', function () {
        fakeAgentOutcomes();
        $this->setting->update(['default_response_mode' => ResponseMode::SUGGESTION]);
        reportToAgent();
        runAgentJob();
        loseSendAnswers();

        $this->actingAs($this->owner)
            ->post(route('suggestions.approval.store', Suggestion::query()->sole()), ['content' => 'Entregamos, sim!'])
            ->assertInertiaFlashMissing('toast');

        expect(Suggestion::query()->count())->toBe(0)
            ->and(attentionReason())->toBeNull();
    });

    test('an unconfirmed Opt-out confirmation is not sent again', function () {
        fakeOptOutOutcomes(CONFIRMATION, CONFIRMATION);
        $handedOver = loseSendAnswers();

        askToStop();
        askToStop('Já pedi para parar');

        expect($handedOver->getArrayCopy())->toBe([CONFIRMATION]);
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
        fakeAgentOutcomes([], []);
        reportToAgent(['text' => 'Oi']);

        $this->actingAs($this->owner)
            ->post(route('conversations.messages.store', theConversation()), ['content' => 'Eu respondo']);
        $this->travel(1)->minutes();
        reportToAgent(['text' => 'Obrigado']);
        runAgentJob();

        expect(messagesSentToGateway())->toBe(['Eu respondo']);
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
        fakeAgentOutcomes([], []);
        reportToAgent(['text' => 'Oi']);
        reportToAgent(['direction' => 'outbound', 'text' => 'Respondi do celular']);
        $this->travel(1)->minutes();
        reportToAgent(['text' => 'Obrigado']);

        runAgentJob();

        expect(messagesSentToGateway())->toBe([]);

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
            $messageId = $request['messageId'];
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

    test('an answer written while Pulse was still waiting on the gateway is read', function () {
        fakeAgentOutcomes();
        // WhatsApp stamps the answer before the send's response gets back.
        Http::swap(new Factory);
        Http::fake(['pulse-wpp.test/messages' => function () {
            test()->travel(5)->seconds();

            return Http::response(['success' => true, 'messageId' => 'SENT'.Str::random(12)]);
        }]);
        $campaign = Campaign::factory()->create(['user_id' => $this->owner->id, 'status' => 'running']);
        CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
        $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'lead_id' => $this->lead->id, 'phone' => LEAD_PHONE]);
        $this->freezeSecond();
        $answeredAt = now()->addSecond()->toIso8601ZuluString('millisecond');
        app()->call([new SendCampaignRecipientJob($recipient), 'handle']);

        reportToAgent(['text' => 'Olá! Já te respondemos.', 'timestamp' => $answeredAt]);
        runAgentJob();

        ConversationAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'Olá! Já te respondemos.');
    });

    test('only a known mode can be chosen', function () {
        reportToAgent();

        $this->actingAs($this->owner)
            ->put(route('conversations.response-mode.update', theConversation()), ['response_mode' => 'loud'])
            ->assertSessionHasErrors('response_mode');
    });
});

describe('suggestion mode', function () {
    beforeEach(function () {
        $this->setting->update(['default_response_mode' => ResponseMode::SUGGESTION]);
        $this->actingAs($this->owner);
    });

    function theSuggestion(): Suggestion
    {
        return Suggestion::query()->sole();
    }

    function suggestAReply(string $text = 'Vocês entregam em Maceió?'): Suggestion
    {
        reportToAgent(['text' => $text]);
        runAgentJob();

        return theSuggestion();
    }

    test('the draft waits in the Conversation and nothing is sent', function () {
        fakeAgentOutcomes();

        $suggestion = suggestAReply();

        expect(messagesSentToGateway())->toBe([]);
        $this->get(route('conversations.show', theConversation()))
            ->assertInertia(fn ($page) => $page
                ->where('suggestion.id', $suggestion->id)
                ->where('suggestion.content', 'Entregamos, sim!'));
    });

    test('approving sends the draft as the Agent\'s and the Agent keeps suggesting', function () {
        fakeAgentOutcomes([], ['reply' => 'Até sexta.']);
        $suggestion = suggestAReply();

        $this->post(route('suggestions.approval.store', $suggestion), ['content' => $suggestion->content])
            ->assertRedirect();

        expect(messagesSentToGateway())->toBe(['Entregamos, sim!'])
            ->and(Message::query()->where('direction', 'outbound')->sole()->author)->toBe(MessageAuthor::AGENT)
            ->and(Suggestion::query()->count())->toBe(0);

        $this->travel(1)->minutes();

        expect(suggestAReply('Quando chega?')->content)->toBe('Até sexta.');
    });

    test('an edited draft is what gets sent, without making the Conversation manual', function () {
        fakeAgentOutcomes();
        $suggestion = suggestAReply();

        $this->post(route('suggestions.approval.store', $suggestion), ['content' => 'Entregamos amanhã!']);

        expect(messagesSentToGateway())->toBe(['Entregamos amanhã!']);
        $this->get(route('conversations.show', theConversation()))
            ->assertInertia(fn ($page) => $page
                ->where('responseMode.selected', null)
                ->where('suggestion', null));
    });

    test('a draft cannot be approved empty', function () {
        fakeAgentOutcomes();
        $suggestion = suggestAReply();

        $this->post(route('suggestions.approval.store', $suggestion), ['content' => ' '])
            ->assertSessionHasErrors('content');

        expect(messagesSentToGateway())->toBe([])
            ->and(Suggestion::query()->count())->toBe(1);
    });

    test('discarding sends nothing and the messages are not suggested for again', function () {
        fakeAgentOutcomes([], []);
        $suggestion = suggestAReply('Oi');

        $this->delete(route('suggestions.destroy', $suggestion))->assertRedirect();

        expect(Suggestion::query()->count())->toBe(0)
            ->and(messagesSentToGateway())->toBe([]);

        $this->travel(1)->minutes();
        suggestAReply('Quando chega?');

        ConversationAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'Quando chega?');
    });

    test('a new inbound message discards the draft and the next one answers both', function () {
        fakeAgentOutcomes([], ['reply' => 'Sim, e chega sexta.']);
        suggestAReply('Vocês entregam?');
        $this->travel(1)->minutes();

        reportToAgent(['text' => 'Quando chega?']);

        expect(Suggestion::query()->count())->toBe(0);

        runAgentJob();

        ConversationAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === "Vocês entregam?\nQuando chega?");
        expect(theSuggestion()->content)->toBe('Sim, e chega sexta.')
            ->and(messagesSentToGateway())->toBe([]);
    });

    test('a draft that is gone cannot be approved', function () {
        fakeAgentOutcomes();
        $stale = suggestAReply();
        reportToAgent(['text' => 'Esquece']);

        $this->from(route('dashboard'))
            ->post(route('suggestions.approval.store', $stale), ['content' => $stale->content])
            ->assertRedirect(route('dashboard'))
            ->assertInertiaFlash('toast.type', 'error');

        expect(messagesSentToGateway())->toBe([]);
    });

    test('a reply by the User discards the draft', function (Closure $replyAsUser) {
        fakeAgentOutcomes();
        suggestAReply();

        $replyAsUser();

        expect(Suggestion::query()->count())->toBe(0);
    })->with([
        'from Pulse' => [fn () => test()->post(route('conversations.messages.store', theConversation()), ['content' => 'Eu respondo'])],
        'from the phone' => [fn () => reportToAgent(['direction' => 'outbound', 'text' => 'Respondi do celular'])],
    ]);

    test('a rejected approval is kept as a failed message and the User is told', function () {
        fakeAgentOutcomes();
        $suggestion = suggestAReply();
        Http::swap(new Factory);
        Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => false, 'error' => ['code' => 'MESSAGE_SEND_FAILED', 'message' => 'nope']], 502)]);

        $this->post(route('suggestions.approval.store', $suggestion), ['content' => $suggestion->content])
            ->assertInertiaFlash('toast.type', 'error');

        expect(Message::query()->where('direction', 'outbound')->sole()->status)->toBe(MessageStatus::FAILED);
    });

    test('a rejected approval brings the draft back as the User edited it', function () {
        fakeAgentOutcomes();
        $suggestion = suggestAReply();
        rejectSends();

        $this->post(route('suggestions.approval.store', $suggestion), ['content' => 'Entregamos amanhã.']);

        expect(theSuggestion()->content)->toBe('Entregamos amanhã.')
            ->and(theSuggestion()->previous_handled_message_id)->toBe($suggestion->previous_handled_message_id);
    });

    test('a draft the Lead has since outdated is not brought back', function () {
        fakeAgentOutcomes();
        $suggestion = suggestAReply();
        Http::swap(new Factory);
        Http::fake(['pulse-wpp.test/messages' => function () {
            reportToAgent(['text' => 'Esquece, outra pergunta']);

            return Http::response(['success' => false, 'error' => ['code' => 'MESSAGE_SEND_FAILED', 'message' => 'x']], 502);
        }]);

        $this->post(route('suggestions.approval.store', $suggestion), ['content' => $suggestion->content]);

        expect(Suggestion::query()->count())->toBe(0);
    });

    test('pending drafts appear on the dashboard, only the User\'s own', function () {
        fakeAgentOutcomes();
        $suggestion = suggestAReply();
        Suggestion::factory()->create([
            'conversation_id' => Conversation::factory()->create(['user_id' => User::factory()->create()->id])->id,
        ]);

        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->has('suggestions.data', 1)
            ->where('suggestions.data.0.id', $suggestion->id)
            ->where('suggestions.data.0.content', 'Entregamos, sim!')
            ->where('suggestions.data.0.conversation.id', $suggestion->conversation_id)
            ->where('suggestions.data.0.conversation.lead.company_name', $this->lead->company_name));
    });
});

/**
 * The reason the Conversation page shows, or null when it does not need the User.
 */
function attentionReason(): ?string
{
    $reason = null;

    test()->actingAs(test()->owner)
        ->get(route('conversations.show', theConversation()))
        ->assertInertia(function ($page) use (&$reason) {
            $reason = $page->toArray()['props']['conversation']['attention_request']['reason'] ?? null;
        });

    return $reason;
}

function rejectSends(): void
{
    Http::swap(new Factory);
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => false, 'error' => ['code' => 'MESSAGE_SEND_FAILED', 'message' => 'x']], 502)]);
}

describe('Attention request raised by the Agent', function () {
    test('the reason is kept and the Lead is told a person will continue', function () {
        fakeAgentOutcomes(['outcome' => 'needs_attention', 'reply' => 'Uma pessoa vai continuar.', 'reason' => 'Quer negociar o preço']);
        reportToAgent();

        runAgentJob();

        expect(messagesSentToGateway())->toBe(['Uma pessoa vai continuar.'])
            ->and(attentionReason())->toBe('Quer negociar o preço');
    });

    test('the Lead is told and a reason is shown even when the Agent leaves them blank', function () {
        fakeAgentOutcomes(['outcome' => 'needs_attention', 'reply' => '', 'reason' => '']);
        reportToAgent();

        runAgentJob();

        expect(messagesSentToGateway())->toBe(['Vou chamar uma pessoa para continuar o seu atendimento.'])
            ->and(attentionReason())->toBe('O Agente pediu a sua ajuda.');
    });

    test('the Agent stops while the request is open', function () {
        fakeAgentOutcomes(['outcome' => 'needs_attention', 'reply' => 'Já chamo alguém.'], []);
        reportToAgent();
        runAgentJob();

        $this->travel(1)->minutes();
        reportToAgent(['text' => 'Oi?']);
        runAgentJob();

        expect(messagesSentToGateway())->toBe(['Já chamo alguém.']);
    });

    test('a handover message the gateway rejects keeps the request as it was raised', function () {
        fakeAgentOutcomes(['outcome' => 'needs_attention', 'reason' => 'Quer negociar o preço']);
        rejectSends();
        Log::shouldReceive('channel')->with('events')->andReturn($events = Mockery::spy());
        reportToAgent();

        runAgentJob();

        expect(attentionReason())->toBe('Quer negociar o preço');
        $events->shouldHaveReceived('info')->withArgs(fn (string $event): bool => $event === 'agent.attention.requested')->once();
    });

    test('a reply the gateway rejects asks for the User', function () {
        fakeAgentOutcomes();
        rejectSends();
        reportToAgent();

        runAgentJob();

        expect(Message::query()->where('direction', 'outbound')->sole()->status)->toBe(MessageStatus::FAILED)
            ->and(attentionReason())->toBe('A resposta do Agente não foi enviada pelo WhatsApp.');
    });

    test('a reply by the User answers the request', function (string $from) {
        fakeAgentOutcomes(['outcome' => 'needs_attention', 'reason' => 'Pediu uma pessoa']);
        reportToAgent();
        runAgentJob();

        if ($from === 'pulse') {
            $this->actingAs($this->owner)
                ->post(route('conversations.messages.store', theConversation()), ['content' => 'Sou eu']);
        } else {
            reportToAgent(['direction' => 'outbound', 'text' => 'Sou eu']);
        }

        expect(attentionReason())->toBeNull();
    })->with(['pulse', 'phone']);

    test('a rejected reply by the User does not', function () {
        fakeAgentOutcomes(['outcome' => 'needs_attention', 'reason' => 'Pediu uma pessoa']);
        reportToAgent();
        runAgentJob();
        Http::swap(new Factory);
        Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => false, 'error' => ['code' => 'MESSAGE_SEND_FAILED', 'message' => 'x']], 502)]);

        $this->actingAs($this->owner)
            ->post(route('conversations.messages.store', theConversation()), ['content' => 'Sou eu']);

        expect(attentionReason())->toBe('Pediu uma pessoa');
    });

    test('the echo of the handover message arriving first, as typed on the phone, does not either', function () {
        fakeAgentOutcomes(['outcome' => 'needs_attention', 'reason' => 'Pediu uma pessoa']);
        Http::swap(new Factory);
        Http::fake(['pulse-wpp.test/messages' => function ($request) {
            reportToAgent(['messageId' => $request['messageId'], 'direction' => 'outbound', 'text' => $request['message']]);

            return Http::response(['success' => true, 'messageId' => $request['messageId']]);
        }]);
        reportToAgent();

        runAgentJob();

        expect(attentionReason())->toBe('Pediu uma pessoa');
    });
});

describe('transient provider failures', function () {
    /**
     * Rate limits the first prompts, then answers with the outcomes.
     *
     * @param  array<string, string>  ...$outcomes
     */
    function failTransientlyThen(int $failures, array ...$outcomes): void
    {
        $prompts = 0;

        ConversationAgent::fake(function () use (&$prompts, $failures, $outcomes): array {
            if (++$prompts <= $failures) {
                throw new RateLimitedException('429');
            }

            return ['outcome' => 'reply', 'reply' => 'Entregamos, sim!', 'reason' => '', ...($outcomes[$prompts - $failures - 1] ?? [])];
        })->preventStrayPrompts();
    }

    test('only a rate limit, an overload or a connection failure counts as transient', function (Throwable $exception, bool $isTransient) {
        expect(AgentProviderException::fromThrowable($exception)->isTransient)->toBe($isTransient);
    })->with([
        'rate limit' => [fn () => new RateLimitedException('x'), true],
        'overloaded' => [fn () => new ProviderOverloadedException('x'), true],
        'connection' => [fn () => new ProviderConnectionException('x'), true],
        'no credits' => [fn () => new InsufficientCreditsException('x'), false],
        'other' => [fn () => new RuntimeException('x'), false],
    ]);

    test('a failure is transient by its HTTP status', function (int $status, bool $isTransient) {
        $response = Http::fake(['*' => Http::response('{}', $status)])->get('https://provider.test');
        $failure = AgentProviderException::fromThrowable(new RequestException(new Response($response->toPsrResponse())));

        expect($failure->status)->toBe($status)
            ->and($failure->isTransient)->toBe($isTransient);
    })->with([
        'request timeout' => [408, true],
        'internal error' => [500, true],
        'bad gateway' => [502, true],
        'unavailable' => [503, true],
        'gateway timeout' => [504, true],
        'overloaded' => [529, true],
        'bad request' => [400, false],
        'unauthorized' => [401, false],
        'forbidden' => [403, false],
        'not found' => [404, false],
        'unprocessable' => [422, false],
    ]);

    test('a 429 for lack of quota is permanent, and a plain 429 is transient', function (string $body, bool $isTransient) {
        $response = Http::fake(['*' => Http::response($body, 429)])->get('https://provider.test')->toPsrResponse();
        $request = new RequestException(new Response($response));
        $exception = RateLimitedException::forProvider('openai', 429, $request);

        $failure = AgentProviderException::fromThrowable($exception);

        expect($failure->isTransient)->toBe($isTransient)
            ->and($failure->getMessage())->toBe($isTransient
                ? 'O provedor limitou as requisições. Tente novamente em instantes.'
                : 'A conta no provedor está sem créditos.');
    })->with([
        'openai quota' => ['{"error":{"code":"insufficient_quota","message":"You exceeded your current quota, please check your plan and billing details."}}', false],
        'credit balance' => ['{"error":{"message":"Your credit balance is too low to access the API."}}', false],
        'plain rate limit' => ['{"error":{"code":"rate_limit_exceeded","message":"Rate limit reached for requests per min."}}', true],
        'empty body' => ['', true],
    ]);

    test('a rate limit reschedules the reply with no Attention request', function () {
        failTransientlyThen(1);
        reportToAgent();

        runAgentJob();

        $retry = collect(waitingAgentJobs())->last();

        expect(waitingAgentJobs())->toHaveCount(2)
            ->and($retry->attempt)->toBe(2)
            ->and($retry->delay)->toBeBetween(12, 18)
            ->and(attentionReason())->toBeNull()
            ->and(messagesSentToGateway())->toBe([]);
    });

    test('the retry answers the Lead', function () {
        failTransientlyThen(1, []);
        reportToAgent();

        runAgentJob();
        runAgentJob();

        expect(messagesSentToGateway())->toBe(['Entregamos, sim!'])
            ->and(attentionReason())->toBeNull();
    });

    test('the delays grow, and after the last attempt the Conversation asks for the User', function () {
        failTransientlyThen(4);
        reportToAgent();

        foreach ([[12, 18], [48, 72], [144, 216]] as [$shortest, $longest]) {
            runAgentJob();

            expect(collect(waitingAgentJobs())->last()->delay)->toBeBetween($shortest, $longest)
                ->and(attentionReason())->toBeNull();
        }

        runAgentJob();

        expect(waitingAgentJobs())->toHaveCount(4)
            ->and(messagesSentToGateway())->toBe([])
            ->and(attentionReason())->toBe('A IA não conseguiu responder. O provedor limitou as requisições. Tente novamente em instantes.');
    });

    test('retries of failures that happened together do not all come back together', function () {
        failTransientlyThen(40);
        reportToAgent();
        $job = waitingAgentJobs()[0];

        foreach (range(1, 40) as $ignored) {
            runAgentJob($job);
        }

        $delays = collect(waitingAgentJobs())->skip(1)->map(fn (ReplyAsAgentJob $retry): int => $retry->delay);

        expect($delays->unique()->count())->toBeGreaterThan(1)
            ->and($delays->every(fn (int $delay): bool => $delay >= 12 && $delay <= 18))->toBeTrue();
    });

    test('a permanent failure asks for the User right away', function () {
        fakeAgentOutcomes(['outcome' => 'move_to_won']);
        reportToAgent();

        runAgentJob();

        expect(waitingAgentJobs())->toHaveCount(1)
            ->and(attentionReason())->toStartWith('A IA não conseguiu responder.');
    });

    test('a missing configuration asks for the User right away', function () {
        $this->setting->delete();
        reportToAgent();

        runAgentJob();

        expect(waitingAgentJobs())->toHaveCount(1)
            ->and(attentionReason())->toBe('O Agente não está configurado: salve o provedor, o modelo e a chave.');
    });

    test('a failure after a send is never retried', function () {
        fakeAgentOutcomes();
        rejectSends();
        reportToAgent();

        runAgentJob();

        expect(waitingAgentJobs())->toHaveCount(1)
            ->and(attentionReason())->toBe('A resposta do Agente não foi enviada pelo WhatsApp.');
    });

    test('the wait of a retry does not count as a stalled queue, up to its own backoff', function (int $attempt, int $longestBackoff) {
        fakeAgentOutcomes();
        reportToAgent();
        $message = Message::query()->latest('id')->firstOrFail();

        // 15s of reply delay and 10 minutes of queue budget, plus the backoff already waited.
        $this->travel(15 + 600 + $longestBackoff - 5)->seconds();
        runAgentJob(new ReplyAsAgentJob(theConversation()->id, $message->id, attempt: $attempt));

        expect(messagesSentToGateway())->toBe(['Entregamos, sim!'])
            ->and(attentionReason())->toBeNull();
    })->with([
        'second attempt' => [2, 18],
        'third attempt' => [3, 18 + 72],
        'fourth attempt' => [4, 18 + 72 + 216],
    ]);

    test('past that budget the message has waited too long', function (int $attempt, int $longestBackoff) {
        fakeAgentOutcomes();
        reportToAgent();
        $message = Message::query()->latest('id')->firstOrFail();

        $this->travel(15 + 600 + $longestBackoff + 5)->seconds();
        runAgentJob(new ReplyAsAgentJob(theConversation()->id, $message->id, attempt: $attempt));

        expect(messagesSentToGateway())->toBe([])
            ->and(attentionReason())->toBe('Uma mensagem do Lead esperou tempo demais para ser respondida.');
    })->with([
        'second attempt' => [2, 18],
        'third attempt' => [3, 18 + 72],
        'fourth attempt' => [4, 18 + 72 + 216],
    ]);

    test('a newer inbound message supersedes the pending retry', function () {
        failTransientlyThen(1, []);
        reportToAgent();
        runAgentJob();

        $retry = collect(waitingAgentJobs())->last();

        reportToAgent(['text' => 'E o prazo?']);
        runAgentJob($retry);

        expect(messagesSentToGateway())->toBe([])
            ->and(attentionReason())->toBeNull();
    });

    test('a newer message arriving during the failed call needs no retry of the old one', function () {
        ConversationAgent::fake(function () {
            reportToAgent(['text' => 'E o prazo?']);

            throw new RateLimitedException('429');
        })->preventStrayPrompts();
        reportToAgent();

        runAgentJob(waitingAgentJobs()[0]);

        expect(waitingAgentJobs())->toHaveCount(2)
            ->and(attentionReason())->toBeNull();
    });

    test('where the Agent does not answer, a failed detection is not retried', function () {
        $this->setting->update(['default_response_mode' => ResponseMode::MANUAL]);
        failTransientlyThen(1);
        reportToAgent();

        runAgentJob();

        expect(waitingAgentJobs())->toHaveCount(1)
            ->and(attentionReason())->toBeNull();
    });

    test('the provider log tells a detection from a reply, to sum what each costs', function (ResponseMode $mode, string $purpose) {
        $this->setting->update(['default_response_mode' => $mode]);
        Log::shouldReceive('channel')->with('events')->andReturn($log = Mockery::spy());
        fakeAgentOutcomes(['outcome' => 'automated_greeting']);
        reportToAgent();

        runAgentJob();

        $log->shouldHaveReceived('info')->withArgs(
            fn (string $event, array $context): bool => $event === 'agent.provider.request_completed' && $context['purpose'] === $purpose,
        )->once();
    })->with([
        'the Agent answers' => [ResponseMode::AUTOMATIC, 'reply'],
        'the Agent does not answer' => [ResponseMode::MANUAL, 'detection'],
    ]);
});

describe('Attention request raised by Pulse, sending nothing', function () {
    test('for media the Agent cannot read', function (string $type, string $reason) {
        reportToAgent(['type' => $type, 'text' => null]);

        runAgentJob();

        ConversationAgent::assertNeverPrompted();
        expect(messagesSentToGateway())->toBe([])
            ->and(attentionReason())->toBe($reason);
    })->with([
        ['audio', 'O Lead enviou um áudio.'],
        ['image', 'O Lead enviou uma imagem.'],
        ['other', 'O Lead enviou um anexo sem texto.'],
    ]);

    test('when the AI call fails', function () {
        fakeAgentOutcomes(['outcome' => 'move_to_won']);
        reportToAgent();

        runAgentJob();

        expect(messagesSentToGateway())->toBe([])
            ->and(attentionReason())->toBe('A IA não conseguiu responder. O provedor não respondeu no formato esperado.');
    });

    test('when there is no key', function () {
        $this->setting->delete();
        reportToAgent();

        runAgentJob();

        expect(messagesSentToGateway())->toBe([])
            ->and(attentionReason())->toBe('O Agente não está configurado: salve o provedor, o modelo e a chave.');
    });

    test('after 10 replies within an hour', function () {
        fakeAgentOutcomes(...array_fill(0, 12, []));

        foreach (range(1, 11) as $ignored) {
            $this->travel(1)->minutes();
            reportToAgent();
            runAgentJob();
        }

        expect(messagesSentToGateway())->toHaveCount(10)
            ->and(attentionReason())->toBe('O Agente respondeu 10 vezes nesta conversa em menos de 1 hora.');
    });

    test('replies older than an hour do not count towards the limit', function () {
        fakeAgentOutcomes(...array_fill(0, 11, []));

        foreach (range(1, 11) as $ignored) {
            $this->travel(7)->minutes();
            reportToAgent();
            runAgentJob();
        }

        expect(messagesSentToGateway())->toHaveCount(11)
            ->and(attentionReason())->toBeNull();
    });

    test('for a message delivered more than 1 hour late', function () {
        fakeAgentOutcomes();
        reportToAgent(['timestamp' => now()->subMinutes(61)->toIso8601ZuluString('millisecond')]);

        runAgentJob();

        expect(messagesSentToGateway())->toBe([])
            ->and(attentionReason())->toBe('Uma mensagem do Lead chegou com mais de 1 hora de atraso.');
    });

    test('also when the late message is older than what Pulse sent in the meantime', function () {
        $conversation = Conversation::factory()->create(['user_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'phone' => LEAD_PHONE]);
        Message::factory()->create(['conversation_id' => $conversation->id, 'direction' => 'outbound', 'author' => MessageAuthor::CAMPAIGN, 'sent_at' => now()->subHour()]);
        reportToAgent(['timestamp' => now()->subHours(2)->toIso8601ZuluString('millisecond')]);

        runAgentJob();

        expect(attentionReason())->toBe('Uma mensagem do Lead chegou com mais de 1 hora de atraso.');
    });

    test('for a message that waited too long in the queue', function () {
        fakeAgentOutcomes();
        reportToAgent();

        $this->travel(8)->hours();
        runAgentJob();

        expect(messagesSentToGateway())->toBe([])
            ->and(attentionReason())->toBe('Uma mensagem do Lead esperou tempo demais para ser respondida.');
    });

    test('for a message that waited too long, though the Lead wrote again since', function () {
        fakeAgentOutcomes([], []);
        reportToAgent();

        $this->travel(8)->hours();
        reportToAgent(['text' => '??']);
        [$overdue, $latest] = waitingAgentJobs();
        runAgentJob($overdue);
        runAgentJob($latest);

        expect(messagesSentToGateway())->toBe([])
            ->and(attentionReason())->toBe('Uma mensagem do Lead esperou tempo demais para ser respondida.');
    });

    test('not for a late job whose message the User already answered', function () {
        fakeAgentOutcomes();
        reportToAgent();
        $this->travel(1)->minutes();
        $this->actingAs($this->owner)
            ->post(route('conversations.messages.store', theConversation()), ['content' => 'Entregamos!']);
        $this->put(route('conversations.response-mode.update', theConversation()), ['response_mode' => null]);

        $this->travel(8)->hours();
        reportToAgent(['text' => 'E amanhã?']);
        [$overdue, $latest] = waitingAgentJobs();
        runAgentJob($overdue);
        runAgentJob($latest);

        expect(messagesSentToGateway())->toBe(['Entregamos!', 'Entregamos, sim!'])
            ->and(attentionReason())->toBeNull();
    });

    test('the reply delay is not counted as waiting in the queue', function (int $seconds, int $sent) {
        $this->freezeSecond();
        fakeAgentOutcomes();
        $this->setting->update(['reply_delay_seconds' => 300]);
        reportToAgent();

        $this->travel($seconds)->seconds();
        runAgentJob();

        expect(messagesSentToGateway())->toHaveCount($sent)
            ->and(attentionReason() === null)->toBe($sent === 1);
    })->with([
        '10 minutes past the delay' => [900, 1],
        'longer than that' => [901, 0],
    ]);

    test('not for an old message the User already answered', function () {
        reportToAgent();
        $this->travel(1)->minutes();
        reportToAgent(['direction' => 'outbound', 'text' => 'Entregamos!']);
        $this->actingAs($this->owner)
            ->put(route('conversations.response-mode.update', theConversation()), ['response_mode' => null]);

        $this->travel(8)->hours();
        runAgentJob();

        expect(attentionReason())->toBeNull();
    });

    test('a message delivered less than an hour late is answered', function () {
        fakeAgentOutcomes();
        reportToAgent(['timestamp' => now()->subMinutes(59)->toIso8601ZuluString('millisecond')]);

        runAgentJob();

        expect(messagesSentToGateway())->toHaveCount(1)
            ->and(attentionReason())->toBeNull();
    });

    test('not in a Conversation the User answers or one without a Lead', function (string $case) {
        $case === 'no Lead'
            ? $this->lead->delete()
            : $this->setting->update(['default_response_mode' => ResponseMode::MANUAL]);
        reportToAgent(['type' => 'audio', 'text' => null]);

        runAgentJob();

        expect(attentionReason())->toBeNull();
    })->with(['manual mode', 'no Lead']);

    test('the request is logged without what was said', function () {
        Log::shouldReceive('channel')->with('events')->andReturn($log = Mockery::spy());
        reportToAgent(['type' => 'audio', 'text' => null]);

        runAgentJob();

        $log->shouldHaveReceived('info')->with('agent.attention.requested', [
            'user_id' => $this->owner->id,
            'conversation_id' => theConversation()->id,
            'trigger' => 'audio',
        ]);
    });
});

describe('resolving an Attention request', function () {
    test('asking for a person turns the Conversation manual', function () {
        fakeAgentOutcomes();
        reportToAgent(['type' => 'audio', 'text' => null]);
        runAgentJob();

        expect(theConversation()->selectedResponseMode())->toBe(ResponseMode::MANUAL);
    });

    test('marking it resolved keeps the Conversation manual, so the Agent stays out', function () {
        fakeAgentOutcomes();
        reportToAgent(['type' => 'audio', 'text' => null]);
        runAgentJob();

        $this->actingAs($this->owner);
        $this->delete(route('conversations.attention.destroy', theConversation()))->assertRedirect();

        expect(attentionReason())->toBeNull()
            ->and(theConversation()->selectedResponseMode())->toBe(ResponseMode::MANUAL);

        $this->travel(1)->minutes();
        reportToAgent(['text' => 'E o prazo?']);
        runAgentJob();

        // Still read for what it detects, but nothing goes to the Lead.
        expect(messagesSentToGateway())->toBe([]);
    });

    test('handing the Conversation back lets the Agent answer again, leaving what the User already saw', function () {
        fakeAgentOutcomes();
        reportToAgent(['type' => 'audio', 'text' => null]);
        runAgentJob();

        $this->actingAs($this->owner);
        $this->put(route('conversations.response-mode.update', theConversation()), ['response_mode' => 'automatic']);

        expect(attentionReason())->toBeNull();

        $this->travel(1)->minutes();
        reportToAgent(['text' => 'E o prazo?']);
        runAgentJob();

        ConversationAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'E o prazo?');
        expect(messagesSentToGateway())->toHaveCount(1);
    });
});

describe('Attention requests in suggestion mode', function () {
    beforeEach(function () {
        $this->setting->update(['default_response_mode' => ResponseMode::SUGGESTION]);
        $this->actingAs($this->owner);
    });

    function askForAPerson(): Suggestion
    {
        reportToAgent(['text' => 'Quero falar com alguém']);
        runAgentJob();

        return theSuggestion();
    }

    test('the handover text is only a draft', function () {
        fakeAgentOutcomes(['outcome' => 'needs_attention', 'reply' => 'Uma pessoa vai continuar.', 'reason' => 'Pediu uma pessoa']);

        $suggestion = askForAPerson();

        expect($suggestion->content)->toBe('Uma pessoa vai continuar.')
            ->and(messagesSentToGateway())->toBe([])
            ->and(attentionReason())->toBe('Pediu uma pessoa');
    });

    test('approving the handover draft sends it and keeps the request open', function () {
        fakeAgentOutcomes(['outcome' => 'needs_attention', 'reply' => 'Uma pessoa vai continuar.', 'reason' => 'Pediu uma pessoa']);
        $suggestion = askForAPerson();

        $this->post(route('suggestions.approval.store', $suggestion), ['content' => $suggestion->content])
            ->assertRedirect();

        expect(messagesSentToGateway())->toBe(['Uma pessoa vai continuar.'])
            ->and(attentionReason())->toBe('Pediu uma pessoa');
    });

    test('a new inbound message discards the draft and no other is made while the request is open', function () {
        fakeAgentOutcomes(['outcome' => 'needs_attention', 'reason' => 'Pediu uma pessoa']);
        askForAPerson();
        $this->travel(1)->minutes();

        reportToAgent(['text' => 'Oi?']);
        runAgentJob();

        expect(Suggestion::query()->count())->toBe(0)
            ->and(messagesSentToGateway())->toBe([])
            ->and(attentionReason())->toBe('Pediu uma pessoa');
    });

    test('a request raised by Pulse discards a pending draft and sends nothing', function () {
        reportToAgent(['type' => 'audio', 'text' => null]);
        Suggestion::factory()->create(['conversation_id' => theConversation()->id]);

        runAgentJob();

        expect(Suggestion::query()->count())->toBe(0)
            ->and(messagesSentToGateway())->toBe([])
            ->and(attentionReason())->toBe('O Lead enviou um áudio.');
    });

    test('a draft left pending after resolving does not bring back what the User already saw', function () {
        fakeAgentOutcomes(['outcome' => 'needs_attention', 'reason' => 'Pediu uma pessoa'], []);
        askForAPerson();
        $this->delete(route('conversations.attention.destroy', theConversation()))->assertRedirect();
        // Resolving leaves the Conversation manual: hand it back to the default.
        $this->put(route('conversations.response-mode.update', theConversation()), ['response_mode' => null])->assertRedirect();
        $this->travel(1)->minutes();

        reportToAgent(['text' => 'E o prazo?']);
        runAgentJob();

        ConversationAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'E o prazo?');
        expect(theSuggestion()->content)->toBe('Entregamos, sim!');
    });
});

/**
 * Monday 2026-12-07, with the Lead just messaged for the first time, which puts
 * it in the Cadence.
 */
function startCadence(): void
{
    test()->travelTo('2026-12-07 15:00:00');
    firstContact();
}

function firstContact(): void
{
    $campaign = Campaign::factory()->create(['user_id' => test()->owner->id, 'status' => 'running']);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'lead_id' => test()->lead->id, 'phone' => LEAD_PHONE]);

    app()->call([new SendCampaignRecipientJob($recipient), 'handle']);

    Auth::logout();
    test()->travel(1)->minutes();
}

/**
 * Where the Lead stands, as its page shows it.
 *
 * @return array{lead: string, cadence: string|null, next: string|null}
 */
function leadStanding(): array
{
    $standing = [];

    test()->actingAs(test()->owner)
        ->get(route('leads.show', test()->lead))
        ->assertInertia(function ($page) use (&$standing) {
            $props = $page->toArray()['props'];
            $standing = [
                'lead' => $props['lead']['status'],
                'cadence' => $props['cadence']['status'],
                'next' => $props['cadence']['next_follow_up_on'],
            ];
        });

    Auth::logout();

    return $standing;
}

function receiveGreeting(string $text = 'Agradecemos o contato, retornaremos em breve.'): void
{
    reportToAgent(['text' => $text]);
    runAgentJob();
}

const FOLLOWING = ['lead' => 'contacted', 'cadence' => 'active', 'next' => '2026-12-09'];

const ANSWERED = ['lead' => 'conversation', 'cadence' => 'replied', 'next' => null];

describe('automated greeting', function () {
    beforeEach(fn () => startCadence());

    test('the Agent stays silent and the Cadence continues, in any Response mode', function (ResponseMode $mode) {
        $this->setting->update(['default_response_mode' => $mode]);
        fakeAgentOutcomes(['outcome' => 'automated_greeting', 'reply' => '']);

        receiveGreeting();

        expect(leadStanding())->toBe(FOLLOWING)
            ->and(messagesSentToGateway())->toHaveCount(1)
            ->and(Suggestion::query()->count())->toBe(0);
    })->with(ResponseMode::cases());

    test('also while an Attention request is open', function () {
        fakeAgentOutcomes(['outcome' => 'automated_greeting']);
        reportToAgent(['text' => 'Retornaremos em breve.']);
        theConversation()->requestAttention('Pediu uma pessoa');

        runAgentJob();

        expect(leadStanding())->toBe(FOLLOWING)
            ->and(attentionReason())->toBe('Pediu uma pessoa');
    });

    test('a greeting split into several messages is taken as one, and so is a later one', function () {
        fakeAgentOutcomes(['outcome' => 'automated_greeting'], ['outcome' => 'automated_greeting']);
        reportToAgent(['text' => 'Olá!']);
        receiveGreeting('Digite 1 para vendas.');

        expect(leadStanding())->toBe(FOLLOWING);

        $this->travel(1)->minutes();
        receiveGreeting('Estamos fora do horário.');

        expect(leadStanding())->toBe(FOLLOWING);
    });

    test('a greeting after a real reply changes nothing', function () {
        fakeAgentOutcomes([], ['outcome' => 'automated_greeting']);
        reportToAgent();
        runAgentJob();
        $this->travel(1)->minutes();

        receiveGreeting();

        expect(leadStanding())->toBe(ANSWERED);
    });

    test('a real reply after the greeting ends the Cadence', function () {
        fakeAgentOutcomes(['outcome' => 'automated_greeting'], []);
        receiveGreeting();
        $this->travel(1)->minutes();

        reportToAgent(['text' => 'Oi, sou o João. Quanto custa?']);
        runAgentJob();

        expect(leadStanding())->toBe(ANSWERED);
        ConversationAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'Oi, sou o João. Quanto custa?');
    });

    test('a Lead the User put back after a reply also continues', function () {
        fakeAgentOutcomes([], ['outcome' => 'automated_greeting']);
        reportToAgent();
        runAgentJob();
        $this->actingAs($this->owner)->post(route('leads.cadence.store', $this->lead))->assertRedirect();
        Auth::logout();
        $this->travel(1)->minutes();

        receiveGreeting();

        expect(leadStanding()['cadence'])->toBe('active');
    });

    test('without a configured provider any reply ends the Cadence', function (ResponseMode $mode) {
        $this->setting->update(['model' => null, 'default_response_mode' => $mode]);
        ConversationAgent::fake()->preventStrayPrompts();

        receiveGreeting();

        ConversationAgent::assertNeverPrompted();
        expect(leadStanding())->toBe(ANSWERED);
    })->with(ResponseMode::cases());

    test('a manual Conversation gets neither a reply nor an Attention request', function (array $outcome) {
        $this->setting->update(['default_response_mode' => ResponseMode::MANUAL]);
        fakeAgentOutcomes($outcome);
        reportToAgent();

        runAgentJob();

        expect(messagesSentToGateway())->toHaveCount(1)
            ->and(Suggestion::query()->count())->toBe(0)
            ->and(attentionReason())->toBeNull()
            ->and(leadStanding())->toBe(ANSWERED);
    })->with([
        'reply' => [[]],
        'needs attention' => [['outcome' => 'needs_attention', 'reason' => 'Pediu uma pessoa']],
        'provider failure' => [['outcome' => 'move_to_won']],
    ]);

    test('a greeting does not count as a reply for stalled Conversations', function () {
        fakeAgentOutcomes(['outcome' => 'automated_greeting']);
        receiveGreeting();
        $this->travel(4)->days();

        $this->actingAs($this->owner)
            ->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->has('stalledConversations.data', 0));
    });

    test('a greeting classified before the first message is recorded does not keep the Lead out', function () {
        Conversation::query()->delete();
        LeadCadence::query()->delete();
        CampaignRecipient::query()->delete();
        $this->lead->refresh()->update(['status' => LeadStatus::NEW]);
        fakeAgentOutcomes(['outcome' => 'automated_greeting']);
        receiveGreeting();

        firstContact();

        expect(leadStanding()['cadence'])->toBe('active');
    });
});

/**
 * @return Collection<int, Message>
 */
function inboundMessages(): Collection
{
    return Message::query()->where('direction', 'inbound')->orderBy('id')->get();
}

/**
 * The User says whether a message is an automated greeting.
 */
function classifyByHand(Message $message, bool $isGreeting, ?int $conversationId = null): TestResponse
{
    $route = route(
        'conversations.messages.automated-greeting.'.($isGreeting ? 'update' : 'destroy'),
        [$conversationId ?? $message->conversation_id, $message],
    );

    $response = test()->actingAs(test()->owner)->{$isGreeting ? 'put' : 'delete'}($route);

    Auth::logout();

    return $response;
}

describe('correcting the classification by hand', function () {
    beforeEach(fn () => startCadence());

    test('a greeting that was a person ends the Cadence', function () {
        fakeAgentOutcomes(['outcome' => 'automated_greeting']);
        receiveGreeting();

        classifyByHand(inboundMessages()->sole(), false)->assertRedirect();

        expect(leadStanding())->toBe(ANSWERED)
            ->and(inboundMessages()->sole()->is_automated_greeting)->toBeFalse();
    });

    test('a reply that was a greeting puts the Lead back and drops the draft', function () {
        $this->setting->update(['default_response_mode' => ResponseMode::SUGGESTION]);
        fakeAgentOutcomes();
        receiveGreeting();

        classifyByHand(inboundMessages()->sole(), true)->assertRedirect();

        expect(leadStanding())->toBe(FOLLOWING)
            ->and(inboundMessages()->sole()->is_automated_greeting)->toBeTrue()
            ->and(Suggestion::query()->count())->toBe(0);
    });

    test('the Lead stays answered while any of its messages is a reply', function () {
        $this->setting->delete();
        reportToAgent(['text' => 'Olá!']);
        reportToAgent(['text' => 'Digite 1 para vendas.']);
        [$first, $second] = inboundMessages()->all();

        classifyByHand($first, true);

        expect(leadStanding())->toBe(ANSWERED);

        classifyByHand($second, true);

        expect(leadStanding())->toBe(FOLLOWING);

        classifyByHand($second, false);
        classifyByHand($first, false);
        classifyByHand($second, true);

        expect(leadStanding())->toBe(ANSWERED);
    });

    test('a Lead already won stays out', function () {
        $this->setting->delete();
        reportToAgent();
        $this->lead->refresh()->update(['status' => LeadStatus::WON]);

        classifyByHand(inboundMessages()->sole(), true);

        expect(leadStanding())->toMatchArray(['lead' => 'won', 'cadence' => 'replied']);
    });

    test('only what the Lead sent, in that Conversation, can be classified', function () {
        reportToAgent();
        $sent = Message::query()->where('direction', 'outbound')->sole();
        $other = Conversation::factory()->create(['user_id' => $this->owner->id]);

        classifyByHand($sent, true)->assertNotFound();
        classifyByHand(inboundMessages()->sole(), true, $other->id)->assertNotFound();

        expect(Message::query()->where('is_automated_greeting', true)->count())->toBe(0);
    });
});

const CONFIRMATION = 'Combinado, não vamos mais enviar mensagens.';

function askToStop(string $text = 'Não me mandem mais mensagens'): void
{
    test()->travel(1)->minutes();
    reportToAgent(['text' => $text]);
    runAgentJob();
}

/**
 * @param  string  ...$replies  The confirmation the Agent writes, one per prompt.
 */
function fakeOptOutOutcomes(string ...$replies): void
{
    fakeAgentOutcomes(...array_map(
        fn (string $reply): array => ['outcome' => 'opt_out_request', 'reply' => $reply],
        $replies === [] ? [CONFIRMATION] : $replies,
    ));
}

function isOptedOut(): bool
{
    return OptOut::withoutGlobalScopes()->where('user_id', test()->owner->id)->exists();
}

describe('Opt-out request', function () {
    test('in automatic mode the Lead gets one confirmation and moves to lost', function () {
        fakeOptOutOutcomes(CONFIRMATION, CONFIRMATION);

        askToStop();
        askToStop('Já pedi para parar');

        expect(messagesSentToGateway())->toBe([CONFIRMATION])
            ->and(OptOut::withoutGlobalScopes()->sole()->phone)->toBe(LEAD_PHONE)
            ->and($this->lead->fresh()->status)->toBe(LeadStatus::LOST)
            ->and($this->lead->fresh()->lost_reason)->toBe(LostReason::OPT_OUT)
            ->and(attentionReason())->toBeNull();
    });

    test('a confirmation is written when the Agent leaves it blank', function () {
        fakeOptOutOutcomes('');

        askToStop();

        expect(messagesSentToGateway())->toBe(['Tudo bem, não vamos mais enviar mensagens para este número.']);
    });

    test('in suggestion mode the confirmation is only a draft, sent once when approved', function () {
        $this->setting->update(['default_response_mode' => ResponseMode::SUGGESTION]);
        fakeOptOutOutcomes(CONFIRMATION, CONFIRMATION);

        askToStop();

        expect(messagesSentToGateway())->toBe([])
            ->and(isOptedOut())->toBeTrue();

        $this->actingAs($this->owner)
            ->post(route('suggestions.approval.store', Suggestion::query()->sole()), ['content' => CONFIRMATION]);
        Auth::logout();
        askToStop('Pararam?');

        expect(messagesSentToGateway())->toBe([CONFIRMATION])
            ->and(Suggestion::query()->count())->toBe(0);
    });

    test('a draft superseded before approval is made again', function () {
        $this->setting->update(['default_response_mode' => ResponseMode::SUGGESTION]);
        fakeOptOutOutcomes(CONFIRMATION, CONFIRMATION);

        askToStop();
        askToStop('Por favor');

        expect(Suggestion::query()->sole()->content)->toBe(CONFIRMATION);
    });

    test('it is recorded without sending anything where the Agent does not answer', function (string $case) {
        if ($case === 'manual mode') {
            $this->setting->update(['default_response_mode' => ResponseMode::MANUAL]);
        }
        fakeOptOutOutcomes();
        reportToAgent(['text' => 'Parem de me mandar mensagem']);

        if ($case === 'open Attention request') {
            theConversation()->requestAttention('Pediu uma pessoa');
        }

        runAgentJob();

        expect(isOptedOut())->toBeTrue()
            ->and($this->lead->fresh()->status)->toBe(LeadStatus::LOST)
            ->and(messagesSentToGateway())->toBe([])
            ->and(Suggestion::query()->count())->toBe(0);
    })->with(['manual mode', 'open Attention request']);

    test('a confirmation the gateway rejects can be sent again', function () {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['pulse-wpp.test/messages' => Http::sequence()
            ->push(['success' => false, 'error' => ['code' => 'MESSAGE_SEND_FAILED', 'message' => 'x']], 502)
            ->push(['success' => true, 'messageId' => 'SENT2'])]);
        fakeOptOutOutcomes(CONFIRMATION, CONFIRMATION);

        askToStop();
        expect(attentionReason())->toBe('A resposta do Agente não foi enviada pelo WhatsApp.');
        $this->put(route('conversations.response-mode.update', theConversation()), ['response_mode' => 'automatic']);
        $this->travel(1)->minutes();
        askToStop();

        expect(messagesSentToGateway())->toHaveCount(2);
    });

    test('Leads sharing the number, written with or without the ninth digit, are all lost', function () {
        $other = Lead::factory()->create(['user_id' => $this->owner->id, 'phone' => '(82) 9999-8888', 'status' => LeadStatus::CONTACTED]);
        $stranger = Lead::factory()->create(['user_id' => User::factory()->create()->id, 'phone' => LEAD_PHONE]);
        fakeOptOutOutcomes();

        askToStop();

        expect($other->fresh()->status)->toBe(LeadStatus::LOST)
            ->and($this->lead->fresh()->status)->toBe(LeadStatus::LOST)
            ->and($stranger->fresh()->status)->toBe(LeadStatus::NEW);
    });

    test('without a configured provider nothing is detected', function () {
        $this->setting->delete();

        askToStop();

        expect(isOptedOut())->toBeFalse();
    });

    test('an opted-out number gets no reply or draft: the User is asked for instead', function (ResponseMode $mode, string $outcome) {
        $this->setting->update(['default_response_mode' => $mode]);
        fakeAgentOutcomes(['outcome' => $outcome, 'reply' => 'Claro!', 'reason' => 'Quer um orçamento.']);
        OptOut::factory()->create(['user_id' => $this->owner->id, 'phone' => LEAD_PHONE]);

        reportToAgent();
        runAgentJob();

        expect(messagesSentToGateway())->toBe([])
            ->and(Suggestion::query()->count())->toBe(0)
            ->and(attentionReason())->not->toBeNull();
    })->with([ResponseMode::AUTOMATIC, ResponseMode::SUGGESTION])->with(['reply', 'needs_attention']);

    test('after the confirmation, what the Lead writes next is for the User', function () {
        fakeAgentOutcomes(['outcome' => 'opt_out_request', 'reply' => CONFIRMATION], []);

        askToStop();
        askToStop('Mas quanto custa?');

        expect(messagesSentToGateway())->toBe([CONFIRMATION])
            ->and(attentionReason())->toBe('Este número pediu para não receber mensagens (opt-out). O Agente não responde.');
    });

    test('marking the Opt-out drops the Agent\'s pending draft', function () {
        $this->setting->update(['default_response_mode' => ResponseMode::SUGGESTION]);
        fakeAgentOutcomes();
        reportToAgent();
        runAgentJob();

        $this->actingAs($this->owner)->post(route('leads.opt-out.store', $this->lead));

        expect(Suggestion::query()->count())->toBe(0);
    });
});

describe('detection where Pulse raises the Attention request itself', function () {
    test('an Opt-out in a late message is recorded and nothing is sent', function () {
        fakeOptOutOutcomes();
        reportToAgent(['text' => 'Parem', 'timestamp' => now()->subHours(2)->toIso8601ZuluString('millisecond')]);

        runAgentJob();

        expect(isOptedOut())->toBeTrue()
            ->and(messagesSentToGateway())->toBe([])
            ->and(attentionReason())->toBe('Uma mensagem do Lead chegou com mais de 1 hora de atraso.');
    });

    test('also when the late message is older than what Pulse sent in the meantime', function () {
        fakeOptOutOutcomes();
        $conversation = Conversation::factory()->create(['user_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'phone' => LEAD_PHONE]);
        Message::factory()->create(['conversation_id' => $conversation->id, 'direction' => 'outbound', 'author' => MessageAuthor::CAMPAIGN, 'sent_at' => now()->subHour()]);
        reportToAgent(['text' => 'Parem', 'timestamp' => now()->subHours(2)->toIso8601ZuluString('millisecond')]);

        runAgentJob();

        expect(isOptedOut())->toBeTrue();
        ConversationAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'Parem');
    });

    test('an Opt-out in a media caption is recorded', function (string $type, string $reason) {
        fakeOptOutOutcomes();
        reportToAgent(['type' => $type, 'text' => 'Não quero mais']);

        runAgentJob();

        expect(isOptedOut())->toBeTrue()
            ->and(messagesSentToGateway())->toBe([])
            ->and(attentionReason())->toBe($reason);
    })->with([
        ['image', 'O Lead enviou uma imagem.'],
        ['audio', 'O Lead enviou um áudio.'],
    ]);

    test('an Opt-out after the loop limit is recorded', function () {
        fakeAgentOutcomes(...[...array_fill(0, 10, []), ['outcome' => 'opt_out_request', 'reply' => CONFIRMATION]]);

        foreach (range(1, 11) as $ignored) {
            $this->travel(1)->minutes();
            reportToAgent();
            runAgentJob();
        }

        expect(isOptedOut())->toBeTrue()
            ->and(messagesSentToGateway())->toHaveCount(10)
            ->and(attentionReason())->toBe('O Agente respondeu 10 vezes nesta conversa em menos de 1 hora.');
    });

    test('a greeting in a media caption spares the Cadence', function () {
        startCadence();
        fakeAgentOutcomes(['outcome' => 'automated_greeting', 'reply' => '']);
        reportToAgent(['type' => 'image', 'text' => 'Agradecemos o contato.']);

        runAgentJob();

        expect(leadStanding())->toBe(FOLLOWING)
            ->and(attentionReason())->toBe('O Lead enviou uma imagem.');
    });

    test('a failing AI call leaves the Attention request as it was', function () {
        fakeAgentOutcomes(['outcome' => 'move_to_won']);
        reportToAgent(['type' => 'image', 'text' => 'Segue a foto']);

        runAgentJob();

        expect(attentionReason())->toBe('O Lead enviou uma imagem.')
            ->and(isOptedOut())->toBeFalse();
    });

    test('an Opt-out the User answered from the phone meanwhile is still recorded', function () {
        fakeOptOutOutcomes();
        reportToAgent(['text' => 'Parem']);
        $this->travel(5)->seconds();
        reportToAgent(['direction' => 'outbound', 'text' => 'Ok']);

        runAgentJob();

        expect(isOptedOut())->toBeTrue()
            ->and(messagesSentToGateway())->toBe([]);
    });
});
