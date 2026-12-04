<?php

namespace App\Http\Controllers;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Services\Wallet\CardDesign;
use App\Services\Wallet\StripImageRenderer;
use Illuminate\Http\Request;
use App\Support\Branding\Contrast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class CardImageController extends Controller
{
    public function __construct(private StripImageRenderer $renderer) {}

    /** Public: Google Wallet and the web card fetch this without a session. The serial is an unguessable UUID. */
    public function strip(Request $request, string $serial, int $scale): Response
    {
        $card = LoyaltyCard::withoutGlobalScope('business')->where('serial', $serial)->firstOrFail();

        return $this->png($request, CardDesign::fromCard($card), $scale, 'public, max-age=300');
    }

    /**
     * Public square program logo for Google Wallet (660×660, Google's recommendation): the uploaded
     * logo on the brand background, or the stamp glyph when none was uploaded.
     */
    public function logo(Request $request, int $program): Response
    {
        $program = LoyaltyProgram::withoutGlobalScope('business')->findOrFail($program);
        $business = $program->business;
        $design = CardDesign::preview($program, 0);
        $logoPath = $business->logo_path && Storage::disk('public')->exists($business->logo_path) ? $business->logo_path : null;

        $etag = '"'.md5($design->hash().'|'.$logoPath.'|'.$business->updated_at?->timestamp).'"';
        $headers = ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=3600', 'ETag' => $etag];
        if (in_array($etag, $request->getETags(), true)) {
            return response('', 304, $headers);
        }

        $png = Cache::remember('logo:'.trim($etag, '"'), now()->addDay(), function () use ($design, $logoPath) {
            $image = $this->renderer->brandIcon($design, 660);
            if ($logoPath && ($logo = @imagecreatefromstring(Storage::disk('public')->get($logoPath)))) {
                // Fit the logo inside the centre 80% of the square.
                $box = 528;
                $ratio = min($box / imagesx($logo), $box / imagesy($logo));
                $w = (int) round(imagesx($logo) * $ratio);
                $h = (int) round(imagesy($logo) * $ratio);
                [$r, $g, $b] = Contrast::rgb($design->background);
                imagefilledrectangle($image, 0, 0, 659, 659, imagecolorallocate($image, $r, $g, $b));
                imagecopyresampled($image, $logo, (int) ((660 - $w) / 2), (int) ((660 - $h) / 2), 0, 0, $w, $h, imagesx($logo), imagesy($logo));
            }
            ob_start();
            imagepng($image, null, 6);

            return base64_encode((string) ob_get_clean());
        });

        return response(base64_decode($png), 200, $headers);
    }

    /**
     * Editor live preview. Draws a saved program, or the unsaved values the editor is showing
     * (colours, icon, target). A given program must belong to the signed-in business (global scope).
     */
    public function preview(Request $request): Response
    {
        $hex = ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        $data = $request->validate([
            'program' => ['nullable', 'integer'],
            'stamps' => ['nullable', 'integer', 'min:0', 'max:100'],
            'stamps_required' => ['nullable', 'integer', 'min:1', 'max:50'],
            'background' => $hex,
            'foreground' => $hex,
            'label' => $hex,
            'icon' => ['nullable', Rule::in(CardDesign::ICONS)],
            'ready' => ['nullable', 'boolean'],
            'scale' => ['nullable', 'integer', 'in:1,2,3'],
        ]);
        $program = isset($data['program']) ? LoyaltyProgram::findOrFail($data['program']) : null;

        $design = CardDesign::editorPreview($request->user()->business(), $program, $data);

        return $this->png($request, $design, (int) ($data['scale'] ?? 2), 'private, max-age=60');
    }

    private function png(Request $request, CardDesign $design, int $scale, string $cacheControl): Response
    {
        $etag = '"'.$design->hash().'-'.$scale.'"';
        $headers = ['Content-Type' => 'image/png', 'Cache-Control' => $cacheControl, 'ETag' => $etag];

        if (in_array($etag, $request->getETags(), true)) {
            return response('', 304, $headers);
        }

        $png = Cache::remember("strip:{$design->hash()}:{$scale}", now()->addDay(), fn () => base64_encode($this->renderer->render($design, $scale)));

        return response(base64_decode($png), 200, $headers);
    }
}
