<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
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
    public function show(Conversation $conversation): Response
    {
        $this->authorize('view', $conversation);

        return Inertia::render('conversations/Show', [
            'conversation' => $conversation->load('lead:id,company_name'),
            'messages' => $conversation->messages()->orderBy('sent_at')->orderBy('id')->get(),
        ]);
    }
}
