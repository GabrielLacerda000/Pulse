<?php

namespace App\Http\Controllers;

use App\Enums\LeadStatus;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PipelineController extends Controller
{
    private const COLUMN_SIZE = 20;

    private const LOADED_HEADER = 'X-Pipeline-Loaded';

    /**
     * Display the pipeline Kanban board. Its props are closures so that a partial
     * reload evaluates only what it asks for.
     */
    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'status', 'category', 'city', 'phone']);

        $query = Lead::query()
            ->search($filters['search'] ?? null)
            ->filterStatus($filters['status'] ?? null)
            ->filterCategory($filters['category'] ?? null)
            ->filterCity($filters['city'] ?? null)
            ->filterPhone($filters['phone'] ?? null);

        return Inertia::render('pipeline/Index', [
            'leads' => fn (): Collection => $this->columnCards($query, $this->loadedCounts($request)),
            'totals' => fn (): array => $this->columnTotals($query),
            'filters' => $filters,
            'filterOptions' => fn (): array => Lead::filterOptions(),
            'columnSize' => self::COLUMN_SIZE,
        ]);
    }

    /**
     * The cards of every column, column by column, most recently moved first.
     *
     * @param  Builder<Lead>  $query
     * @param  array<string, int>  $loaded
     * @return Collection<int, Lead>
     */
    private function columnCards(Builder $query, array $loaded): Collection
    {
        $cards = new Collection;

        foreach (LeadStatus::cases() as $status) {
            $cards->push(...(clone $query)
                ->where('status', $status)
                ->boardOrder()
                ->limit(max(self::COLUMN_SIZE, $loaded[$status->value] ?? 0))
                ->withExists('activeCadence as has_active_cadence')
                ->get());
        }

        return $cards;
    }

    /**
     * @param  Builder<Lead>  $query
     * @return array<string, int>
     */
    private function columnTotals(Builder $query): array
    {
        $counts = (clone $query)->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return collect(LeadStatus::cases())
            ->mapWithKeys(fn (LeadStatus $status): array => [$status->value => (int) $counts->get($status->value, 0)])
            ->all();
    }

    /**
     * How many cards each column of the board already shows, so that answering
     * a move does not drop any of them. It is a header and not part of the URL
     * because the browser carries it through the redirect that follows a move.
     *
     * @return array<string, int>
     */
    private function loadedCounts(Request $request): array
    {
        $loaded = json_decode((string) $request->header(self::LOADED_HEADER), true);

        return is_array($loaded) ? array_map('intval', array_filter($loaded, 'is_numeric')) : [];
    }
}
