<?php

namespace App\Http\Controllers;

use App\Actions\StartFollowUpBatchAction;
use App\Data\FollowUpBatchData;
use App\Exceptions\FollowUpBatchBlockedException;
use App\Http\Requests\StoreFollowUpBatchRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class FollowUpBatchController extends Controller
{
    /**
     * Start sending the chosen Follow-ups.
     */
    public function store(StoreFollowUpBatchRequest $request, StartFollowUpBatchAction $action): RedirectResponse
    {
        try {
            $action->execute(FollowUpBatchData::from($request->validated()));
        } catch (FollowUpBatchBlockedException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return to_route('follow-ups.index');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Envio de follow-ups iniciado.')]);

        return to_route('follow-ups.index');
    }
}
