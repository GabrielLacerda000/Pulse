<?php

namespace App\Services;

use App\Concerns\LogsStructuredEvents;
use App\Enums\AgentCallPurpose;
use App\Enums\AiProvider;
use App\Exceptions\AgentProviderException;
use App\Models\AgentSetting;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Ai;
use Laravel\Ai\Responses\Data\Usage;
use Throwable;

/**
 * The way to talk to the AI provider a User chose for their Agent.
 */
class AgentProvider
{
    use LogsStructuredEvents;

    public function __construct(private readonly PublicUrlGuard $urlGuard) {}

    /**
     * Register the User's provider on demand, hand its name and model to the
     * callback, then forget it and the key with it.
     *
     * Prompt inside the callback (not queued or streamed), and keep other work
     * out of it: anything it throws is reported as a provider failure.
     *
     * @template TReturn
     *
     * @param  Closure(string $provider, string $model): TReturn  $callback
     * @return TReturn
     *
     * @throws AgentProviderException
     */
    public function run(AgentSetting $setting, Closure $callback, AgentCallPurpose $purpose = AgentCallPurpose::REPLY): mixed
    {
        if (! $setting->isConfigured()) {
            throw AgentProviderException::notConfigured();
        }

        $name = 'agent-user-'.$setting->user_id;
        $httpOptions = $this->httpOptions($setting);

        try {
            config(['ai.providers.'.$name => $this->providerConfig($setting)]);
            Ai::forgetInstance($name);
            Http::globalOptions($httpOptions);

            $startedAt = hrtime(true);
            $result = $callback($name, (string) $setting->model);
            $durationMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);
        } catch (Throwable $exception) {
            $failure = AgentProviderException::fromThrowable($exception);

            $this->logEvent('agent.provider.request_failed', [
                'user_id' => $setting->user_id,
                'provider' => $setting->provider?->value,
                'purpose' => $purpose->value,
                'status' => $failure->status,
                'exception_class' => $exception::class,
            ], 'warning');

            throw $failure;
        } finally {
            Http::globalOptions([]);
            config(['ai.providers' => Arr::except(config('ai.providers'), $name)]);
            Ai::forgetInstance($name);
        }

        $this->logEvent('agent.provider.request_completed', [
            'user_id' => $setting->user_id,
            'provider' => $setting->provider?->value,
            'purpose' => $purpose->value,
            'duration_ms' => $durationMs,
            ...$this->tokenUsage($result),
        ]);

        return $result;
    }

    /**
     * Token counts, only when the SDK response exposes them. Nothing else of
     * the response is read.
     *
     * @return array{prompt_tokens?: int, completion_tokens?: int}
     */
    private function tokenUsage(mixed $result): array
    {
        $usage = is_object($result) ? ($result->usage ?? null) : null;

        if (! $usage instanceof Usage) {
            return [];
        }

        return ['prompt_tokens' => $usage->promptTokens, 'completion_tokens' => $usage->completionTokens];
    }

    /**
     * Redirects are never followed: they would carry the key elsewhere and
     * escape the check made on the User's URL.
     *
     * @return array<string, mixed>
     *
     * @throws AgentProviderException
     */
    private function httpOptions(AgentSetting $setting): array
    {
        $options = ['allow_redirects' => false];

        if (! $setting->provider?->requiresBaseUrl()) {
            return $options;
        }

        $entry = $this->urlGuard->resolveEntry((string) $setting->base_url)
            ?? throw AgentProviderException::addressNotAllowed();

        return [...$options, 'curl' => [CURLOPT_RESOLVE => [$entry]]];
    }

    /**
     * @return array<string, mixed>
     */
    private function providerConfig(AgentSetting $setting): array
    {
        $config = ['driver' => $setting->provider?->value, 'key' => $setting->api_key];

        return match ($setting->provider) {
            AiProvider::AZURE, AiProvider::OPENAI_COMPATIBLE => [...$config, 'url' => $setting->base_url],
            // Never fall back to AWS credentials belonging to the server.
            AiProvider::BEDROCK => [...$config, 'region' => $setting->region, 'use_default_credential_provider' => false],
            AiProvider::OLLAMA => [...$config, 'key' => $setting->api_key ?? '', 'url' => config('ai.providers.ollama.url')],
            default => $config,
        };
    }
}
