<?php

use App\Actions\ImportLeadsAction;
use App\Actions\ParseLeadImportAction;
use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Builds a fake CSV UploadedFile matching one of the external capture
 * system's expected column layouts (PRD §9), given a list of rows (each a
 * list of cell values in column order). "legacy" is the original 18-column
 * layout; "v2" is the 2026-09 layout (renamed/added/dropped columns).
 *
 * @param  list<list<string>>  $rows
 */
function fakeLeadsSpreadsheet(array $rows, string $format = 'legacy'): UploadedFile
{
    $header = match ($format) {
        'legacy' => [
            'Nome', 'Categoria', 'Telefone', 'E-mail', 'Site', 'Tem site',
            'Instagram', 'Tem Instagram', 'Cidade', 'Estado', 'Status', 'Tipo',
            'Score', 'Avaliação', 'Nº avaliações', 'Fonte', 'Google Maps', 'Criado em',
        ],
        'v2' => [
            'Nome', 'Nicho', 'Telefone', 'WhatsApp provável', 'Site', 'Tem site',
            'Instagram', 'E-mail', 'Facebook', 'Responsável', 'Resumo', 'Cidade', 'Estado',
            'Score', 'Avaliação', 'Nº avaliações', 'Fonte', 'Google Maps', 'Encontrado em',
        ],
    };

    $lines = collect([$header, ...$rows])
        ->map(fn (array $row): string => implode(',', array_map(
            fn (string $cell): string => '"'.str_replace('"', '""', $cell).'"',
            $row,
        )))
        ->implode("\n");

    $path = tempnam(sys_get_temp_dir(), 'leads_import_').'.csv';
    file_put_contents($path, $lines);

    return new UploadedFile($path, 'leads.csv', 'text/csv', null, true);
}

/**
 * A CSV of $count valid rows in the legacy layout, each with its own phone.
 */
function fakeLeadsSpreadsheetOf(int $count): UploadedFile
{
    $rows = [];

    for ($number = 1; $number <= $count; $number++) {
        $rows[] = ["Empresa {$number}", 'Padaria', '(82) 9'.str_pad((string) (80000000 + $number), 8, '0', STR_PAD_LEFT), '', '', 'Não', '', 'Não', 'Maceió', 'AL', 'Novo', 'Sem presença', '50', '', '', 'google_maps', '', ''];
    }

    return fakeLeadsSpreadsheet($rows);
}

/**
 * A real workbook with a header and $count rows of a single column: enough to
 * be counted, and far cheaper to build than a full layout.
 */
function fakeWorkbookOf(int $count, ?int $formattedRow = null): UploadedFile
{
    $workbook = new Spreadsheet;
    $sheet = $workbook->getActiveSheet();
    $sheet->fromArray(array_map(fn (int $number): array => [$number === 0 ? 'Nome' : "Empresa {$number}"], range(0, $count)));

    if ($formattedRow !== null) {
        $sheet->getStyle("A{$formattedRow}")->getFont()->setBold(true);
    }

    $path = tempnam(sys_get_temp_dir(), 'leads_import_').'.xlsx';
    (new Xlsx($workbook))->save($path);

    return new UploadedFile($path, 'leads.xlsx', null, null, true);
}

test('guests are redirected to the login page', function () {
    $response = $this->get(route('leads.import.create'));

    $response->assertRedirect(route('login'));
});

describe('as an authenticated user', function () {
    beforeEach(function () {
        $this->actingAs(User::factory()->create());
    });

    test('the import page can be viewed', function () {
        $response = $this->get(route('leads.import.create'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('leads/Import')
            ->where('maxRows', 2500));
    });

    test('previewing a valid spreadsheet reports counts of new, duplicated and invalid rows', function () {
        Lead::factory()->create(['phone' => '5581988887777']);

        $file = fakeLeadsSpreadsheet([
            ['Clínica Nova', 'Clínica odontológica', '81999990000', 'nova@exemplo.com', 'nova.com.br', 'Sim', '@nova', 'Não', 'Recife', 'PE', 'Novo', 'Com site', '80', '4.5', '20', 'google_maps', 'https://maps.example/nova', '2026-01-10'],
            ['', 'Sem nome', '81999991111', '', '', 'Não', '', 'Não', 'Olinda', 'PE', 'Novo', 'Sem presença', '10', '', '', 'google_maps', '', ''],
            ['Empresa Existente', 'Restaurante', '81988887777', '', '', 'Sim', '', 'Sim', 'Recife', 'PE', 'Novo', 'Com site', '90', '4.9', '50', 'google_maps', 'https://maps.example/existente', '2026-02-01'],
        ]);

        $response = $this->post(route('leads.import.preview'), ['file' => $file]);

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('leads/Import')
            ->where('preview.total', 3)
            ->where('preview.new', 1)
            ->where('preview.duplicated', 1)
            ->where('preview.invalid', 1)
        );
    });

    test('previewing loads only the leads whose phone is in the spreadsheet', function () {
        $matching = Lead::factory()->create(['phone' => '(81) 98888-7777']);
        Lead::factory()->count(3)->create(['phone' => '5511977776666']);
        Lead::factory()->create(['phone' => null]);

        $retrieved = [];
        Lead::retrieved(function (Lead $lead) use (&$retrieved): void {
            $retrieved[] = $lead->id;
        });

        $file = fakeLeadsSpreadsheet([
            ['Empresa Existente', 'Restaurante', '81988887777', '', '', 'Sim', '', 'Sim', 'Recife', 'PE', 'Novo', 'Com site', '90', '4.9', '50', 'google_maps', 'https://maps.example/existente', '2026-02-01'],
        ]);

        $this->post(route('leads.import.preview'), ['file' => $file])
            ->assertInertia(fn ($page) => $page->where('preview.duplicated', 1));

        expect($retrieved)->toBe([$matching->id]);
    });

    test('previewing matches a lead whose phone is formatted differently', function () {
        Lead::factory()->create(['phone' => '+55 (81) 98888-7777']);

        $file = fakeLeadsSpreadsheet([
            ['Empresa Existente', 'Restaurante', '81988887777', '', '', 'Sim', '', 'Sim', 'Recife', 'PE', 'Novo', 'Com site', '90', '4.9', '50', 'google_maps', 'https://maps.example/existente', '2026-02-01'],
        ]);

        $this->post(route('leads.import.preview'), ['file' => $file])
            ->assertInertia(fn ($page) => $page->where('preview.duplicated', 1)->where('preview.new', 0));
    });

    test('previewing never matches a lead of another user', function () {
        Lead::factory()->create(['user_id' => User::factory()->create()->id, 'phone' => '5581988887777']);

        $file = fakeLeadsSpreadsheet([
            ['Empresa Existente', 'Restaurante', '81988887777', '', '', 'Sim', '', 'Sim', 'Recife', 'PE', 'Novo', 'Com site', '90', '4.9', '50', 'google_maps', 'https://maps.example/existente', '2026-02-01'],
        ]);

        $this->post(route('leads.import.preview'), ['file' => $file])
            ->assertInertia(fn ($page) => $page->where('preview.duplicated', 0)->where('preview.new', 1));
    });

    test('previewing a spreadsheet without phones loads no leads', function () {
        Lead::factory()->create(['phone' => '5581988887777']);

        $retrieved = 0;
        Lead::retrieved(function () use (&$retrieved): void {
            $retrieved++;
        });

        $file = fakeLeadsSpreadsheet([
            ['Empresa Sem Telefone', 'Restaurante', '', '', '', 'Sim', '', 'Sim', 'Recife', 'PE', 'Novo', 'Com site', '90', '4.9', '50', 'google_maps', 'https://maps.example/sem', '2026-02-01'],
        ]);

        $this->post(route('leads.import.preview'), ['file' => $file])
            ->assertInertia(fn ($page) => $page->where('preview.new', 1)->where('preview.duplicated', 0));

        expect($retrieved)->toBe(0);
    });

    test('previewing matches a number shared by two leads to one of them', function () {
        Lead::factory()->count(2)->create(['phone' => '5581988887777']);

        $file = fakeLeadsSpreadsheet([
            ['Empresa Existente', 'Restaurante', '81988887777', '', '', 'Sim', '', 'Sim', 'Recife', 'PE', 'Novo', 'Com site', '90', '4.9', '50', 'google_maps', 'https://maps.example/existente', '2026-02-01'],
        ]);

        $this->post(route('leads.import.preview'), ['file' => $file])
            ->assertInertia(fn ($page) => $page->where('preview.duplicated', 1)->where('preview.new', 0));
    });

    /*
     * Disabled on purpose: this guards the chunked phone lookup in
     * ParseLeadImportAction (a single whereIn over 32,766 phones fails on SQLite
     * with "too many SQL variables"; it was red before the chunking fix), but it
     * builds a 33,001-row spreadsheet, takes about 27 seconds and needs
     * memory_limit raised to 2G because PhpSpreadsheet loads the whole sheet.
     * That is too heavy for the regular suite. Re-enable it by hand when touching
     * the lookup or PHONE_LOOKUP_CHUNK_SIZE.
     */
    // test('previewing a spreadsheet with more distinct phones than a query can bind still works', function () {
    //     ini_set('memory_limit', '2G');
    //     Lead::factory()->create(['phone' => '81900000000']);
    //
    //     $rows = array_map(
    //         fn (int $i): array => ['Empresa '.$i, '', sprintf('819%08d', $i), '', '', 'Não', '', 'Não', '', '', '', '', '', '', '', '', '', ''],
    //         range(0, 33000),
    //     );
    //
    //     $this->post(route('leads.import.preview'), ['file' => fakeLeadsSpreadsheet($rows)])
    //         ->assertOk()
    //         ->assertInertia(fn ($page) => $page->where('preview.duplicated', 1)->where('preview.new', 33000));
    // });

    test('previewing a spreadsheet with the wrong columns reports a clear error', function () {
        $path = tempnam(sys_get_temp_dir(), 'bad_import_').'.csv';
        file_put_contents($path, "Nome,Telefone\nEmpresa,81999990000");
        $file = new UploadedFile($path, 'bad.csv', 'text/csv', null, true);

        $response = $this->post(route('leads.import.preview'), ['file' => $file]);

        $response->assertSessionHasErrors('file');
    });

    test('confirming without a preview warns that it expired and asks for the file again', function () {
        $response = $this->post(route('leads.import.store'));

        $response->assertRedirect(route('leads.import.create'));
        $response->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'A pré-visualização expirou. Envie o arquivo novamente.']);
        expect(Lead::count())->toBe(0);
    });

    test('confirming an import creates new leads with status novo', function () {
        $file = fakeLeadsSpreadsheet([
            ['Clínica Nova', 'Clínica odontológica', '81999990000', 'nova@exemplo.com', 'nova.com.br', 'Sim', '@nova', 'Não', 'Recife', 'PE', 'Novo', 'Com site', '80', '4.5', '20', 'google_maps', 'https://maps.example/nova', '2026-01-10'],
        ]);

        $this->post(route('leads.import.preview'), ['file' => $file]);
        $response = $this->post(route('leads.import.store'));

        $response->assertRedirect(route('leads.index'));

        $lead = Lead::firstWhere('company_name', 'Clínica Nova');

        expect($lead)->not->toBeNull();
        expect($lead->status)->toBe(LeadStatus::NEW);
        expect($lead->city)->toBe('Recife');
        expect($lead->score)->toBe(80);
    });

    test('re-importing a row for a lead with an advanced status preserves that status', function () {
        $existing = Lead::factory()->create([
            'phone' => '5581988887777',
            'status' => LeadStatus::PROPOSAL,
        ]);

        $file = fakeLeadsSpreadsheet([
            ['Empresa Existente', 'Restaurante', '81988887777', '', '', 'Sim', '', 'Sim', 'Recife', 'PE', 'Novo', 'Com site', '95', '4.9', '60', 'google_maps', 'https://maps.example/existente', '2026-02-01'],
        ]);

        $this->post(route('leads.import.preview'), ['file' => $file]);
        $this->post(route('leads.import.store'));

        expect($existing->fresh()->status)->toBe(LeadStatus::PROPOSAL);
        expect($existing->fresh()->score)->toBe(95);
    });

    test('re-importing a row for a lead preserves its existing notes', function () {
        $existing = Lead::factory()->create([
            'phone' => '5581988887777',
            'notes' => 'Observação importante do vendedor.',
        ]);

        $file = fakeLeadsSpreadsheet([
            ['Empresa Existente', 'Restaurante', '81988887777', '', '', 'Sim', '', 'Sim', 'Recife', 'PE', 'Novo', 'Com site', '95', '4.9', '60', 'google_maps', 'https://maps.example/existente', '2026-02-01'],
        ]);

        $this->post(route('leads.import.preview'), ['file' => $file]);
        $this->post(route('leads.import.store'));

        expect($existing->fresh()->notes)->toBe('Observação importante do vendedor.');
    });

    test('two rows sharing a phone within the same spreadsheet are matched to each other, not created twice', function () {
        $file = fakeLeadsSpreadsheet([
            ['Empresa Duplicada', 'Restaurante', '81977776666', '', '', 'Não', '', 'Não', 'Recife', 'PE', 'Novo', 'Sem presença', '50', '', '', 'google_maps', '', ''],
            ['Empresa Duplicada Ltda', 'Restaurante', '81977776666', '', '', 'Sim', '', 'Sim', 'Recife', 'PE', 'Novo', 'Com site', '70', '4.2', '10', 'google_maps', 'https://maps.example/duplicada', '2026-03-01'],
        ]);

        $previewResponse = $this->post(route('leads.import.preview'), ['file' => $file]);

        $previewResponse->assertInertia(fn ($page) => $page
            ->where('preview.total', 2)
            ->where('preview.new', 1)
            ->where('preview.duplicated', 1)
        );

        $this->post(route('leads.import.store'));

        expect(Lead::count())->toBe(1);

        $lead = Lead::sole();
        expect($lead->company_name)->toBe('Empresa Duplicada');
        expect($lead->score)->toBe(70);
        expect($lead->has_website)->toBeTrue();
    });

    test('a phone added between the preview and the confirmation updates that lead instead of creating a second one', function () {
        $file = fakeLeadsSpreadsheet([
            ['Empresa Nova', 'Restaurante', '81977776666', '', '', 'Sim', '', 'Sim', 'Recife', 'PE', 'Novo', 'Com site', '70', '4.2', '10', 'google_maps', 'https://maps.example/nova', '2026-03-01'],
            ['Empresa Nova Ltda', 'Restaurante', '(81) 97777-6666', '', '', 'Sim', '', 'Sim', 'Recife', 'PE', 'Novo', 'Com site', '90', '4.8', '30', 'google_maps', 'https://maps.example/nova', '2026-03-02'],
        ]);

        $this->post(route('leads.import.preview'), ['file' => $file])
            ->assertInertia(fn ($page) => $page->where('preview.new', 1)->where('preview.duplicated', 1));

        $concurrent = Lead::factory()->create(['phone' => '5581977776666', 'status' => LeadStatus::PROPOSAL]);

        $this->post(route('leads.import.store'));

        expect(Lead::count())->toBe(1);
        expect($concurrent->fresh()->status)->toBe(LeadStatus::PROPOSAL);
        expect($concurrent->fresh()->score)->toBe(90);
    });

    test('a row with missing required data is reported as invalid and does not crash the import', function () {
        Lead::factory()->create(['phone' => '5581988887777']);

        $file = fakeLeadsSpreadsheet([
            ['', 'Sem nome', '81999991111', '', '', 'Não', '', 'Não', 'Olinda', 'PE', 'Novo', 'Sem presença', '10', '', '', 'google_maps', '', ''],
            ['Empresa Existente', 'Restaurante', '81988887777', '', '', 'Sim', '', 'Sim', 'Recife', 'PE', 'Novo', 'Com site', '90', '4.9', '50', 'google_maps', 'https://maps.example/existente', '2026-02-01'],
        ]);

        $this->post(route('leads.import.preview'), ['file' => $file]);
        $response = $this->post(route('leads.import.store'));

        $response->assertRedirect(route('leads.index'));
        expect(Lead::count())->toBe(1);
    });

    test('confirming an import creates leads owned by the authenticated user', function () {
        $file = fakeLeadsSpreadsheet([
            ['Clínica Nova', 'Clínica odontológica', '81999990000', 'nova@exemplo.com', 'nova.com.br', 'Sim', '@nova', 'Não', 'Recife', 'PE', 'Novo', 'Com site', '80', '4.5', '20', 'google_maps', 'https://maps.example/nova', '2026-01-10'],
        ]);

        $this->post(route('leads.import.preview'), ['file' => $file]);
        $this->post(route('leads.import.store'));

        $lead = Lead::firstWhere('company_name', 'Clínica Nova');

        expect($lead->user_id)->toBe(auth()->id());
    });

    test('leads imported by one user do not appear for another user', function () {
        $file = fakeLeadsSpreadsheet([
            ['Clínica Nova', 'Clínica odontológica', '81999990000', 'nova@exemplo.com', 'nova.com.br', 'Sim', '@nova', 'Não', 'Recife', 'PE', 'Novo', 'Com site', '80', '4.5', '20', 'google_maps', 'https://maps.example/nova', '2026-01-10'],
        ]);

        $this->post(route('leads.import.preview'), ['file' => $file]);
        $this->post(route('leads.import.store'));

        $this->actingAs(User::factory()->create());

        $leadsIndex = $this->get(route('leads.index'));
        $leadsIndex->assertInertia(fn ($page) => $page->has('leads.data', 0));

        $pipelineIndex = $this->get(route('pipeline.index'));
        $pipelineIndex->assertInertia(fn ($page) => $page->has('leads', 0));
    });

    test('importing rows that round-tripped through a JSON-serialized session does not crash', function () {
        // Reproduces app/Http/Controllers/LeadImportController.php's real session
        // round trip: config('session.serialization') is "json" by default, which
        // collapses each row's LeadImportRowStatus enum to its scalar value.
        $existing = Lead::factory()->create(['phone' => '5581988887777']);

        $file = fakeLeadsSpreadsheet([
            ['Clínica Nova', 'Clínica odontológica', '81999990000', '', '', 'Não', '', 'Não', 'Recife', 'PE', 'Novo', 'Sem presença', '80', '', '', 'google_maps', '', ''],
            ['', 'Sem nome', '81999991111', '', '', 'Não', '', 'Não', 'Olinda', 'PE', 'Novo', 'Sem presença', '10', '', '', 'google_maps', '', ''],
            ['Empresa Existente', 'Restaurante', '81988887777', '', '', 'Sim', '', 'Sim', 'Recife', 'PE', 'Novo', 'Com site', '90', '4.9', '50', 'google_maps', '', ''],
            ['Empresa Duplicada', 'Restaurante', '81977776666', '', '', 'Não', '', 'Não', 'Recife', 'PE', 'Novo', 'Sem presença', '50', '', '', 'google_maps', '', ''],
            ['Empresa Duplicada Ltda', 'Restaurante', '81977776666', '', '', 'Sim', '', 'Sim', 'Recife', 'PE', 'Novo', 'Com site', '70', '4.2', '10', 'google_maps', '', ''],
        ]);

        $rows = app(ParseLeadImportAction::class)->execute($file)['rows'];
        $sessionShapedRows = json_decode(json_encode($rows), true);

        $summary = app(ImportLeadsAction::class)->execute($sessionShapedRows);

        expect($summary)->toBe([
            'total' => 5,
            'created' => 2,
            'duplicated' => 2,
            'invalid' => 1,
        ]);
        expect(Lead::firstWhere('company_name', 'Clínica Nova'))->not->toBeNull();
        expect($existing->fresh()->score)->toBe(90);
        expect(Lead::firstWhere('company_name', 'Empresa Duplicada')?->score)->toBe(70);
    });

    describe('the v2 spreadsheet layout', function () {
        test('previewing a v2-format spreadsheet reports counts of new, duplicated and invalid rows', function () {
            Lead::factory()->create(['phone' => '5581988887777']);

            $file = fakeLeadsSpreadsheet([
                ['Clínica Nova', 'Odontologia', '81999990000', 'Sim', 'nova.com.br', 'Sim', '@nova', 'nova@exemplo.com', 'https://facebook.com/nova', 'Ana', 'Resumo da clínica.', 'Recife', 'PE', '80', '4.5', '20', 'google_maps', 'https://maps.example/nova', '2026-01-10'],
                ['', 'Sem nicho', '81999991111', 'Não', '', 'Não', '', '', '', '', '', 'Olinda', 'PE', '10', '', '', 'google_maps', '', ''],
                ['Empresa Existente', 'Restaurante', '81988887777', 'Sim', '', 'Sim', '', '', '', '', '', 'Recife', 'PE', '90', '4.9', '50', 'google_maps', 'https://maps.example/existente', '2026-02-01'],
            ], format: 'v2');

            $response = $this->post(route('leads.import.preview'), ['file' => $file]);

            $response->assertOk();
            $response->assertInertia(fn ($page) => $page
                ->component('leads/Import')
                ->where('preview.total', 3)
                ->where('preview.new', 1)
                ->where('preview.duplicated', 1)
                ->where('preview.invalid', 1)
            );
        });

        test('confirming a v2-format import creates a lead with the new fields mapped correctly', function () {
            $file = fakeLeadsSpreadsheet([
                ['Clínica Nova', 'Odontologia', '81999990000', 'Sim', 'nova.com.br', 'Sim', '@nova', 'nova@exemplo.com', 'https://facebook.com/nova', 'Ana', 'Resumo da clínica.', 'Recife', 'PE', '80', '4.5', '20', 'google_maps', 'https://maps.example/nova', '2026-01-10'],
            ], format: 'v2');

            $this->post(route('leads.import.preview'), ['file' => $file]);
            $response = $this->post(route('leads.import.store'));

            $response->assertRedirect(route('leads.index'));

            $lead = Lead::firstWhere('company_name', 'Clínica Nova');

            expect($lead)->not->toBeNull();
            expect($lead->category)->toBe('Odontologia');
            expect($lead->email)->toBe('nova@exemplo.com');
            expect($lead->facebook)->toBe('https://facebook.com/nova');
            expect($lead->responsible)->toBe('Ana');
            expect($lead->summary)->toBe('Resumo da clínica.');
            expect($lead->likely_whatsapp)->toBeTrue();
            expect($lead->type)->toBeNull();
        });

        test('has_instagram is derived from the instagram field when the v2 layout has no explicit column', function () {
            $withInstagram = fakeLeadsSpreadsheet([
                ['Com Instagram', 'Restaurante', '81999992222', 'Não', '', 'Não', '@cominsta', '', '', '', '', 'Recife', 'PE', '50', '', '', 'google_maps', '', ''],
            ], format: 'v2');
            $this->post(route('leads.import.preview'), ['file' => $withInstagram]);
            $this->post(route('leads.import.store'));

            expect(Lead::firstWhere('company_name', 'Com Instagram')?->has_instagram)->toBeTrue();

            $withoutInstagram = fakeLeadsSpreadsheet([
                ['Sem Instagram', 'Restaurante', '81999993333', 'Não', '', 'Não', '', '', '', '', '', 'Recife', 'PE', '50', '', '', 'google_maps', '', ''],
            ], format: 'v2');
            $this->post(route('leads.import.preview'), ['file' => $withoutInstagram]);
            $this->post(route('leads.import.store'));

            expect(Lead::firstWhere('company_name', 'Sem Instagram')?->has_instagram)->toBeFalse();
        });

        test('a spreadsheet matching neither the legacy nor the v2 layout reports a clear error', function () {
            $path = tempnam(sys_get_temp_dir(), 'bad_import_').'.csv';
            file_put_contents($path, "Nome,Telefone\nEmpresa,81999990000");
            $file = new UploadedFile($path, 'bad.csv', 'text/csv', null, true);

            $response = $this->post(route('leads.import.preview'), ['file' => $file]);

            $response->assertSessionHasErrors('file');
        });
    });

    describe('the size of the spreadsheet', function () {
        test('a spreadsheet at the row limit is previewed', function () {
            // Reading 2,500 rows takes about 70 MB, which the suite's own memory
            // use no longer leaves under the default limit. The limit itself was
            // measured at 128 MB, in a request of its own.
            ini_set('memory_limit', '512M');

            $this->post(route('leads.import.preview'), ['file' => fakeLeadsSpreadsheetOf(2500)])
                ->assertOk()
                ->assertInertia(fn ($page) => $page->where('preview.total', 2500));
        });

        test('a CSV above the row limit is rejected with the number of rows found and the limit', function () {
            $file = fakeLeadsSpreadsheetOf(2501);

            $this->post(route('leads.import.preview'), ['file' => $file])
                ->assertSessionHasErrors(['file' => 'A planilha tem 2.501 linhas (contando as vazias ou só formatadas); o máximo é 2.500. Apague as linhas que sobram abaixo dos dados ou copie os dados para um arquivo novo.'])
                ->assertSessionMissing('leads_import_key');
        });

        test('an XLSX above the row limit is rejected', function () {
            $file = fakeWorkbookOf(2501);

            $this->post(route('leads.import.preview'), ['file' => $file])
                ->assertSessionHasErrors(['file' => 'A planilha tem 2.501 linhas (contando as vazias ou só formatadas); o máximo é 2.500. Apague as linhas que sobram abaixo dos dados ou copie os dados para um arquivo novo.']);
        });

        test('a workbook with little data is rejected when rows far below it are only formatted', function () {
            $this->post(route('leads.import.preview'), ['file' => fakeWorkbookOf(100, formattedRow: 3000)])
                ->assertSessionHasErrors(['file' => 'A planilha tem 2.999 linhas (contando as vazias ou só formatadas); o máximo é 2.500. Apague as linhas que sobram abaixo dos dados ou copie os dados para um arquivo novo.']);
        });

        test('a workbook that unzips to far more than it weighs is rejected without being read', function () {
            $this->post(route('leads.import.preview'), ['file' => workbookUnzippingTo(35)])
                ->assertSessionHasErrors(['file' => 'A planilha é grande demais para ser lida; o máximo é 2.500 linhas. Divida o arquivo e envie de novo.'])
                ->assertSessionMissing('leads_import_key');
        });

        test('an upload stored without a file extension is counted too', function () {
            $upload = fakeLeadsSpreadsheetOf(2501);
            $path = tempnam(sys_get_temp_dir(), 'php');
            copy($upload->getPathname(), $path);

            $this->post(route('leads.import.preview'), ['file' => new UploadedFile($path, 'leads.csv', 'text/csv', null, true)])
                ->assertSessionHasErrors(['file' => 'A planilha tem 2.501 linhas (contando as vazias ou só formatadas); o máximo é 2.500. Apague as linhas que sobram abaixo dos dados ou copie os dados para um arquivo novo.']);
        });
    });

    describe('the preview waiting to be confirmed', function () {
        test('does not weigh on the session', function () {
            $this->post(route('leads.import.preview'), ['file' => fakeLeadsSpreadsheetOf(50)])->assertOk();

            expect(strlen(json_encode(session()->all())))->toBeLessThan(1000);
        });

        test('is imported once, even if the confirmation is sent twice', function () {
            $this->post(route('leads.import.preview'), ['file' => fakeLeadsSpreadsheetOf(3)]);

            $this->post(route('leads.import.store'))->assertRedirect(route('leads.index'));
            $this->post(route('leads.import.store'))->assertRedirect(route('leads.import.create'));

            expect(Lead::count())->toBe(3);
        });

        test('expires after an hour', function () {
            $this->post(route('leads.import.preview'), ['file' => fakeLeadsSpreadsheetOf(3)]);

            $this->travel(61)->minutes();

            $this->post(route('leads.import.store'))->assertRedirect(route('leads.import.create'));
            expect(Lead::count())->toBe(0);
        });

        test('is replaced by the next preview', function () {
            $this->post(route('leads.import.preview'), ['file' => fakeLeadsSpreadsheet([
                ['Primeira Empresa', 'Padaria', '82999990001', '', '', 'Não', '', 'Não', 'Maceió', 'AL', 'Novo', 'Sem presença', '50', '', '', 'google_maps', '', ''],
            ])]);
            $this->post(route('leads.import.preview'), ['file' => fakeLeadsSpreadsheet([
                ['Segunda Empresa', 'Padaria', '82999990002', '', '', 'Não', '', 'Não', 'Maceió', 'AL', 'Novo', 'Sem presença', '50', '', '', 'google_maps', '', ''],
            ])]);

            $this->post(route('leads.import.store'));

            expect(Lead::pluck('company_name')->all())->toBe(['Segunda Empresa']);
        });
    });
});
