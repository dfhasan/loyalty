<?php

namespace App\Http\Controllers;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Services\Wallet\CardDesign;
use App\Services\Wallet\StripImageRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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

    /** Editor live preview: program must belong to the signed-in user's business (global scope). */
    public function preview(Request $request): Response
    {
        $data = $request->validate([
            'program' => ['required', 'integer'],
            'stamps' => ['nullable', 'integer', 'min:0', 'max:100'],
            'scale' => ['nullable', 'integer', 'in:1,2,3'],
        ]);
        $program = LoyaltyProgram::findOrFail($data['program']);

        return $this->png($request, CardDesign::preview($program, (int) ($data['stamps'] ?? 0)), (int) ($data['scale'] ?? 2), 'private, max-age=60');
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
