<?php

namespace App\Http\Controllers;

use App\Actions\ImportLeadsAction;
use App\Actions\ParseLeadImportAction;
use App\Http\Requests\StoreLeadImportRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class LeadImportController extends Controller
{
    /**
     * The session holds only the key of the previewed rows. The rows themselves
     * go to the cache: in the session they weighed about 2 MB at the row limit,
     * read and written back on every request until the import was confirmed.
     */
    private const SESSION_KEY = 'leads_import_key';

    private const PREVIEW_MINUTES = 60;

    /**
     * Show the spreadsheet upload form.
     */
    public function create(): Response
    {
        return Inertia::render('leads/Import', [
            'maxRows' => ParseLeadImportAction::MAX_ROWS,
        ]);
    }

    /**
     * Parse the uploaded spreadsheet and show a preview of the import.
     */
    public function preview(StoreLeadImportRequest $request, ParseLeadImportAction $action): Response
    {
        $result = $action->execute($request->file('file'));

        $this->forgetPreviewedRows();

        $key = (string) Str::uuid();
        Cache::put($this->cacheKey($key), $result['rows'], now()->addMinutes(self::PREVIEW_MINUTES));
        session([self::SESSION_KEY => $key]);

        return Inertia::render('leads/Import', [
            'maxRows' => ParseLeadImportAction::MAX_ROWS,
            'preview' => Arr::except($result, 'rows'),
        ]);
    }

    /**
     * Confirm the previewed import, persisting its rows.
     */
    public function store(ImportLeadsAction $action): RedirectResponse
    {
        $key = session(self::SESSION_KEY);
        $rows = $key === null ? null : Cache::get($this->cacheKey($key));

        if ($rows === null) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('A pré-visualização expirou. Envie o arquivo novamente.'),
            ]);

            return to_route('leads.import.create');
        }

        $summary = $action->execute($rows);

        $this->forgetPreviewedRows();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __(':created leads criados, :duplicated atualizados, :invalid inválidos.', [
                'created' => $summary['created'],
                'duplicated' => $summary['duplicated'],
                'invalid' => $summary['invalid'],
            ]),
        ]);

        return to_route('leads.index');
    }

    private function cacheKey(string $key): string
    {
        return 'leads-import:'.$key;
    }

    /**
     * Drops the rows of the preview this session is waiting to confirm, if any.
     */
    private function forgetPreviewedRows(): void
    {
        $key = session()->pull(self::SESSION_KEY);

        if ($key !== null) {
            Cache::forget($this->cacheKey($key));
        }
    }
}
