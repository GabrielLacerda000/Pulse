<?php

namespace App\Http\Controllers;

use App\Models\Suggestion;
use Illuminate\Http\RedirectResponse;

class SuggestionController extends Controller
{
    /**
     * Discard the draft: nothing goes to the Lead.
     */
    public function destroy(Suggestion $suggestion): RedirectResponse
    {
        $this->authorize('delete', $suggestion);

        $suggestion->delete();

        return back();
    }
}
