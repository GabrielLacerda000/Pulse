<?php

namespace App\Http\Controllers;

use App\Actions\SendConversationMessageAction;
use App\Enums\MessageAuthor;
use App\Http\Requests\StoreConversationMessageRequest;
use App\Models\Conversation;
use Illuminate\Http\RedirectResponse;

class ConversationMessageController extends Controller
{
    /**
     * Send the user's reply. A failed send shows on the message itself.
     */
    public function store(
        StoreConversationMessageRequest $request,
        Conversation $conversation,
        SendConversationMessageAction $action,
    ): RedirectResponse {
        $action->execute($conversation, $request->string('content')->toString(), MessageAuthor::USER);

        return back();
    }
}
