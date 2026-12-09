<?php

namespace App\Http\Requests\Settings;

use App\Enums\AiProvider;
use App\Enums\ResponseMode;
use App\Services\PublicUrlGuard;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AgentSettingUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(PublicUrlGuard $urlGuard): array
    {
        $provider = $this->selectedProvider();

        return [
            'provider' => ['nullable', Rule::enum(AiProvider::class)],
            'model' => ['nullable', 'required_with:provider', 'string', 'max:255'],
            'base_url' => [
                Rule::requiredIf((bool) $provider?->requiresBaseUrl()),
                'nullable',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail) use ($urlGuard): void {
                    if (is_string($value) && $urlGuard->resolveEntry($value) === null) {
                        $fail('Informe uma URL https pública, sem usuário, senha ou parâmetros.');
                    }
                },
            ],
            'region' => [
                Rule::requiredIf((bool) $provider?->requiresRegion()),
                'nullable',
                'string',
                'regex:/^[a-z]{2}(-[a-z]+)+-\d$/D',
            ],
            'api_key' => [Rule::requiredIf(fn (): bool => $this->needsNewApiKey()), 'nullable', 'string', 'max:1000'],
            'name' => ['nullable', 'string', 'max:60'],
            'tone' => ['nullable', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'default_response_mode' => ['required', Rule::enum(ResponseMode::class)],
            'reply_delay_seconds' => ['sometimes', 'required', 'integer', 'between:1,300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'api_key.required' => 'Informe a chave de API deste provedor.',
            'model.required_with' => 'Informe o modelo.',
            'base_url.required' => 'Informe a URL deste provedor.',
            'region.required' => 'Informe a região da AWS.',
            'region.regex' => 'Informe uma região da AWS, como us-east-1.',
            'reply_delay_seconds.required' => 'Informe o tempo de espera.',
            'reply_delay_seconds.integer' => 'Informe o tempo de espera em segundos.',
            'reply_delay_seconds.between' => 'A espera deve ficar entre 1 e 300 segundos.',
        ];
    }

    /**
     * A URL or region the chosen provider has no use for is not kept.
     */
    protected function prepareForValidation(): void
    {
        $provider = $this->selectedProvider();

        $this->merge([
            'base_url' => $provider?->requiresBaseUrl() ? $this->input('base_url') : null,
            'region' => $provider?->requiresRegion() ? $this->input('region') : null,
        ]);
    }

    private function selectedProvider(): ?AiProvider
    {
        return AiProvider::tryFrom($this->string('provider')->value());
    }

    /**
     * A stored key only serves the provider, and the URL, it was saved with.
     */
    private function needsNewApiKey(): bool
    {
        $provider = $this->selectedProvider();

        if ($provider === null || ! $provider->requiresApiKey()) {
            return false;
        }

        $setting = $this->user()->agentSetting;

        return $setting?->provider !== $provider
            || $setting->base_url !== $this->input('base_url')
            || $setting->getRawOriginal('api_key') === null;
    }
}
