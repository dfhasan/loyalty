<?php

namespace App\Support\Cards;

/**
 * Short human code printed under the QR (e.g. LC-7Q4K9X) so staff can find a card by hand.
 * Derived from the serial, not unique, never a secret — search only.
 */
final class DisplayCode
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ'; // Crockford base32

    public static function fromSerial(string $serial): string
    {
        $bits = hexdec(substr(hash('sha256', $serial), 0, 8)) >> 2; // first 30 bits
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code = self::ALPHABET[$bits & 31].$code;
            $bits >>= 5;
        }

        return 'LC-'.$code;
    }

    /** Accepts sloppy input ("lc 7q4k9x", "7Q4K9X", O/I/L confusions) and returns the canonical code, or null. */
    public static function normalize(string $input): ?string
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $input));
        if (strlen($clean) === 8 && str_starts_with($clean, 'LC')) {
            $clean = substr($clean, 2);
        }
        if (strlen($clean) !== 6) {
            return null;
        }

        $clean = strtr($clean, ['O' => '0', 'I' => '1', 'L' => '1']);

        return strspn($clean, self::ALPHABET) === 6 ? 'LC-'.$clean : null;
    }
}
