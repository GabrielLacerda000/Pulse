<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateLeadAutomaticFollowUpRequest;
use App\Models\Lead;
use App\Models\LeadCadence;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Turns automatic Follow-up sending on or off for one Lead in the Cadence.
 */
class LeadAutomaticFollowUpController extends Controller
{
    public function update(UpdateLeadAutomaticFollowUpRequest $request, Lead $lead): RedirectResponse
    {
        $cadence = LeadCadence::query()->where('lead_id', $lead->id)->first();

        if ($cadence === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Este lead não está na cadência.')]);

            return back();
        }

        $cadence->update(['is_automatic' => $request->boolean('is_automatic')]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $cadence->is_automatic
            ? __('Envio automático ativado para este lead.')
            : __('Envio automático desativado para este lead.')]);

        return back();
    }
}
