<?php

namespace App\Http\Controllers;

use App\Actions\RenderMessageTemplateAction;
use App\Models\Lead;
use App\Models\MessageTemplate;
use Illuminate\Http\JsonResponse;

/**
 * The User's MessageTemplates rendered for one Lead, fetched when a pipeline
 * card's WhatsApp menu is opened.
 */
class LeadMessageTemplateController extends Controller
{
    public function index(Lead $lead, RenderMessageTemplateAction $action): JsonResponse
    {
        $this->authorize('view', $lead);

        return response()->json([
            'messageTemplates' => $action->executeAllFor($lead, MessageTemplate::all()),
        ]);
    }
}
