<?php

namespace App\Http\Controllers;

use App\Actions\ApproveSuggestionAction;
use App\Actions\SendConversationMessageAction;
use App\Enums\MessageStatus;
use App\Http\Requests\ApproveSuggestionRequest;
use App\Models\Suggestion;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class SuggestionApprovalController extends Controller
{
    /**
     * Send the draft to the Lead.
     */
    public function store(
        ApproveSuggestionRequest $request,
        Suggestion $suggestion,
        ApproveSuggestionAction $action,
    ): RedirectResponse {
        $message = $action->execute($suggestion, $request->string('content')->toString());

        if ($message?->status === MessageStatus::FAILED) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Não foi possível enviar a mensagem.')]);
        } elseif ($message !== null && ! $message->exists) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __(SendConversationMessageAction::UNRECORDED_WARNING)]);
        }

        return back();
    }
}
