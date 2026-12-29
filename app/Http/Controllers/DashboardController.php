<?php

namespace App\Http\Controllers;

use App\Actions\BuildDashboardOverviewAction;
use App\Actions\BuildPipelineSnapshotAction;
use App\Actions\DescribeRunningSendAction;
use App\Actions\ListConversationsNeedingAttentionAction;
use App\Actions\ListDueFollowUpsAction;
use App\Actions\ListFailedFollowUpsAction;
use App\Actions\ListPendingSuggestionsAction;
use App\Actions\ListRecentActivityAction;
use App\Actions\ListStalledConversationsAction;
use App\Data\WhatsAppStatusData;
use App\Enums\DashboardPeriod;
use App\Exceptions\PulseWppException;
use App\Services\PulseWppClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Display how the pipeline is doing and what the User has to do now. Each prop feeds its own section.
     */
    public function __invoke(
        Request $request,
        BuildDashboardOverviewAction $buildOverview,
        ListRecentActivityAction $listRecentActivity,
        BuildPipelineSnapshotAction $buildPipeline,
        ListConversationsNeedingAttentionAction $listNeedingAttention,
        ListDueFollowUpsAction $listDueFollowUps,
        ListFailedFollowUpsAction $listFailedFollowUps,
        ListStalledConversationsAction $listStalledConversations,
        ListPendingSuggestionsAction $listPendingSuggestions,
        DescribeRunningSendAction $describeRunningSend,
        PulseWppClient $client,
    ): Response {
        $userId = (int) Auth::id();

        $period = DashboardPeriod::tryFrom($request->integer('period')) ?? DashboardPeriod::MONTH;

        return Inertia::render('Dashboard', [
            'period' => $period->value,
            'overview' => fn () => $buildOverview->execute($userId, $period),
            'recentActivity' => fn () => $listRecentActivity->execute($userId),
            'pipeline' => fn () => $buildPipeline->execute($userId),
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
