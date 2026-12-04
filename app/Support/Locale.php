<?php

namespace App\Support;

final class Locale
{
    public const SUPPORTED = ['en', 'ar'];

    public const DEFAULT = 'en';

    private const RTL = ['ar'];

    public static function isSupported(?string $locale): bool
    {
        return in_array($locale, self::SUPPORTED, true);
    }

    /** @return 'ltr'|'rtl' */
    public static function direction(string $locale): string
    {
        return in_array($locale, self::RTL, true) ? 'rtl' : 'ltr';
    }

    /** The other supported locale, used for translatedValues on wallet passes. */
    public static function other(string $locale): string
    {
        return $locale === 'ar' ? 'en' : 'ar';
    }
}
