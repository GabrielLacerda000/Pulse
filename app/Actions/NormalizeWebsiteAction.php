<?php

namespace App\Actions;

/**
 * The reading of a website typed or imported without "https://".
 */
final class NormalizeWebsiteAction
{
    /**
     * Only what looks like a domain is completed, so that text such as
     * "não tem" is left for validation to refuse.
     */
    public function execute(?string $website): ?string
    {
        if ($website === null || preg_match('/^[^\s\/:]+\.[^\s:]{2,}$/u', $website) !== 1) {
            return $website;
        }

        return 'https://'.$website;
    }
}
