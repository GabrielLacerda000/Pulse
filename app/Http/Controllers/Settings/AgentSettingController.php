<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AiProvider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AgentSettingUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AgentSettingController extends Controller
{
    /**
     * Show the Agent settings page. The API key itself never leaves the server.
     */
    public function edit(Request $request): Response
    {
        $setting = $request->user()->agentSetting()->firstOrNew();

        return Inertia::render('settings/Agent', [
            'settings' => [
                'provider' => $setting->provider,
                'model' => $setting->model,
                'base_url' => $setting->base_url,
                'region' => $setting->region,
                'name' => $setting->name,
                'tone' => $setting->tone,
                'instructions' => $setting->instructions,
                'default_response_mode' => $setting->default_response_mode,
            ],
            'hasApiKey' => $setting->getRawOriginal('api_key') !== null,
            'canTest' => $setting->isConfigured(),
            'providers' => array_map(
                fn (AiProvider $provider): array => [
                    'value' => $provider->value,
                    'label' => $provider->label(),
                    'requiresBaseUrl' => $provider->requiresBaseUrl(),
                    'requiresRegion' => $provider->requiresRegion(),
                ],
                AiProvider::cases(),
            ),
        ]);
    }

    /**
     * Save the Agent settings. A blank API key keeps the stored one, unless
     * the provider or its URL changed, in which case the old key is discarded.
     */
    public function update(AgentSettingUpdateRequest $request): RedirectResponse
    {
        $setting = $request->user()->agentSetting()->firstOrNew();

        $setting->fill($request->safe()->except('api_key'));

        if ($setting->isDirty(['provider', 'base_url']) || $request->filled('api_key')) {
            $setting->api_key = $request->validated('api_key');
        }

        $setting->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Configurações do agente salvas.')]);

        return to_route('agent.edit');
    }
}
