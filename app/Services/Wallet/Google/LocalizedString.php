<?php

namespace App\Services\Wallet\Google;

use App\Support\Locale;

/** Google `LocalizedString`: the business's default language first, the other supported one as a translation. */
final class LocalizedString
{
    /** @param array<string,string> $byLocale e.g. ['en' => 'Stamps', 'ar' => 'الأختام'] */
    public static function make(array $byLocale, string $defaultLocale): array
    {
        $defaultLocale = Locale::isSupported($defaultLocale) ? $defaultLocale : Locale::DEFAULT;
        // Default value: the default locale's text, else English, else any non-empty text.
        $fallback = '';
        foreach ([$defaultLocale, Locale::DEFAULT, ...array_keys($byLocale)] as $locale) {
            if (($byLocale[$locale] ?? '') !== '') {
                $fallback = $byLocale[$locale];
                break;
            }
        }

        $result = ['defaultValue' => ['language' => $defaultLocale, 'value' => $fallback]];
        foreach (Locale::SUPPORTED as $locale) {
            if ($locale !== $defaultLocale && ($byLocale[$locale] ?? '') !== '') {
                $result['translatedValues'][] = ['language' => $locale, 'value' => $byLocale[$locale]];
            }
        }

        return $result;
    }

    /** One UI string translated into every supported locale. */
    public static function trans(string $key, string $defaultLocale, array $replace = []): array
    {
        $values = [];
        foreach (Locale::SUPPORTED as $locale) {
            $values[$locale] = __($key, $replace, $locale);
        }

        return self::make($values, $defaultLocale);
    }

    /** A translatable model attribute (spatie) without falling back inside the model. */
    public static function attribute($model, string $attribute, string $defaultLocale): array
    {
        $values = [];
        foreach (Locale::SUPPORTED as $locale) {
            $values[$locale] = (string) $model->getTranslation($attribute, $locale, false);
        }

        return self::make($values, $defaultLocale);
    }
}
