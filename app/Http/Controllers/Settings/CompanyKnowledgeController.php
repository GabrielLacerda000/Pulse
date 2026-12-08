<?php

namespace App\Http\Controllers\Settings;

use App\Actions\SaveCompanyKnowledgeAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\CompanyKnowledgeUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class CompanyKnowledgeController extends Controller
{
    /**
     * Save the written Company knowledge. Blank removes it.
     */
    public function update(CompanyKnowledgeUpdateRequest $request, SaveCompanyKnowledgeAction $save): RedirectResponse
    {
        $user = $request->user();
        $knowledge = $user->companyKnowledge()->whereNull('file_name')->firstOrNew();
        $content = $request->validated('content');

        if ($content === null) {
            $knowledge->delete();
        } else {
            $save->execute($user, $knowledge, $content, 'content');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Conhecimento da empresa salvo.')]);

        return to_route('agent.edit');
    }
}
