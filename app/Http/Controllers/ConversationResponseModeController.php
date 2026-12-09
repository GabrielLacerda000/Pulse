<?php

namespace App\Http\Controllers;

use App\Enums\ResponseMode;
use App\Http\Requests\UpdateConversationResponseModeRequest;
use App\Models\Conversation;
use Illuminate\Http\RedirectResponse;

class ConversationResponseModeController extends Controller
{
    /**
     * Choose who answers the Conversation, which also hands it back after a
     * reply by the User.
     */
    public function update(UpdateConversationResponseModeRequest $request, Conversation $conversation): RedirectResponse
    {
        $conversation->changeResponseMode($request->enum('response_mode', ResponseMode::class));

        return back();
    }
}
