<?php

namespace App\Support;

/**
 * Lightweight phone normalization so the same number typed differently dedupes to one customer.
 * Not full E.164 validation: numbers without a country code are kept as plain digits.
 */
final class PhoneNumber
{
    public static function normalize(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        // Arabic-Indic and Extended Arabic-Indic (Persian) digits → 0-9.
        $raw = strtr($raw, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);

        $hasPlus = str_contains($raw, '+');
        $digits = preg_replace('/\D/', '', $raw);

        if (! $hasPlus && str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
            $hasPlus = true;
        }

        if (strlen($digits) < 7 || strlen($digits) > 15) {
            return null;
        }

        return ($hasPlus ? '+' : '').$digits;
    }
}
