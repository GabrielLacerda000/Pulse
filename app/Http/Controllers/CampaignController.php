<?php

namespace App\Http\Controllers;

use App\Actions\CreateCampaignAction;
use App\Actions\StartCampaignAction;
use App\Actions\UpdateCampaignAction;
use App\Data\CampaignData;
use App\Enums\CampaignRecipientStatus;
use App\Exceptions\CampaignStartBlockedException;
use App\Http\Requests\StoreCampaignRequest;
use App\Http\Requests\UpdateCampaignRequest;
use App\Models\Campaign;
use App\Models\Lead;
use App\Models\MessageTemplate;
use App\Services\SendGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class CampaignController extends Controller
{
    /**
     * Display a listing of the campaigns.
     */
    public function index(Request $request, SendGuard $guard): Response
    {
        $filters = $request->only(['search', 'status']);

        return Inertia::render('campaigns/Index', [
            'campaigns' => Campaign::query()
                ->search($filters['search'] ?? null)
                ->filterStatus($filters['status'] ?? null)
                ->withCount([
                    'recipients',
                    'recipients as sent_count' => fn ($query) => $query->where('status', CampaignRecipientStatus::SENT),
                    'recipients as failed_count' => fn ($query) => $query->where('status', CampaignRecipientStatus::FAILED),
                ])
                ->latest()
                ->paginate(15),
            'statusCounts' => Campaign::query()
                ->selectRaw('status, count(*) as aggregate')
                ->groupBy('status')
                ->pluck('aggregate', 'status'),
            'filters' => $filters,
            'startBlockedReason' => $guard->blockedReason((int) Auth::id()),
        ]);
    }

    /**
     * Show the form for creating a new campaign.
     */
    public function create(Request $request): Response
    {
        $leads = Lead::selectableForCampaigns();

        return Inertia::render('campaigns/Create', [
            'leads' => $leads,
            'excludedLeadsCount' => Lead::query()->count() - $leads->count(),
            'filterOptions' => Lead::filterOptionsFor($leads),
            'messageTemplates' => MessageTemplate::all(),
            'preselectedLeadIds' => Lead::preselectedIdsFrom($leads, $request->query('lead_ids', [])),
        ]);
    }

    /**
     * Store a newly created campaign in storage, starting it right away when
     * asked to. A blocked start leaves the campaign saved as a draft.
     */
    public function store(StoreCampaignRequest $request, CreateCampaignAction $action, StartCampaignAction $startAction): RedirectResponse
    {
        $campaign = $action->execute(CampaignData::from($request->validated()));

        if ($request->boolean('start')) {
            return $this->startAndFlash($campaign, $startAction)
                ? to_route('campaigns.show', $campaign)
                : to_route('campaigns.index');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Campanha ":name" criada.', ['name' => $campaign->name])]);

        return to_route('campaigns.index');
    }

    /**
     * Display a running, completed, or failed campaign's send progress.
     */
    public function show(Request $request, Campaign $campaign, SendGuard $guard): Response
    {
        $this->authorize('view', $campaign);

        $filters = $request->only(['search', 'status']);

        return Inertia::render('campaigns/Show', [
            'campaign' => $campaign->toShowPayload(),
            'progress' => $campaign->progressCounts(),
            'recipients' => $campaign->recipients()
                ->search($filters['search'] ?? null)
                ->filterStatus($filters['status'] ?? null)
                ->paginate(15, ['id', 'lead_id', 'company_name', 'phone', 'status', 'error_code', 'rendered_content'])
                ->withQueryString(),
            'filters' => $filters,
            'startBlockedReason' => $guard->blockedReason((int) Auth::id()),
            'failedRecipients' => $campaign->recipients()
                ->where('status', CampaignRecipientStatus::FAILED)
                ->get(['id', 'lead_id', 'company_name', 'phone', 'error_code']),
        ]);
    }

    /**
     * The recipient counters and status behind a campaign's progress bar,
     * polled by the show page while the campaign is running.
     */
    public function progress(Campaign $campaign): JsonResponse
    {
        $this->authorize('view', $campaign);

        return response()->json($campaign->progressCounts());
    }

    /**
     * Show the form for editing the specified campaign.
     */
    public function edit(Campaign $campaign): Response
    {
        $this->authorize('update', $campaign);

        abort_unless($campaign->isEditable(), 403);

        $leads = Lead::selectableForCampaigns();

        return Inertia::render('campaigns/Edit', [
            'campaign' => $campaign->toEditPayload(),
            'leads' => $leads,
            'excludedLeadsCount' => Lead::query()->count() - $leads->count(),
            'filterOptions' => Lead::filterOptionsFor($leads),
            'messageTemplates' => MessageTemplate::all(),
        ]);
    }

    /**
     * Update the specified campaign in storage.
     */
    public function update(UpdateCampaignRequest $request, Campaign $campaign, UpdateCampaignAction $action): RedirectResponse
    {
        $this->authorize('update', $campaign);

        $action->execute($campaign, CampaignData::from($request->validated()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Campanha ":name" atualizada.', ['name' => $campaign->name])]);

        return to_route('campaigns.index');
    }

    /**
     * Start the specified campaign's send.
     */
    public function start(Request $request, Campaign $campaign, StartCampaignAction $action): RedirectResponse
    {
        $this->authorize('update', $campaign);

        abort_unless($campaign->isStartable(), 403);

        $destination = $request->input('return_to') === 'show'
            ? to_route('campaigns.show', $campaign)
            : to_route('campaigns.index');

        $this->startAndFlash($campaign, $action);

        return $destination;
    }

    /**
     * Remove the specified campaign from storage.
     */
    public function destroy(Campaign $campaign): RedirectResponse
    {
        $this->authorize('delete', $campaign);

        abort_unless($campaign->isDeletable(), 403);

        $campaign->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Campanha ":name" excluída.', ['name' => $campaign->name])]);

        return to_route('campaigns.index');
    }

    /**
     * Start a campaign and flash the outcome, returning whether it started.
     */
    private function startAndFlash(Campaign $campaign, StartCampaignAction $action): bool
    {
        try {
            $action->execute($campaign);
        } catch (CampaignStartBlockedException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return false;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Campanha ":name" iniciada.', ['name' => $campaign->name])]);

        return true;
    }
}
