<?php

namespace App\Http\Controllers;

use App\Actions\CreateLeadFromConversationAction;
use App\Actions\MatchLeadByPhoneAction;
use App\Actions\NormalizePhoneAction;
use App\Data\LeadData;
use App\Http\Requests\StoreConversationLeadRequest;
use App\Models\Conversation;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Registers the Lead behind a Conversation opened by an unknown number.
 */
class ConversationLeadController extends Controller
{
    /**
     * Show the Lead form with the Conversation's number prefilled.
     */
    public function create(Conversation $conversation, NormalizePhoneAction $normalizePhone, MatchLeadByPhoneAction $matchLead): Response|RedirectResponse
    {
        $this->authorize('update', $conversation);

        if ($conversation->lead_id !== null || $this->linkedExistingLead($conversation, $matchLead)) {
            return to_route('conversations.show', $conversation);
        }

        // A number that is not Brazilian needs its "+", or it would later be read as one.
        $isBrazilian = $normalizePhone->execute($conversation->phone) === $conversation->phone;

        return Inertia::render('conversations/CreateLead', [
            'conversation' => $conversation,
            'phone' => $isBrazilian ? $conversation->phone : '+'.$conversation->phone,
        ]);
    }

    /**
     * Create the Lead and link it to the Conversation.
     */
    public function store(StoreConversationLeadRequest $request, Conversation $conversation, CreateLeadFromConversationAction $action, MatchLeadByPhoneAction $matchLead): RedirectResponse
    {
        if ($conversation->lead_id !== null || $this->linkedExistingLead($conversation, $matchLead)) {
            return to_route('conversations.show', $conversation);
        }

        $action->execute($conversation, LeadData::from($request->validated()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Lead criado.')]);

        return to_route('conversations.show', $conversation);
    }

    /**
     * A number that already has a Lead gets that one instead of another. Leads
     * are linked as they are saved, so this covers the ones stored before that.
     */
    private function linkedExistingLead(Conversation $conversation, MatchLeadByPhoneAction $matchLead): bool
    {
        $lead = $matchLead->execute($conversation->phone)?->refresh();

        if ($lead === null) {
            return false;
        }

        $conversation->update(['lead_id' => $lead->id]);

        Inertia::flash('toast', ['type' => 'info', 'message' => __('Este número já é o contato :name. A conversa foi vinculada a ele.', ['name' => $lead->company_name])]);

        return true;
    }
}
