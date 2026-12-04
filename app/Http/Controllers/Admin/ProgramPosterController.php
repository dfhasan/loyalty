<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoyaltyProgram;
use App\Services\Wallet\CardDesign;
use App\Support\Cards\QrSvg;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A printable counter poster: the program's join QR code, in the business's colours. */
class ProgramPosterController extends Controller
{
    public function __invoke(Request $request, LoyaltyProgram $program): Response
    {
        $business = $request->user()->business();
        $joinUrl = route('join.show', ['business' => $business->slug, 'program' => $program->id]);
        $design = CardDesign::preview($program, 0);

        return Inertia::render('Programs/Poster', [
            'program' => [
                'id' => $program->id,
                'name' => $program->getTranslations('name'),
                'reward_title' => $program->getTranslations('reward_title'),
                'stamps_required' => $program->stamps_required,
                'running' => $program->isRunning(),
            ],
            'business' => ['name' => $business->name, 'logo_url' => $business->logoUrl()],
            'design' => ['background' => $design->background, 'foreground' => $design->foreground, 'label' => $design->label],
            'join_url' => $joinUrl,
            'qr_svg' => QrSvg::make($joinUrl, 480),
        ]);
    }
}
