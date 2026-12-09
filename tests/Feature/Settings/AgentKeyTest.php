<?php

use App\Ai\Agents\ConnectionTestAgent;
use App\Enums\AiProvider;
use App\Models\AgentSetting;
use App\Models\User;
use App\Services\AgentProvider;
use App\Services\PublicUrlGuard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Ai;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Prompts\AgentPrompt;

beforeEach(function () {
    Http::preventStrayRequests();

    $this->user = User::factory()->create();
});

test('guests cannot test the key', function () {
    $this->post(route('agent.test'))->assertRedirect(route('login'));
});

test('the stored key is tested against the chosen provider and model', function () {
    AgentSetting::factory()->for($this->user)->create(['model' => 'my-model', 'api_key' => 'sk-secret-123']);

    ConnectionTestAgent::fake(['ok'])->preventStrayPrompts();

    $this->actingAs($this->user)
        ->from(route('agent.edit'))
        ->post(route('agent.test'))
        ->assertRedirect(route('agent.edit'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Chave válida: o provedor respondeu.']);

    ConnectionTestAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->provider->driver() === 'anthropic'
        && $prompt->provider->providerCredentials()['key'] === 'sk-secret-123'
        && $prompt->model === 'my-model');

    expect(config('ai.providers'))->not->toHaveKey('agent-user-'.$this->user->id);
});

test('a successful request logs its provider, duration and token usage, nothing sensitive', function () {
    AgentSetting::factory()->for($this->user)->create(['api_key' => 'sk-secret-123']);

    ConnectionTestAgent::fake(['resposta secreta do provedor'])->preventStrayPrompts();

    $logger = Mockery::spy();
    Log::shouldReceive('channel')->with('events')->andReturn($logger);

    $this->actingAs($this->user)->post(route('agent.test'));

    $logger->shouldHaveReceived('info')->once()->withArgs(
        fn (string $event, array $context): bool => $event === 'agent.provider.request_completed'
            && $context['user_id'] === $this->user->id
            && $context['provider'] === 'anthropic'
            && is_int($context['duration_ms'])
            && $context['duration_ms'] >= 0
            && is_int($context['prompt_tokens'])
            && is_int($context['completion_tokens'])
            && ! str_contains(json_encode($context), 'sk-secret-123')
            && ! str_contains(json_encode($context), 'ping')
            && ! str_contains(json_encode($context), 'resposta secreta'),
    );
});

test('a failure to log the success is not reported as a provider failure', function () {
    AgentSetting::factory()->for($this->user)->create();

    ConnectionTestAgent::fake(['ok'])->preventStrayPrompts();

    $logger = Mockery::spy();
    $logger->shouldReceive('info')->andThrow(new RuntimeException('disk full'));
    Log::shouldReceive('channel')->with('events')->andReturn($logger);

    expect(fn () => app(AgentProvider::class)->run(
        $this->user->agentSetting,
        fn (string $provider, string $model) => (new ConnectionTestAgent)->prompt('ping', provider: $provider, model: $model),
    ))->toThrow(RuntimeException::class, 'disk full');

    $logger->shouldNotHaveReceived('warning');
});

test('each test uses the key currently stored', function () {
    $setting = AgentSetting::factory()->for($this->user)->create(['api_key' => 'sk-first']);
    $keys = [];

    ConnectionTestAgent::fake(function (string $prompt, $attachments, $provider) use (&$keys): string {
        $keys[] = $provider->providerCredentials()['key'];

        return 'ok';
    });

    $this->actingAs($this->user)->post(route('agent.test'));

    $setting->forceFill(['api_key' => 'sk-second'])->save();
    $this->user->unsetRelation('agentSetting');

    $this->post(route('agent.test'));

    expect($keys)->toBe(['sk-first', 'sk-second']);
});

test('the page offers the test only once the saved settings are complete', function () {
    $this->actingAs($this->user)
        ->get(route('agent.edit'))
        ->assertInertia(fn ($page) => $page->where('canTest', false));

    AgentSetting::factory()->for($this->user)->create();

    $this->get(route('agent.edit'))->assertInertia(fn ($page) => $page->where('canTest', true));
});

test('without a provider, model or key nothing is called', function (array $attributes) {
    AgentSetting::factory()->for($this->user)->create($attributes);

    ConnectionTestAgent::fake()->preventStrayPrompts();

    $this->actingAs($this->user)
        ->post(route('agent.test'))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Salve o provedor, o modelo e a chave antes de testar.']);

    ConnectionTestAgent::assertNeverPrompted();
})->with([
    'no provider' => [['provider' => null]],
    'no model' => [['model' => null]],
    'no key' => [['api_key' => null]],
    'azure without an endpoint' => [['provider' => AiProvider::AZURE, 'base_url' => null]],
    'bedrock without a region' => [['provider' => AiProvider::BEDROCK, 'region' => null]],
]);

test('a user who never saved settings is told to do so', function () {
    $this->actingAs($this->user)
        ->post(route('agent.test'))
        ->assertInertiaFlash('toast.type', 'error');

    $this->assertDatabaseCount('agent_settings', 0);
});

test('a rejected key is reported without the key reaching the page or the logs', function (int $status, string $message) {
    AgentSetting::factory()->for($this->user)->create(['api_key' => 'sk-secret-123']);

    Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'invalid x-api-key sk-secret-123']], $status)]);

    $logger = Mockery::spy();
    Log::shouldReceive('channel')->with('events')->andReturn($logger);
    Log::shouldReceive('error', 'warning', 'log')->never();

    $this->actingAs($this->user)
        ->post(route('agent.test'))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => $message]);

    $logger->shouldHaveReceived('warning')->once()->withArgs(
        fn (string $event, array $context): bool => $event === 'agent.provider.request_failed'
            && $context['user_id'] === $this->user->id
            && $context['provider'] === 'anthropic'
            && $context['status'] === $status
            && ! str_contains(json_encode($context), 'sk-secret-123'),
    );
})->with([
    'unauthorized' => [401, 'O provedor recusou a chave de API.'],
    'forbidden' => [403, 'O provedor recusou a chave de API.'],
    'unknown model' => [404, 'Modelo ou endereço não encontrado no provedor.'],
    'bad request' => [400, 'O provedor recusou a requisição. Confira o modelo e a chave.'],
    'rate limited' => [429, 'O provedor limitou as requisições. Tente novamente em instantes.'],
    'no credits' => [402, 'A conta no provedor está sem créditos.'],
    'unavailable' => [503, 'O provedor está indisponível. Tente novamente em instantes.'],
]);

test('an unreachable provider is reported', function () {
    AgentSetting::factory()->for($this->user)->create();

    Http::fake(fn () => throw new ConnectionException('cURL error 28'));

    $this->actingAs($this->user)
        ->post(route('agent.test'))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Não foi possível conectar ao provedor.']);
});

test('testing the key is rate limited', function () {
    AgentSetting::factory()->for($this->user)->create();
    ConnectionTestAgent::fake(fn (): string => 'ok');

    $this->actingAs($this->user);

    foreach (range(1, 6) as $attempt) {
        $this->post(route('agent.test'))->assertRedirect();
    }

    $this->post(route('agent.test'))->assertTooManyRequests();
});

test('the providers offered are exactly the ones the AI SDK can generate text with', function () {
    $textCapable = collect(Lab::cases())
        ->filter(fn (Lab $lab): bool => Ai::instance($lab->value) instanceof TextProvider)
        ->map(fn (Lab $lab): string => $lab->value)
        ->sort()
        ->values()
        ->all();

    expect(collect(AiProvider::cases())->map->value->sort()->values()->all())->toBe($textCapable);
});

describe('providers that need more than a key', function () {
    beforeEach(function () {
        $this->app->instance(PublicUrlGuard::class, new PublicUrlGuard(fn (string $host): array => match ($host) {
            'llm.example.com', 'acme.openai.azure.com', 'other.example.com' => ['93.184.216.34'],
            'internal.example.com' => ['93.184.216.34', '10.0.0.5'],
            default => [],
        }));
    });

    function saveAgent(array $attributes): TestResponse
    {
        return test()->put(route('agent.update'), [
            'model' => 'test-model',
            'default_response_mode' => 'automatic',
            ...$attributes,
        ]);
    }

    test('an OpenAI-compatible endpoint is called at its URL with the key', function () {
        $this->actingAs($this->user);

        saveAgent(['provider' => 'openai-compatible', 'base_url' => 'https://llm.example.com/v1', 'api_key' => 'sk-compatible'])
            ->assertSessionHasNoErrors();

        $options = [];

        Http::fake(function (Request $request, array $sent) use (&$options) {
            $options = $sent;

            return Http::response([
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'ok'], 'finish_reason' => 'stop']],
            ]);
        });

        $this->post(route('agent.test'))->assertInertiaFlash('toast.type', 'success');

        expect($options['allow_redirects'])->toBeFalse()
            ->and($options['curl'][CURLOPT_RESOLVE])->toBe(['llm.example.com:443:93.184.216.34']);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://llm.example.com/v1/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer sk-compatible')
            && $request['model'] === 'test-model');
    });

    test('Azure is called at the resource endpoint with the key', function () {
        $this->actingAs($this->user);

        saveAgent(['provider' => 'azure', 'base_url' => 'https://acme.openai.azure.com', 'api_key' => 'sk-azure'])
            ->assertSessionHasNoErrors();

        Http::fake(['acme.openai.azure.com/*' => Http::response([], 401)]);

        $this->post(route('agent.test'))->assertInertiaFlash('toast.message', 'O provedor recusou a chave de API.');

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://acme.openai.azure.com/openai/v1/')
            && $request->hasHeader('api-key', 'sk-azure'));
    });

    test('a redirect from the endpoint is not a successful test', function () {
        AgentSetting::factory()->for($this->user)->create(['provider' => 'openai-compatible', 'base_url' => 'https://llm.example.com/v1']);

        Http::fake(['llm.example.com/*' => Http::response('', 302, ['Location' => 'http://127.0.0.1/'])]);

        $this->actingAs($this->user)
            ->post(route('agent.test'))
            ->assertInertiaFlash('toast.type', 'error');

        Http::assertSentCount(1);
    });

    test('Bedrock uses the saved region and key, never the server credentials', function () {
        $this->actingAs($this->user);

        saveAgent(['provider' => 'bedrock', 'region' => 'sa-east-1', 'api_key' => 'bedrock-key'])->assertSessionHasNoErrors();

        ConnectionTestAgent::fake(['ok']);

        $this->post(route('agent.test'))->assertInertiaFlash('toast.type', 'success');

        ConnectionTestAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->provider->providerCredentials() === ['key' => 'bedrock-key']
            && $prompt->provider->additionalConfiguration()['region'] === 'sa-east-1'
            && $prompt->provider->additionalConfiguration()['use_default_credential_provider'] === false);
    });

    test('a URL that could reach the server or its network is rejected', function (string $url) {
        $this->actingAs($this->user);

        saveAgent(['provider' => 'openai-compatible', 'base_url' => $url])->assertSessionHasErrors('base_url');

        $this->assertDatabaseCount('agent_settings', 0);
    })->with([
        'plain http' => 'http://llm.example.com/v1',
        'loopback address' => 'https://127.0.0.1/v1',
        'cloud metadata' => 'https://169.254.169.254/latest',
        'private address' => 'https://192.168.0.10/v1',
        'carrier-grade NAT' => 'https://100.64.0.1/v1',
        'localhost' => 'https://localhost/v1',
        'IPv6 loopback' => 'https://[::1]/v1',
        'decimal address' => 'https://2130706433/v1',
        'hex address' => 'https://0x7f000001/v1',
        'credentials in the URL' => 'https://llm.example.com@127.0.0.1/v1',
        'query string' => 'https://llm.example.com/v1?target=x',
        'name with a private address' => 'https://internal.example.com/v1',
        'unknown name' => 'https://nowhere.example.com/v1',
    ]);

    test('the address is checked again when the key is tested', function () {
        AgentSetting::factory()->for($this->user)->create(['provider' => 'openai-compatible', 'base_url' => 'https://internal.example.com/v1']);

        $this->actingAs($this->user)
            ->post(route('agent.test'))
            ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'O endereço do provedor não é permitido. Use uma URL https pública.']);

        Http::assertNothingSent();
    });

    test('Azure and OpenAI-compatible require a URL, Bedrock a valid region', function (array $attributes, string $field) {
        $this->actingAs($this->user);

        saveAgent(['api_key' => 'sk', ...$attributes])->assertSessionHasErrors($field);
    })->with([
        'azure without URL' => [['provider' => 'azure'], 'base_url'],
        'compatible without URL' => [['provider' => 'openai-compatible'], 'base_url'],
        'bedrock without region' => [['provider' => 'bedrock'], 'region'],
        'bedrock region that is a host name' => [['provider' => 'bedrock', 'region' => 'evil.com/#'], 'region'],
    ]);

    test('a stored key is never sent to a different URL', function () {
        $setting = AgentSetting::factory()->for($this->user)->create([
            'provider' => 'azure', 'base_url' => 'https://acme.openai.azure.com', 'api_key' => 'sk-azure',
        ]);
        $this->actingAs($this->user);

        saveAgent(['provider' => 'azure', 'base_url' => 'https://other.example.com'])->assertSessionHasErrors('api_key');

        $setting->update(['provider' => 'openai-compatible']);
        $this->user->unsetRelation('agentSetting');

        saveAgent(['provider' => 'openai-compatible', 'base_url' => 'https://other.example.com'])->assertSessionHasNoErrors();

        expect($setting->refresh()->api_key)->toBeNull();
    });

    test('the URL and region are dropped when the provider has no use for them', function () {
        $setting = AgentSetting::factory()->for($this->user)->create([
            'provider' => 'azure', 'base_url' => 'https://acme.openai.azure.com', 'region' => 'us-east-1',
        ]);

        $this->actingAs($this->user);

        saveAgent(['provider' => 'openai', 'api_key' => 'sk', 'base_url' => 'https://acme.openai.azure.com', 'region' => 'us-east-1'])
            ->assertSessionHasNoErrors();

        expect($setting->refresh())->base_url->toBeNull()->region->toBeNull();
    });
});
