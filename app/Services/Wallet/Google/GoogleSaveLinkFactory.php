<?php

namespace App\Services\Wallet\Google;

use App\Exceptions\Wallet\WalletNotConfiguredException;
use App\Models\LoyaltyCard;
use Firebase\JWT\JWT;

/** "Add to Google Wallet" link: an RS256 JWT referencing the (already inserted) loyalty object. */
class GoogleSaveLinkFactory
{
    public function make(LoyaltyCard $card): string
    {
        $config = GoogleWalletConfig::fromConfig();
        $account = $config->serviceAccount();
        if (! $config->isConfigured() || ! $account) {
            throw WalletNotConfiguredException::for('google');
        }

        $claims = [
            'iss' => $account['client_email'],
            'aud' => 'google',
            'typ' => 'savetowallet',
            'iat' => time(),
            'origins' => $config->origins(),
            'payload' => ['loyaltyObjects' => [['id' => $config->objectId($card)]]],
        ];

        return 'https://pay.google.com/gp/v/save/'.JWT::encode($claims, $account['private_key'], 'RS256', $account['private_key_id'] ?? null);
    }
}
