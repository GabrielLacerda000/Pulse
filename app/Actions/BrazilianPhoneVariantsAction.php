<?php

namespace App\Actions;

final class BrazilianPhoneVariantsAction
{
    /**
     * The ways one number may be written: Brazilian mobiles appear both with
     * and without the ninth digit. Any other number has a single form.
     *
     * @param  string  $phone  Digits only, with country code.
     * @return list<string>
     */
    public function execute(string $phone): array
    {
        if (preg_match('/^55(\d{2})9?(\d{8})$/', $phone, $matches) !== 1) {
            return [$phone];
        }

        [, $areaCode, $number] = $matches;

        return ['55'.$areaCode.'9'.$number, '55'.$areaCode.$number];
    }
}
