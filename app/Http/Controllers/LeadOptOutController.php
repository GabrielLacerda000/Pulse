<?php

namespace App\Http\Controllers;

use App\Actions\RecordOptOutAction;
use App\Actions\UndoOptOutAction;
use App\Enums\OptOutSource;
use App\Models\Lead;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Marks and undoes an Opt-out by hand, for the Lead's number.
 */
class LeadOptOutController extends Controller
{
    public function store(Lead $lead, RecordOptOutAction $action): RedirectResponse
    {
        $this->authorize('update', $lead);

        $phone = $lead->whatsapp_phone;

        if ($phone === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Este lead não tem um telefone válido.')]);

            return back();
        }

        $action->execute($phone, OptOutSource::USER);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Opt-out registrado. Campanhas e follow-ups não serão enviados a este número.')]);

        return back();
    }

    public function destroy(Lead $lead, UndoOptOutAction $action): RedirectResponse
    {
        $this->authorize('update', $lead);

        $action->execute($lead->whatsapp_phone);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Opt-out desfeito.')]);

        return back();
    }
}
