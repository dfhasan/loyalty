<?php

namespace App\Services\Wallet;

use App\Support\Branding\Contrast;
use GdImage;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Draws the stamp strip shown on the Apple pass (strip.png), the Google hero image and the web card (§10.1).
 * No text is ever drawn: text lives in pass fields so it stays accessible and translatable.
 *
 * Everything is drawn at SUPERSAMPLE× the output size, then resampled down for anti-aliased edges.
 */
class StripImageRenderer
{
    public const WIDTH = 375;

    public const HEIGHT = 123;

    private const SUPERSAMPLE = 2;

    private const PADDING = 20;

    private const MAX_SLOTS = 20;

    /** Slot centres in output pixels for $scale; empty when the design uses the progress bar (> 20 stamps). */
    public static function slotCenters(CardDesign $design, int $scale): array
    {
        $n = $design->stampsRequired;
        if ($n > self::MAX_SLOTS) {
            return [];
        }

        $rows = $n <= 10 ? [$n] : [(int) ceil($n / 2), (int) floor($n / 2)];
        $ys = count($rows) === 1 ? [self::HEIGHT / 2] : [self::HEIGHT * 0.3, self::HEIGHT * 0.7];
        $pitch = self::pitch($design);

        $centers = [];
        foreach ($rows as $i => $count) {
            $x0 = self::WIDTH / 2 - ($count - 1) * $pitch / 2;
            for ($j = 0; $j < $count; $j++) {
                $centers[] = [($x0 + $j * $pitch) * $scale, $ys[$i] * $scale];
            }
        }

        return $centers;
    }

    public static function slotRadius(CardDesign $design, int $scale): float
    {
        $twoRows = $design->stampsRequired > 10;

        return min(self::pitch($design) * 0.42, $twoRows ? 21 : 30) * $scale;
    }

    private static function pitch(CardDesign $design): float
    {
        $perRow = $design->stampsRequired <= 10 ? $design->stampsRequired : (int) ceil($design->stampsRequired / 2);

        return min((self::WIDTH - 2 * self::PADDING) / max(1, $perRow), $design->stampsRequired > 10 ? 50 : 72);
    }

    public function render(CardDesign $design, int $scale): string
    {
        $scale = max(1, min(3, $scale));
        $k = $scale * self::SUPERSAMPLE;
        $w = self::WIDTH * $k;
        $h = self::HEIGHT * $k;

        $canvas = imagecreatetruecolor($w, $h);
        imagealphablending($canvas, true);
        $this->gradient($canvas, $design->background, $w, $h);

        if ($design->stampsRequired > self::MAX_SLOTS) {
            $this->progressBar($canvas, $design, $k);
        } else {
            $this->slots($canvas, $design, $k);
        }

        $out = imagecreatetruecolor(self::WIDTH * $scale, self::HEIGHT * $scale);
        imagecopyresampled($out, $canvas, 0, 0, 0, 0, self::WIDTH * $scale, self::HEIGHT * $scale, $w, $h);

        $this->noise($out, $design);

        ob_start();
        imagepng($out, null, 6);

        return (string) ob_get_clean();
    }

    // ---- background ----------------------------------------------------------------------------

    private function gradient(GdImage $img, string $base, int $w, int $h): void
    {
        [$r1, $g1, $b1] = Contrast::rgb(Contrast::adjustLightness($base, 0.06));
        [$r2, $g2, $b2] = Contrast::rgb(Contrast::adjustLightness($base, -0.06));
        $span = $w + $h;

        // Diagonal (top-left light → bottom-right dark): one anti-diagonal line per step.
        imagesetthickness($img, 2);
        for ($d = 0; $d <= $span; $d += 1) {
            $t = $d / $span;
            $color = imagecolorallocate($img, (int) round($r1 + ($r2 - $r1) * $t), (int) round($g1 + ($g2 - $g1) * $t), (int) round($b1 + ($b2 - $b1) * $t));
            imageline($img, $d, 0, $d - $h, $h, $color);
        }
        imagesetthickness($img, 1);
    }

    /** 2% alpha grain, seeded from the design so identical designs give byte-identical PNGs. */
    private function noise(GdImage $img, CardDesign $design): void
    {
        $random = new Randomizer(new Mt19937(crc32($design->hash())));
        $tile = imagecreatetruecolor(64, 64);
        imagealphablending($tile, false);
        imagesavealpha($tile, true);
        $light = imagecolorallocatealpha($tile, 255, 255, 255, 124);
        $dark = imagecolorallocatealpha($tile, 0, 0, 0, 124);
        $clear = imagecolorallocatealpha($tile, 0, 0, 0, 127);
        for ($y = 0; $y < 64; $y++) {
            for ($x = 0; $x < 64; $x++) {
                $roll = $random->getInt(0, 2);
                imagesetpixel($tile, $x, $y, $roll === 0 ? $light : ($roll === 1 ? $dark : $clear));
            }
        }

        imagealphablending($img, true);
        imagesettile($img, $tile);
        imagefilledrectangle($img, 0, 0, imagesx($img) - 1, imagesy($img) - 1, IMG_COLOR_TILED);
    }

    // ---- stamp slots ---------------------------------------------------------------------------

    private function slots(GdImage $canvas, CardDesign $design, int $k): void
    {
        $centers = self::slotCenters($design, $k);
        $r = self::slotRadius($design, $k);
        $n = count($centers);
        $filled = min($design->stampsCount, $n - 1);

        $stampGlyph = $this->glyph($design, $design->icon, (int) round($r * 1.1), $design->background);
        $giftOnFill = $this->glyph($design, 'gift', (int) round($r * 1.05), $design->background, custom: false);
        $giftOnRing = $this->glyph($design, 'gift', (int) round($r * 1.05), $design->foreground, custom: false, opacity: 0.6);

        // Rings (empty slots + reward slot when not ready) share one translucent layer.
        $rings = $this->layer($canvas);
        $ringColor = $this->colorAlpha($rings, $design->foreground, 0.35);
        $clear = imagecolorallocatealpha($rings, 0, 0, 0, 127);
        $stroke = max(2 * self::SUPERSAMPLE, $r * 0.09);

        foreach ($centers as $i => [$x, $y]) {
            $isReward = $i === $n - 1;
            $isFilled = $isReward ? $design->rewardReady : $i < $filled;

            if ($isFilled) {
                if ($isReward) {
                    $this->glow($canvas, $design->foreground, $x, $y, $r, $k);
                }
                $this->shadow($canvas, $x, $y, $r, $k);
                $this->disc($canvas, $design->foreground, $x, $y, $r);
                $this->stamp($canvas, $isReward ? $giftOnFill : $stampGlyph, $x, $y);
            } else {
                imagefilledellipse($rings, (int) round($x), (int) round($y), (int) round(2 * $r), (int) round(2 * $r), $ringColor);
                imagefilledellipse($rings, (int) round($x), (int) round($y), (int) round(2 * ($r - $stroke)), (int) round(2 * ($r - $stroke)), $clear);
                if ($isReward) {
                    $this->stamp($canvas, $giftOnRing, $x, $y);
                }
            }
        }

        imagecopy($canvas, $rings, 0, 0, 0, 0, imagesx($rings), imagesy($rings));
    }

    // ---- progress bar (> 20 stamps) ------------------------------------------------------------

    private function progressBar(GdImage $canvas, CardDesign $design, int $k): void
    {
        $n = $design->stampsRequired;
        $giftR = 26 * $k;
        $giftX = (self::WIDTH - self::PADDING) * $k - $giftR;
        $cy = self::HEIGHT / 2 * $k;

        $left = self::PADDING * $k;
        $right = $giftX - $giftR - 14 * $k;
        $barH = 16 * $k;
        $gap = max(1, (int) round(min(3 * $k, ($right - $left) / $n * 0.25)));
        $segW = (($right - $left) - $gap * ($n - 1)) / $n;
        $filled = min($design->stampsCount, $n);

        $layer = $this->layer($canvas);
        $on = $this->colorAlpha($layer, $design->foreground, 1.0);
        $off = $this->colorAlpha($layer, $design->foreground, 0.25);
        for ($i = 0; $i < $n; $i++) {
            $x1 = $left + $i * ($segW + $gap);
            $this->roundedRect($layer, $x1, $cy - $barH / 2, $x1 + $segW, $cy + $barH / 2, min($segW, $barH) / 2, $i < $filled ? $on : $off);
        }
        imagecopy($canvas, $layer, 0, 0, 0, 0, imagesx($layer), imagesy($layer));

        if ($design->rewardReady) {
            $this->glow($canvas, $design->foreground, $giftX, $cy, $giftR, $k);
            $this->shadow($canvas, $giftX, $cy, $giftR, $k);
            $this->disc($canvas, $design->foreground, $giftX, $cy, $giftR);
            $glyph = $this->glyph($design, 'gift', (int) round($giftR * 1.05), $design->background, custom: false);
        } else {
            $ring = $this->layer($canvas);
            $stroke = max(2 * self::SUPERSAMPLE, $giftR * 0.09);
            imagefilledellipse($ring, (int) $giftX, (int) $cy, (int) (2 * $giftR), (int) (2 * $giftR), $this->colorAlpha($ring, $design->foreground, 0.35));
            imagefilledellipse($ring, (int) $giftX, (int) $cy, (int) (2 * ($giftR - $stroke)), (int) (2 * ($giftR - $stroke)), imagecolorallocatealpha($ring, 0, 0, 0, 127));
            imagecopy($canvas, $ring, 0, 0, 0, 0, imagesx($ring), imagesy($ring));
            $glyph = $this->glyph($design, 'gift', (int) round($giftR * 1.05), $design->foreground, custom: false, opacity: 0.6);
        }
        $this->stamp($canvas, $glyph, $giftX, $cy);
    }

    // ---- primitives ----------------------------------------------------------------------------

    private function disc(GdImage $img, string $hex, float $x, float $y, float $r): void
    {
        [$red, $green, $blue] = Contrast::rgb($hex);
        imagefilledellipse($img, (int) round($x), (int) round($y), (int) round(2 * $r), (int) round(2 * $r), imagecolorallocate($img, $red, $green, $blue));
    }

    /** Soft drop shadow: 2px blur at 25% black, approximated by stacked translucent discs (cheap and deterministic). */
    private function shadow(GdImage $img, float $x, float $y, float $r, int $k): void
    {
        $blur = 2 * $k;
        $steps = 6;
        // Opacity per layer so the stacked centre reaches 25%: 1 - 0.75^(1/steps) ≈ 4.7% each.
        $alpha = (int) round(127 * (0.75 ** (1 / $steps)));
        $color = imagecolorallocatealpha($img, 0, 0, 0, $alpha);
        for ($i = 0; $i < $steps; $i++) {
            $radius = $r + $blur * (1 - 2 * $i / ($steps - 1));
            imagefilledellipse($img, (int) round($x), (int) round($y + $blur), (int) round(2 * $radius), (int) round(2 * $radius), $color);
        }
    }

    private function glow(GdImage $img, string $hex, float $x, float $y, float $r, int $k): void
    {
        [$red, $green, $blue] = Contrast::rgb($hex);
        $color = imagecolorallocatealpha($img, $red, $green, $blue, 119); // ≈ 6% per ring
        for ($i = 5; $i >= 1; $i--) {
            $radius = $r + $i * 2.2 * $k;
            imagefilledellipse($img, (int) round($x), (int) round($y), (int) round(2 * $radius), (int) round(2 * $radius), $color);
        }
    }

    private function stamp(GdImage $canvas, GdImage $glyph, float $x, float $y): void
    {
        $gw = imagesx($glyph);
        $gh = imagesy($glyph);
        imagecopy($canvas, $glyph, (int) round($x - $gw / 2), (int) round($y - $gh / 2), 0, 0, $gw, $gh);
    }

    /** The stamp glyph resized to $size and recoloured to $hex, keeping its alpha mask. */
    private function glyph(CardDesign $design, string $icon, int $size, string $hex, bool $custom = true, float $opacity = 1.0): GdImage
    {
        $path = $custom && $design->customIconPath ? $design->customIconPath : resource_path("wallet/icons/{$icon}@3x.png");

        return $this->tintedGlyph($path, $size, $hex, $opacity);
    }

    /** Square brand icon when the business uploaded none: the stamp glyph on the card background. */
    public function brandIcon(CardDesign $design, int $size): GdImage
    {
        $out = imagecreatetruecolor($size, $size);
        [$r, $g, $b] = Contrast::rgb($design->background);
        imagefill($out, 0, 0, imagecolorallocate($out, $r, $g, $b));
        imagealphablending($out, true);

        $path = $design->customIconPath ?? resource_path("wallet/icons/{$design->icon}@3x.png");
        $glyph = $this->tintedGlyph($path, (int) round($size * 0.62), $design->foreground);
        imagecopy($out, $glyph, (int) (($size - imagesx($glyph)) / 2), (int) (($size - imagesy($glyph)) / 2), 0, 0, imagesx($glyph), imagesy($glyph));

        return $out;
    }

    /** Any glyph image (alpha mask) resized to fit $size and recoloured to $hex. Falls back to the check glyph. */
    public function tintedGlyph(string $path, int $size, string $hex, float $opacity = 1.0): GdImage
    {
        $source = @imagecreatefromstring((string) @file_get_contents($path)) ?: imagecreatefromstring(file_get_contents(resource_path('wallet/icons/check@3x.png')));

        $sw = imagesx($source);
        $sh = imagesy($source);
        $fit = $size / max($sw, $sh);
        $gw = max(1, (int) round($sw * $fit));
        $gh = max(1, (int) round($sh * $fit));

        $glyph = imagecreatetruecolor($gw, $gh);
        imagealphablending($glyph, false);
        imagesavealpha($glyph, true);
        imagefill($glyph, 0, 0, imagecolorallocatealpha($glyph, 0, 0, 0, 127));
        imagecopyresampled($glyph, $source, 0, 0, 0, 0, $gw, $gh, $sw, $sh);

        [$r, $g, $b] = Contrast::rgb($hex);
        $palette = [];
        for ($py = 0; $py < $gh; $py++) {
            for ($px = 0; $px < $gw; $px++) {
                $alpha = (imagecolorat($glyph, $px, $py) >> 24) & 0x7F;
                if ($alpha === 127) {
                    continue;
                }
                $alpha = (int) round(127 - (127 - $alpha) * $opacity);
                $palette[$alpha] ??= imagecolorallocatealpha($glyph, $r, $g, $b, $alpha);
                imagesetpixel($glyph, $px, $py, $palette[$alpha]);
            }
        }
        imagealphablending($glyph, true);

        return $glyph;
    }

    /** A transparent layer the size of $canvas for translucent shapes that must not stack alpha. */
    private function layer(GdImage $canvas): GdImage
    {
        $layer = imagecreatetruecolor(imagesx($canvas), imagesy($canvas));
        imagealphablending($layer, false);
        imagesavealpha($layer, true);
        imagefill($layer, 0, 0, imagecolorallocatealpha($layer, 0, 0, 0, 127));

        return $layer;
    }

    private function colorAlpha(GdImage $img, string $hex, float $opacity): int
    {
        [$r, $g, $b] = Contrast::rgb($hex);

        return imagecolorallocatealpha($img, $r, $g, $b, (int) round(127 * (1 - $opacity)));
    }

    private function roundedRect(GdImage $img, float $x1, float $y1, float $x2, float $y2, float $radius, int $color): void
    {
        $radius = max(0, min($radius, ($x2 - $x1) / 2, ($y2 - $y1) / 2));
        [$x1, $y1, $x2, $y2] = array_map(fn ($v) => (int) round($v), [$x1, $y1, $x2, $y2]);
        $d = (int) round($radius * 2);
        $rr = (int) round($radius);
        imagefilledrectangle($img, $x1 + $rr, $y1, $x2 - $rr, $y2, $color);
        imagefilledrectangle($img, $x1, $y1 + $rr, $x2, $y2 - $rr, $color);
        foreach ([[$x1 + $rr, $y1 + $rr], [$x2 - $rr, $y1 + $rr], [$x1 + $rr, $y2 - $rr], [$x2 - $rr, $y2 - $rr]] as [$cx, $cy]) {
            imagefilledellipse($img, $cx, $cy, $d, $d, $color);
        }
    }
}
