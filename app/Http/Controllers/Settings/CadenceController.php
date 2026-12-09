<?php

namespace App\Http\Controllers\Settings;

use App\Actions\LoadCadenceStepsAction;
use App\Actions\SaveCadenceStepsAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\CadenceUpdateRequest;
use App\Models\FollowUpSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CadenceController extends Controller
{
    /**
     * Show the user's Cadence steps and automatic sending settings.
     */
    public function edit(Request $request, LoadCadenceStepsAction $loadSteps): Response
    {
        return Inertia::render('follow-ups/Cadence', [
            'steps' => $loadSteps->execute($request->user()->id),
            'automation' => FollowUpSetting::forUser($request->user()->id)
                ->only(['automatic_for_all', 'start_time', 'end_time', 'daily_limit']),
        ]);
    }

    /**
     * Replace the user's Cadence steps.
     */
    public function update(CadenceUpdateRequest $request, SaveCadenceStepsAction $saveSteps): RedirectResponse
    {
        $saveSteps->execute($request->user()->id, $request->validated('steps'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cadência salva.')]);

        return to_route('cadence.edit');
    }
}
