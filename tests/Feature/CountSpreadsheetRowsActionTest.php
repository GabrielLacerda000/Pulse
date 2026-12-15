<?php

use App\Actions\CountSpreadsheetRowsAction;
use App\Imports\LeadsImport;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * An upload as the server stores it: under a temporary name with no extension.
 */
function uploadedFileWith(string $content, string $originalName): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'php');
    file_put_contents($path, $content);

    return new UploadedFile($path, $originalName, null, null, true);
}

describe('counting the rows of a spreadsheet', function () {
    $table = [
        ['Nome', 'Telefone'],
        ['Empresa 1', '(82) 99999-0001'],
        ['Empresa "2"', '(82) 99999-0002'],
        ["Empresa\ncom quebra", '(82) 99999-0003'],
        ['Empresa 4', '(82) 99999-0004'],
    ];

    $csv = fn (string $delimiter): string => collect($table)
        ->map(fn (array $row): string => implode($delimiter, array_map(
            fn (string $cell): string => '"'.str_replace('"', '""', $cell).'"',
            $row,
        )))
        ->implode("\r\n")."\r\n";

    // Counted by one reader and read by another, so the two must stay in step.
    test('agrees with the rows Laravel Excel reads', function (string $content) {
        $file = uploadedFileWith($content, 'leads.csv');

        $read = count(Excel::toArray(new LeadsImport, $file)[0]) - 1;

        expect(app(CountSpreadsheetRowsAction::class)->execute($file))->toBe($read)->toBe(4);
    })->with([
        'comma' => fn () => $csv(','),
        'semicolon' => fn () => $csv(';'),
        'tab' => fn () => $csv("\t"),
        'UTF-8 byte order mark' => fn () => "\xEF\xBB\xBF".$csv(','),
        'ISO-8859-1' => fn () => mb_convert_encoding($csv(';'), 'ISO-8859-1', 'UTF-8'),
    ]);

    test('does not count the header', function () {
        $file = uploadedFileWith("Nome\n", 'leads.csv');

        expect(app(CountSpreadsheetRowsAction::class)->execute($file))->toBe(0);
    });
});

describe('telling a spreadsheet is too large to be counted', function () {
    // Writing a workbook takes a 16 MB buffer, which the suite's own memory use no
    // longer leaves under the default limit.
    beforeEach(fn () => ini_set('memory_limit', '512M'));

    test('a workbook that unzips to more than the readable size is too large', function () {
        expect(app(CountSpreadsheetRowsAction::class)->isTooLargeToCount(workbookUnzippingTo(35)))->toBeTrue();
    });

    test('an ordinary workbook is not', function () {
        $workbook = new Spreadsheet;
        $workbook->getActiveSheet()->fromArray(array_fill(0, 100, ['Empresa', 'Padaria', '(82) 99999-0001', 'Maceió']));
        $path = tempnam(sys_get_temp_dir(), 'php');
        (new Xlsx($workbook))->save($path);

        expect(app(CountSpreadsheetRowsAction::class)->isTooLargeToCount(new UploadedFile($path, 'leads.xlsx', null, null, true)))->toBeFalse();
    });

    test('a CSV never is, it is not zipped', function () {
        expect(app(CountSpreadsheetRowsAction::class)->isTooLargeToCount(uploadedFileWith("Nome\nEmpresa\n", 'leads.csv')))->toBeFalse();
    });
});
