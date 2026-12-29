<?php

use App\Ai\Agents\ConversationAgent;
use App\Models\LeadStatusChange;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    // The queue runs inline in tests, so no test may reach a real provider.
    ->beforeEach(fn () => ConversationAgent::fake()->preventStrayPrompts())
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Makes the next write of the status history find the database locked, once,
 * losing what its transaction wrote. Laravel leaves that to the outermost
 * transaction, which in a test is never the one that failed.
 */
function lockNextStatusHistoryWrite(): void
{
    $isLocked = true;

    LeadStatusChange::creating(function () use (&$isLocked): void {
        if ($isLocked) {
            $isLocked = false;
            DB::unprepared('ROLLBACK TO SAVEPOINT trans'.DB::transactionLevel());

            throw new QueryException('sqlite', 'insert into "lead_status_changes" ...', [], new PDOException('database is locked'));
        }
    });
}

/**
 * A workbook whose sheet XML is $megabytes long once unzipped, yet takes a few
 * kilobytes zipped: a row repeated until it is big enough.
 */
function workbookUnzippingTo(int $megabytes): UploadedFile
{
    $workbook = new Spreadsheet;
    $workbook->getActiveSheet()->setCellValue('A1', 'Nome');
    $path = tempnam(sys_get_temp_dir(), 'php');
    (new Xlsx($workbook))->save($path);

    $sheetPath = tempnam(sys_get_temp_dir(), 'sheet');
    $sheet = fopen($sheetPath, 'w');
    $row = '<row><c t="inlineStr"><is><t>x</t></is></c></row>';
    fwrite($sheet, '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>');

    for ($chunk = 0; $chunk < $megabytes; $chunk++) {
        fwrite($sheet, str_repeat($row, intdiv(1024 * 1024, strlen($row))));
    }

    fwrite($sheet, '</sheetData></worksheet>');
    fclose($sheet);

    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addFile($sheetPath, 'xl/worksheets/sheet1.xml');
    $zip->close();

    return new UploadedFile($path, 'leads.xlsx', null, null, true);
}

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
