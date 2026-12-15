<?php

namespace App\Http\Controllers\Settings;

use App\Ai\Agents\ConnectionTestAgent;
use App\Enums\AgentCallPurpose;
use App\Exceptions\AgentProviderException;
use App\Http\Controllers\Controller;
use App\Services\AgentProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AgentKeyTestController extends Controller
{
    /**
     * Test the saved provider, model and API key with a minimal prompt.
     */
    public function store(Request $request, AgentProvider $agentProvider): RedirectResponse
    {
        try {
            $agentProvider->run(
                $request->user()->agentSetting()->firstOrNew(),
                fn (string $provider, string $model) => ConnectionTestAgent::make()->prompt('ping', provider: $provider, model: $model),
                AgentCallPurpose::KEY_TEST,
            );

            Inertia::flash('toast', ['type' => 'success', 'message' => __('Chave válida: o provedor respondeu.')]);
        } catch (AgentProviderException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __($exception->getMessage())]);
        }

        return to_route('agent.edit');
    }
}
