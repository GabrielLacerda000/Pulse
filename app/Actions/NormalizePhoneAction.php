<?php

namespace App\Actions;

/**
 * The one reading of a free-text phone number, used for every send and Opt-out
 * check.
 *
 * Lead::$normalized_phone stores its result. When these rules change, run
 * `php artisan leads:renormalize-phones` on every environment, or Leads already
 * saved keep the old value and inbound messages stop matching them.
 */
final class NormalizePhoneAction
{
    private const string DEFAULT_COUNTRY_CODE = '55';

    /**
     * Normalize a phone number to the international digits-only format
     * expected by WhatsApp. A leading "+" means the country code is already
     * there, which keeps foreign numbers from being read as Brazilian ones;
     * otherwise the default one (55, Brazil) is applied when missing.
     *
     * Returns null when the phone is empty or cannot be normalized into
     * a valid number.
     */
    public function execute(?string $phone): ?string
    {
        if (blank($phone)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with(trim($phone), '+')) {
            return $this->isValidInternational($digits) ? $digits : null;
        }

        if (! $this->hasCountryCode($digits)) {
            $digits = self::DEFAULT_COUNTRY_CODE.$digits;
        }

        return $this->isValidBrazilian($digits) ? $digits : null;
    }

    /**
     * A Brazilian local number (with area code) is always 10 or 11 digits,
     * so once it's prefixed with the country code it becomes 12 or 13
     * digits. We treat a 12/13-digit number already starting with "55" as
     * already carrying the country code, rather than a coincidental area
     * code, since a bare local number can never reach that length.
     */
    private function hasCountryCode(string $digits): bool
    {
        return str_starts_with($digits, self::DEFAULT_COUNTRY_CODE)
            && $this->isValidBrazilian($digits);
    }

    private function isValidInternational(string $digits): bool
    {
        if (str_starts_with($digits, self::DEFAULT_COUNTRY_CODE)) {
            return $this->isValidBrazilian($digits);
        }

        // E.164 allows up to 15 digits.
        return strlen($digits) >= 8 && strlen($digits) <= 15;
    }

    private function isValidBrazilian(string $digits): bool
    {
        return in_array(strlen($digits), [12, 13], true);
    }
}
