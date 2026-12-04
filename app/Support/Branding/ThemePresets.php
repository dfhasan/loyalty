<?php

namespace App\Support\Branding;

/**
 * Curated starting palettes for the card (spec §10.1). Every pair meets WCAG 4.5:1
 * for foreground/label on background.
 */
final class ThemePresets
{
    /** @return array<string, array{background: string, foreground: string, label: string}> */
    public static function all(): array
    {
        return [
            'noir' => ['background' => '#111827', 'foreground' => '#FFFFFF', 'label' => '#D1D5DB'],
            'rose' => ['background' => '#9F1239', 'foreground' => '#FFFFFF', 'label' => '#FECDD3'],
            'sage' => ['background' => '#3F5B4A', 'foreground' => '#FFFFFF', 'label' => '#D6E5D9'],
            'ocean' => ['background' => '#0C4A6E', 'foreground' => '#FFFFFF', 'label' => '#BAE6FD'],
            'sand' => ['background' => '#F3E9DC', 'foreground' => '#3B2F25', 'label' => '#6B5A4A'],
            'plum' => ['background' => '#4C1D95', 'foreground' => '#FFFFFF', 'label' => '#DDD6FE'],
        ];
    }

    /** @return array{background: string, foreground: string, label: string} */
    public static function get(string $name): array
    {
        return self::all()[$name] ?? self::all()['noir'];
    }

    public static function names(): array
    {
        return array_keys(self::all());
    }
}
