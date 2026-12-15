<?php

use App\Ai\Agents\ConversationAgent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
