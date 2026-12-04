<?php

namespace App\Services\Branding;

use App\Models\Business;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Normalises uploaded brand images: decode with GD (so SVG and anything GD cannot parse is refused),
 * trim transparent borders, fit inside the size Wallet needs, store as PNG on the public disk.
 */
class LogoProcessor
{
    /** Max output box per kind, in pixels. Logo: 3× Apple's 160×50 logo area, capped for Google. */
    public const BOUNDS = [
        'logo' => [480, 150],
        'icon' => [87, 87],
        'stamp_icon' => [144, 144],
    ];

    public function store(UploadedFile $file, Business $business, string $kind): string
    {
        if (! isset(self::BOUNDS[$kind])) {
            throw new InvalidArgumentException("Unknown image kind {$kind}");
        }

        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $image instanceof GdImage) {
            throw new InvalidArgumentException('The image could not be read.');
        }

        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        $image = $this->trim($image);
        [$maxW, $maxH] = self::BOUNDS[$kind];
        $image = $this->fit($image, $maxW, $maxH);

        ob_start();
        imagepng($image, null, 9);
        $png = (string) ob_get_clean();

        $path = "businesses/{$business->id}/{$kind}.png";
        Storage::disk('public')->put($path, $png);

        return $path;
    }

    /** Crop fully transparent rows/columns around the artwork. */
    private function trim(GdImage $image): GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $top = $h;
        $left = $w;
        $bottom = -1;
        $right = -1;

        // Sample every pixel only for modest sizes; big uploads are scanned on a grid, then refined by fit().
        $step = max(1, (int) floor(max($w, $h) / 1200));
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                if (((imagecolorat($image, $x, $y) >> 24) & 0x7F) < 120) {
                    $top = min($top, $y);
                    $bottom = max($bottom, $y);
                    $left = min($left, $x);
                    $right = max($right, $x);
                }
            }
        }

        if ($bottom < 0) {
            return $image; // fully transparent: leave as is
        }

        $right = min($w - 1, $right + $step - 1);
        $bottom = min($h - 1, $bottom + $step - 1);
        if ($left === 0 && $top === 0 && $right === $w - 1 && $bottom === $h - 1) {
            return $image;
        }

        return imagecrop($image, ['x' => $left, 'y' => $top, 'width' => $right - $left + 1, 'height' => $bottom - $top + 1]) ?: $image;
    }

    private function fit(GdImage $image, int $maxW, int $maxH): GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $ratio = min($maxW / $w, $maxH / $h, 1);
        if ($ratio >= 1) {
            return $image;
        }

        $nw = max(1, (int) round($w * $ratio));
        $nh = max(1, (int) round($h * $ratio));
        $out = imagecreatetruecolor($nw, $nh);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $out;
    }
}
