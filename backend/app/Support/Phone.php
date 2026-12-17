<?php

namespace App\Support;

class Phone
{
    /** Met un numéro au format international (+229…). Renvoie null s'il est incompréhensible. */
    public static function normalize(?string $value): ?string
    {
        $raw = trim((string) $value);
        $digits = preg_replace('/\D/', '', $raw);
        $country = config('eglise.country_code');
        if (str_starts_with($raw, '00')) {
            $digits = substr($digits, 2);
            $raw = '+'.$digits;
        }

        if (! str_starts_with($raw, '+') && ! (str_starts_with($digits, $country) && strlen($digits) >= 11)) {
            $digits = $country.$digits;
        }
        // Bénin : depuis fin 2024, les anciens numéros à 8 chiffres sont précédés de 01.
        if (str_starts_with($digits, '229') && strlen($digits) === 11) {
            $digits = '22901'.substr($digits, 3);
        }

        $valid = str_starts_with($digits, '229') ? strlen($digits) === 13 : (strlen($digits) >= 9 && strlen($digits) <= 15);

        return $valid ? '+'.$digits : null;
    }
}
