<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AutomaticFollowUpUpdateRequest;
use App\Models\FollowUpSetting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class AutomaticFollowUpController extends Controller
{
    /**
     * Save the user's automatic Follow-up settings, shown on the Cadence page.
     */
    public function update(AutomaticFollowUpUpdateRequest $request): RedirectResponse
    {
        FollowUpSetting::forUser($request->user()->id)->fill($request->validated())->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Envio automático salvo.')]);

        return to_route('cadence.edit');
    }
}
