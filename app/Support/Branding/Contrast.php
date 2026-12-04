<?php

namespace App\Support\Branding;

/** WCAG 2.1 contrast helpers used to keep pass text and stamps legible whatever colours a business picks. */
final class Contrast
{
    public static function ratio(string $hexA, string $hexB): float
    {
        $a = self::luminance($hexA);
        $b = self::luminance($hexB);

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /**
     * The colour closest in lightness to $fg (same hue/saturation) that reaches $min against $bg.
     * Tries lighter and darker and keeps whichever needs the smaller shift; falls back to black or white.
     */
    public static function nearestCompliant(string $fg, string $bg, float $min = 4.5): string
    {
        $fg = self::normalize($fg);
        if (self::ratio($fg, $bg) >= $min) {
            return $fg;
        }

        [$h, $s, $l] = self::toHsl($fg);
        $best = null;
        foreach ([1, -1] as $direction) {
            for ($step = 1; $step <= 100; $step++) {
                $lightness = $l + $direction * $step / 100;
                if ($lightness < 0 || $lightness > 1) {
                    break;
                }
                $candidate = self::fromHsl($h, $s, $lightness);
                if (self::ratio($candidate, $bg) >= $min) {
                    if ($best === null || $step < $best[0]) {
                        $best = [$step, $candidate];
                    }
                    break;
                }
            }
        }

        if ($best) {
            return $best[1];
        }

        return self::ratio('#FFFFFF', $bg) >= self::ratio('#000000', $bg) ? '#FFFFFF' : '#000000';
    }

    /** Shift HSL lightness by $amount (−1..1). Used for the strip's background gradient. */
    public static function adjustLightness(string $hex, float $amount): string
    {
        [$h, $s, $l] = self::toHsl($hex);

        return self::fromHsl($h, $s, max(0, min(1, $l + $amount)));
    }

    public static function normalize(string $hex): string
    {
        $hex = ltrim(trim($hex), '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        if (! preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            throw new \InvalidArgumentException("Invalid colour: #{$hex}");
        }

        return '#'.strtoupper($hex);
    }

    /** @return array{int,int,int} */
    public static function rgb(string $hex): array
    {
        $hex = substr(self::normalize($hex), 1);

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    private static function luminance(string $hex): float
    {
        $channel = function (int $v): float {
            $c = $v / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        [$r, $g, $b] = self::rgb($hex);

        return 0.2126 * $channel($r) + 0.7152 * $channel($g) + 0.0722 * $channel($b);
    }

    /** @return array{float,float,float} */
    private static function toHsl(string $hex): array
    {
        [$r, $g, $b] = array_map(fn ($v) => $v / 255, self::rgb($hex));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        if ($max === $min) {
            return [0.0, 0.0, $l];
        }
        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        $h = match ($max) {
            $r => ($g - $b) / $d + ($g < $b ? 6 : 0),
            $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return [$h / 6, $s, $l];
    }

    private static function fromHsl(float $h, float $s, float $l): string
    {
        if ($s == 0.0) {
            $r = $g = $b = $l;
        } else {
            $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s;
            $p = 2 * $l - $q;
            $hue = function (float $t) use ($p, $q): float {
                $t += $t < 0 ? 1 : ($t > 1 ? -1 : 0);

                return match (true) {
                    $t < 1 / 6 => $p + ($q - $p) * 6 * $t,
                    $t < 1 / 2 => $q,
                    $t < 2 / 3 => $p + ($q - $p) * (2 / 3 - $t) * 6,
                    default => $p,
                };
            };
            [$r, $g, $b] = [$hue($h + 1 / 3), $hue($h), $hue($h - 1 / 3)];
        }

        return sprintf('#%02X%02X%02X', (int) round($r * 255), (int) round($g * 255), (int) round($b * 255));
    }
}
