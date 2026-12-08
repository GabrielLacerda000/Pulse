<?php

namespace App\Http\Requests\Settings;

use App\Enums\AiProvider;
use App\Enums\ResponseMode;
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
    public function rules(): array
    {
        return [
            'provider' => ['nullable', Rule::enum(AiProvider::class)],
            'model' => ['nullable', 'required_with:provider', 'string', 'max:255'],
            'api_key' => [Rule::requiredIf(fn (): bool => $this->needsNewApiKey()), 'nullable', 'string', 'max:1000'],
            'name' => ['nullable', 'string', 'max:60'],
            'tone' => ['nullable', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'default_response_mode' => ['required', Rule::enum(ResponseMode::class)],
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
        ];
    }

    /**
     * A stored key only serves the provider it was saved with.
     */
    private function needsNewApiKey(): bool
    {
        $provider = AiProvider::tryFrom($this->string('provider')->value());

        if ($provider === null || ! $provider->requiresApiKey()) {
            return false;
        }

        $setting = $this->user()->agentSetting;

        return $setting?->provider !== $provider || $setting->getRawOriginal('api_key') === null;
    }
}
