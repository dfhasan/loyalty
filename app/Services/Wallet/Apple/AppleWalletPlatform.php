<?php

namespace App\Services\Wallet\Apple;

use App\Models\LoyaltyCard;
use App\Models\WalletPass;
use App\Services\Wallet\WalletPlatform;

class AppleWalletPlatform implements WalletPlatform
{
    public function isConfigured(): bool
    {
        return AppleWalletConfig::fromConfig()->isConfigured();
    }

    /**
     * Marks the pass as changed so registered devices fetch a fresh copy. Only cards that were
     * actually added to Wallet have a row; nothing to do for the others.
     */
    public function sync(LoyaltyCard $card, bool $notifyReward = false): void
    {
        $wallet = WalletPass::where('card_id', $card->id)->where('platform', WalletPass::APPLE)->first();
        if (! $wallet || ! $this->isConfigured()) {
            return;
        }

        $wallet->markUpdated();
        $wallet->forceFill(['last_synced_at' => now(), 'last_error' => null])->save();
    }
}
