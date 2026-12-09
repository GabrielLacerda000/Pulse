<?php

namespace App\Http\Controllers;

use App\Actions\ResolveAgentWaitAction;
use App\Models\Conversation;
use App\Models\OptOut;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConversationController extends Controller
{
    /**
     * Display the Conversations, latest activity first, or only those that need
     * the User.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Conversation::class);

        $onlyAttention = $request->boolean('attention');

        return Inertia::render('conversations/Index', [
            'conversations' => Conversation::query()
                ->when($onlyAttention, fn (Builder $query) => $query->needingAttention())
                ->with(['lead:id,company_name', 'latestMessage', 'attentionRequest'])
                ->latest('last_message_at')
                ->latest('id')
                ->paginate(15),
            'filters' => ['attention' => $onlyAttention],
        ]);
    }

    /**
     * Display one Conversation's history.
     */
    public function show(Request $request, Conversation $conversation, ResolveAgentWaitAction $resolveAgentWait): Response
    {
        $this->authorize('view', $conversation);

        $setting = $request->user()->agentSetting()->firstOrNew();

        return Inertia::render('conversations/Show', [
            'agentWait' => $resolveAgentWait->execute($conversation, $setting),
            'conversation' => $conversation->load(['lead', 'attentionRequest']),
            'messages' => $conversation->messages()->orderBy('sent_at')->orderBy('id')->get(),
            'suggestion' => $conversation->suggestion()->first(),
            'isOptedOut' => $conversation->lead?->isOptedOut() ?? OptOut::covers($conversation->user_id, $conversation->phone),
            'responseMode' => [
                'selected' => $conversation->selectedResponseMode(),
                'default' => $setting->default_response_mode,
            ],
        ]);
    }
}
