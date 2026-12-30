<?php

namespace App\Http\Controllers;

use App\Actions\ResolveAgentWaitAction;
use App\Models\Conversation;
use App\Models\OptOut;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConversationController extends Controller
{
    private const MESSAGES_PER_PAGE = 50;

    /**
     * Display the Conversations, latest activity first, or only those that need
     * the User or are unread.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Conversation::class);

        return Inertia::render('conversations/Index', $this->listProps($request));
    }

    /**
     * Display one Conversation's history, newest first, a page at a time.
     * The polling reloads the latest page, so messages are matched by id.
     */
    public function show(Request $request, Conversation $conversation, ResolveAgentWaitAction $resolveAgentWait): Response
    {
        $this->authorize('view', $conversation);

        // On every load, so one open on screen stays read while it polls.
        $conversation->markAsRead();

        $setting = $request->user()->agentSetting()->firstOrNew();

        return Inertia::render('conversations/Show', [
            ...$this->listProps($request),
            'agentWait' => $resolveAgentWait->execute($conversation, $setting),
            'conversation' => $conversation->load([
                'lead' => fn (BelongsTo $query) => $query->withExists('activeCadence as has_active_cadence'),
                'attentionRequest',
            ]),
            'messages' => Inertia::scroll(fn () => $conversation->messages()
                ->latest('sent_at')
                ->latest('id')
                ->cursorPaginate(self::MESSAGES_PER_PAGE))
                ->matchOn('data.id'),
            'suggestion' => $conversation->suggestion()->first(),
            'isOptedOut' => $conversation->lead?->isOptedOut() ?? OptOut::covers($conversation->user_id, $conversation->phone),
            'responseMode' => [
                'selected' => $conversation->selectedResponseMode(),
                'default' => $setting->default_response_mode,
            ],
        ]);
    }

    /**
     * The Conversation list, shown on its own and beside an open Conversation.
     *
     * @return array{conversations: Closure, unreadCount: Closure, filters: array{attention: bool, unread: bool}}
     */
    private function listProps(Request $request): array
    {
        $onlyAttention = $request->boolean('attention');
        $onlyUnread = $request->boolean('unread');

        return [
            'conversations' => fn () => Conversation::query()
                ->when($onlyAttention, fn (Builder $query) => $query->needingAttention())
                ->when($onlyUnread, fn (Builder $query) => $query->whereHas('unreadReplies'))
                ->with(['lead:id,company_name', 'latestMessage', 'attentionRequest'])
                ->withExists('unreadReplies as is_unread')
                ->latest('last_message_at')
                ->latest('id')
                ->paginate(15),
            'unreadCount' => fn () => Conversation::query()->whereHas('unreadReplies')->count(),
            'filters' => ['attention' => $onlyAttention, 'unread' => $onlyUnread],
        ];
    }
}
