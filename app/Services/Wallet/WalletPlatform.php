<?php

namespace App\Services\Wallet;

use App\Models\LoyaltyCard;

interface WalletPlatform
{
    /** The wallet_passes.platform value this implementation owns: 'apple' or 'google'. */
    public function key(): string;

    /** True only when every credential the platform needs is present and readable. */
    public function isConfigured(): bool;

    /** Push the card's current state to the wallet (Apple: bump + APNs; Google: PATCH the object). */
    public function sync(LoyaltyCard $card, bool $notifyReward = false): void;
}
