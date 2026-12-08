<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use Illuminate\Http\RedirectResponse;

class ConversationAttentionController extends Controller
{
    /**
     * Mark the Attention request as dealt with.
     */
    public function destroy(Conversation $conversation): RedirectResponse
    {
        $this->authorize('update', $conversation);

        $conversation->resolveAttention();

        return back();
    }
}
