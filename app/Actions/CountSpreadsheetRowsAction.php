<?php

namespace App\Actions;

use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ZipArchive;

/**
 * How many rows of data a spreadsheet has, counted without loading its cells so
 * an oversized one can be turned away before it exhausts the memory.
 */
final class CountSpreadsheetRowsAction
{
    /**
     * The most a workbook may hold once unzipped. Counting loads its XML into
     * memory, about as much as it weighs, and the file size limit only bounds
     * the zipped size: 9.6 MB of one repeated row unzip to 139 MB. A workbook
     * with the most rows the import accepts unzips to about 1.5 MB.
     */
    public const int MAX_UNZIPPED_BYTES = 30 * 1024 * 1024;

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

    /**
     * Whether a workbook unzips to more than counting its rows can hold in
     * memory, known from the sizes the zip declares, without unzipping it.
     */
    public function isTooLargeToCount(UploadedFile $file): bool
    {
        $zip = new ZipArchive;

        // Not a zip, so a CSV, which is read as a stream.
        if ($zip->open((string) $file->getRealPath(), ZipArchive::RDONLY) !== true) {
            return false;
        }

        $unzippedBytes = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $unzippedBytes += $zip->statIndex($index)['size'] ?? 0;
        }

        $zip->close();

        return $unzippedBytes > self::MAX_UNZIPPED_BYTES;
    }
}
