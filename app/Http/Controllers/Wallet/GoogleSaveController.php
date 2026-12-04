<?php

namespace App\Http\Controllers\Wallet;

use App\Exceptions\Wallet\WalletNotConfiguredException;
use App\Http\Controllers\Controller;
use App\Models\LoyaltyCard;
use App\Services\Wallet\Google\GoogleSaveLinkFactory;
use App\Services\Wallet\Google\GoogleWalletPlatform;
use Illuminate\Http\RedirectResponse;

/** Customer-facing "Add to Google Wallet": insert/refresh the class and object, then hand off to Google. */
class GoogleSaveController extends Controller
{
    public function __invoke(string $publicToken, GoogleWalletPlatform $google, GoogleSaveLinkFactory $links): RedirectResponse
    {
        if (! $google->isConfigured()) {
            throw WalletNotConfiguredException::for('google');
        }

        $card = LoyaltyCard::findByPublicToken($publicToken) ?? abort(404);

        $google->upsertClass($card->program()->first());
        $google->upsertObject($card);

        return redirect()->away($links->make($card));
    }
}
