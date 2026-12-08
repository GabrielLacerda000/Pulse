<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AiProvider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AgentSettingUpdateRequest;
use App\Models\CompanyKnowledge;
use App\Models\User;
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
                'reply_delay_seconds' => $setting->reply_delay_seconds,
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
            'knowledge' => $this->companyKnowledge($request->user()),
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

    /**
     * @return array{
     *     text: string|null,
     *     documents: list<array{id: int, file_name: string, content: string}>,
     *     characters: int,
     *     maxCharacters: int,
     *     maxPdfKilobytes: int,
     * }
     */
    private function companyKnowledge(User $user): array
    {
        $pieces = $user->companyKnowledge()->orderBy('id')->get();

        return [
            'text' => $pieces->firstWhere('file_name', null)?->content,
            'documents' => array_values($pieces
                ->whereNotNull('file_name')
                ->map(fn (CompanyKnowledge $document): array => [
                    'id' => $document->id,
                    'file_name' => (string) $document->file_name,
                    'content' => $document->content,
                ])
                ->all()),
            'characters' => (int) $pieces->sum(fn (CompanyKnowledge $piece): int => mb_strlen($piece->content)),
            'maxCharacters' => CompanyKnowledge::MAX_CHARACTERS,
            'maxPdfKilobytes' => CompanyKnowledge::MAX_PDF_KILOBYTES,
        ];
    }
}
