<?php

namespace App\Http\Controllers;

use App\Enums\ResponseMode;
use App\Models\Conversation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConversationController extends Controller
{
    /**
     * Display the Conversations, latest activity first.
     */
    public function index(): Response
    {
        $this->authorize('viewAny', Conversation::class);

        return Inertia::render('conversations/Index', [
            'conversations' => Conversation::query()
                ->with(['lead:id,company_name', 'latestMessage'])
                ->latest('last_message_at')
                ->latest('id')
                ->paginate(15),
        ]);
    }

    /**
     * Display one Conversation's history.
     */
    public function show(Request $request, Conversation $conversation): Response
    {
        $this->authorize('view', $conversation);

        return Inertia::render('conversations/Show', [
            'conversation' => $conversation->load('lead'),
            'messages' => $conversation->messages()->orderBy('sent_at')->orderBy('id')->get(),
            'suggestion' => $conversation->suggestion()->first(),
            'responseMode' => [
                // Null while the Conversation follows the default.
                'selected' => $conversation->isTakenOver() ? ResponseMode::MANUAL : $conversation->response_mode,
                'default' => $request->user()->agentSetting()->firstOrNew()->default_response_mode,
            ],
        ]);
    }
}
