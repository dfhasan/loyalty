<?php

namespace App\Services\Wallet\Apple;

/** Apple .strings files: UTF-16LE with BOM, one `"KEY" = "value";` per line. */
final class PassStrings
{
    /** @param array<string,string> $pairs */
    public static function encode(array $pairs): string
    {
        $lines = '';
        foreach ($pairs as $key => $value) {
            $lines .= '"'.self::escape((string) $key).'" = "'.self::escape((string) $value).'";'."\n";
        }

        return "\xFF\xFE".mb_convert_encoding($lines, 'UTF-16LE', 'UTF-8');
    }

    private static function escape(string $value): string
    {
        return strtr($value, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\r" => '']);
    }
}
