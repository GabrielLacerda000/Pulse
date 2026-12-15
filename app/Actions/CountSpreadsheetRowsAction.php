<?php

namespace App\Actions;

use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * How many rows of data a spreadsheet has, counted without loading its cells so
 * an oversized one can be turned away before it exhausts the memory.
 */
final class CountSpreadsheetRowsAction
{
    /**
     * The header row is not counted. A workbook reports the extent of its first
     * sheet, so rows that only carry formatting are counted too.
     */
    public function execute(UploadedFile $file): int
    {
        $path = (string) $file->getRealPath();

        $sheets = IOFactory::createReaderForFile($path)->listWorksheetInfo($path);

        return max(0, ($sheets[0]['totalRows'] ?? 0) - 1);
    }
}
