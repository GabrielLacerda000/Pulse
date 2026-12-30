<?php

namespace App\Http\Controllers;

use App\Actions\SendConversationMessageAction;
use App\Enums\MessageAuthor;
use App\Http\Requests\StoreConversationMessageRequest;
use App\Models\Conversation;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ConversationMessageController extends Controller
{
    /**
     * Send the user's reply. A failed or unconfirmed send shows on the message itself.
     */
    public function store(
        StoreConversationMessageRequest $request,
        Conversation $conversation,
        SendConversationMessageAction $action,
    ): RedirectResponse {
        $message = $action->execute($conversation, $request->string('content')->toString(), MessageAuthor::USER);

        // One that was not recorded was not sent, and has nowhere else to show.
        if (! $message->exists) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Não foi possível enviar a mensagem.')]);
        }

        return back();
    }
}
