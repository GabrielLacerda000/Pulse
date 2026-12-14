<?php

namespace App\Http\Controllers;

use App\Actions\DescribeRunningSendAction;
use App\Actions\ListConversationsNeedingAttentionAction;
use App\Actions\ListDueFollowUpsAction;
use App\Actions\ListFailedFollowUpsAction;
use App\Actions\ListPendingSuggestionsAction;
use App\Actions\ListStalledConversationsAction;
use App\Data\WhatsAppStatusData;
use App\Exceptions\PulseWppException;
use App\Services\PulseWppClient;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Display what the User has to do now. Each prop feeds its own section.
     */
    public function __invoke(
        ListConversationsNeedingAttentionAction $listNeedingAttention,
        ListDueFollowUpsAction $listDueFollowUps,
        ListFailedFollowUpsAction $listFailedFollowUps,
        ListStalledConversationsAction $listStalledConversations,
        ListPendingSuggestionsAction $listPendingSuggestions,
        DescribeRunningSendAction $describeRunningSend,
        PulseWppClient $client,
    ): Response {
        $userId = (int) Auth::id();

        return Inertia::render('Dashboard', [
            'attentionRequests' => fn () => $listNeedingAttention->execute($userId),
            'suggestions' => fn () => $listPendingSuggestions->execute($userId),
            'followUps' => fn () => $listDueFollowUps->execute($userId),
            'failedFollowUps' => fn () => $listFailedFollowUps->execute($userId),
            'stalledConversations' => fn () => $listStalledConversations->execute($userId),
            'stalledAfterDays' => ListStalledConversationsAction::STALLED_AFTER_DAYS,
            'runningSend' => fn () => $describeRunningSend->execute($userId),
            // Deferred: a slow gateway must not hold back the rest of the page.
            // The status carries the connected number, which is the owner's.
            'whatsapp' => Inertia::defer(fn () => $client->ownsConnection($userId) ? $this->whatsappStatus($client) : null),
        ]);
    }

    /**
     * Null when the gateway cannot tell.
     */
    private function whatsappStatus(PulseWppClient $client): ?WhatsAppStatusData
    {
        try {
            return $client->status();
        } catch (PulseWppException) {
            return null;
        }
    }
}
