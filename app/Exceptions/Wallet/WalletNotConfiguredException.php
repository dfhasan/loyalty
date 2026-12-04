<?php

namespace App\Exceptions\Wallet;

use App\Exceptions\Loyalty\LoyaltyException;

/** A wallet platform is missing credentials. Never fall back to a fake pass. */
class WalletNotConfiguredException extends LoyaltyException
{
    public static function for(string $platform): self
    {
        return new self(['platform' => $platform]);
    }

    public function errorCode(): string
    {
        return 'wallet_not_configured';
    }

    public function status(): int
    {
        return 503;
    }
}
