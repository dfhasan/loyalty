<?php

namespace App\Services\Wallet\Apple;

use App\Models\LoyaltyCard;
use App\Models\WalletPass;
use App\Services\Wallet\WalletPlatform;

class AppleWalletPlatform implements WalletPlatform
{
    public function __construct(private ApplePushService $push) {}

    public function key(): string
    {
        return WalletPass::APPLE;
    }

    public function isConfigured(): bool
    {
        return AppleWalletConfig::fromConfig()->isConfigured();
    }

    /**
     * Bump the pass version and push to every registered device; Wallet then fetches the new pass
     * (its changeMessage produces the lock-screen notification, so $notifyReward needs no extra work).
     * Only cards that were added to Wallet have a row.
     */
    public function sync(LoyaltyCard $card, bool $notifyReward = false): void
    {
        $wallet = WalletPass::where('card_id', $card->id)->where('platform', WalletPass::APPLE)->first();
        if (! $wallet || ! $this->isConfigured()) {
            return;
        }

        $wallet->markUpdated();
        $this->push->pushForPass($wallet);
        $wallet->forceFill(['last_synced_at' => now()])->save();
    }
}
