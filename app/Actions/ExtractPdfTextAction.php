<?php

namespace App\Actions;

use Exception;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;

final class ExtractPdfTextAction
{
    /** Stops a small file that inflates into something huge. */
    private const int DECODE_MEMORY_LIMIT = 32 * 1024 * 1024;

    /**
     * The text of the PDF, empty when it has no text layer.
     *
     * @throws Exception When the file cannot be read (damaged or protected).
     */
    public function execute(string $pdf): string
    {
        $config = new Config;
        $config->setRetainImageContent(false);
        $config->setDecodeMemoryLimit(self::DECODE_MEMORY_LIMIT);

        $text = (new Parser([], $config))->parseContent($pdf)->getText();

        return str(mb_scrub($text, 'UTF-8'))
            ->replace(["\r\n", "\r", "\0"], ["\n", "\n", ''])
            ->replaceMatches('/[^\S\n]+(?=\n)/u', '')
            ->replaceMatches('/\n{3,}/', "\n\n")
            ->trim()
            ->value();
    }
}
