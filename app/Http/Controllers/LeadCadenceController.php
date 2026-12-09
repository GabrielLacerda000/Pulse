<?php

namespace App\Http\Controllers;

use App\Actions\AddLeadToCadenceAction;
use App\Actions\EndCadenceAction;
use App\Enums\CadenceStatus;
use App\Models\Lead;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Adds and removes a Lead from the Cadence by hand.
 */
class LeadCadenceController extends Controller
{
    public function store(Lead $lead, AddLeadToCadenceAction $action): RedirectResponse
    {
        $this->authorize('update', $lead);

        if (! $action->execute($lead)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Este lead não pode entrar na cadência.')]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Lead adicionado à cadência.')]);

        return back();
    }

    public function destroy(Lead $lead, EndCadenceAction $action): RedirectResponse
    {
        $this->authorize('update', $lead);

        $action->execute([$lead->id], CadenceStatus::REMOVED);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Lead removido da cadência.')]);

        return back();
    }
}
