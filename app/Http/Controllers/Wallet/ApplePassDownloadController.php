<?php

namespace App\Http\Controllers\Wallet;

use App\Http\Controllers\Controller;
use App\Models\LoyaltyCard;
use App\Services\Wallet\Apple\ApplePassBuilder;
use App\Services\Wallet\Apple\AppleWalletConfig;
use App\Exceptions\Wallet\WalletNotConfiguredException;
use Symfony\Component\HttpFoundation\Response;

/** Customer-facing "Add to Apple Wallet": the card's public token is the only credential. */
class ApplePassDownloadController extends Controller
{
    public function __invoke(string $publicToken, ApplePassBuilder $builder): Response
    {
        if (! AppleWalletConfig::fromConfig()->isConfigured()) {
            throw WalletNotConfiguredException::for('apple');
        }

        $card = LoyaltyCard::findByPublicToken($publicToken) ?? abort(404);

        return response($builder->build($card), 200, [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Content-Disposition' => 'attachment; filename="'.$card->display_code.'.pkpass"',
            'Cache-Control' => 'no-store',
            'Last-Modified' => now()->toRfc7231String(),
        ]);
    }
}
