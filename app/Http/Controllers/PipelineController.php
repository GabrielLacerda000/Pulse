<?php

namespace App\Http\Controllers;

use App\Actions\RenderMessageTemplateAction;
use App\Models\Lead;
use App\Models\MessageTemplate;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PipelineController extends Controller
{
    /**
     * Display the pipeline Kanban board.
     */
    public function index(Request $request, RenderMessageTemplateAction $action): Response
    {
        $filters = $request->only(['search', 'status', 'category', 'city', 'phone']);

        // Closures so that a partial reload evaluates only what it asks for.
        return Inertia::render('pipeline/Index', [
            'leads' => function () use ($filters, $action): Collection {
                $templates = MessageTemplate::all();

                return Lead::query()
                    ->search($filters['search'] ?? null)
                    ->filterStatus($filters['status'] ?? null)
                    ->filterCategory($filters['category'] ?? null)
                    ->filterCity($filters['city'] ?? null)
                    ->filterPhone($filters['phone'] ?? null)
                    ->latest()
                    ->get()
                    ->each(fn (Lead $lead) => $lead->setAttribute('message_templates', $action->executeAllFor($lead, $templates)));
            },
            'filters' => $filters,
            'filterOptions' => fn (): array => Lead::filterOptions(),
        ]);
    }
}
