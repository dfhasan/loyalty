<?php

namespace App\Jobs;

use App\Models\LoyaltyCard;
use App\Models\WalletPass;
use App\Services\Wallet\WalletPlatform;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Pushes a card's current state to every wallet it was added to. One platform failing never stops
 * the other; failures are recorded per pass and rethrown afterwards so the queue retries.
 */
class SyncWalletPasses implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $uniqueFor = 10;

    public function __construct(public int $cardId, public bool $notifyReward = false)
    {
        $this->onQueue('wallet');
    }

    /** The reward flag is part of the key so a "reward earned" sync is never swallowed by the plain stamp sync. */
    public function uniqueId(): string
    {
        return $this->cardId.'|'.(int) $this->notifyReward;
    }

    public function backoff(): array
    {
        return [10, 30, 60, 120, 300];
    }

    public function handle(): void
    {
        $card = LoyaltyCard::withoutGlobalScope('business')->withTrashed()->find($this->cardId);
        if (! $card) {
            return;
        }

        $passes = WalletPass::where('card_id', $card->id)->get()->keyBy('platform');
        $failure = null;

        /** @var WalletPlatform $platform */
        foreach (app()->tagged('wallet.platforms') as $platform) {
            $pass = $passes->get($platform->key());
            if (! $pass || ! $platform->isConfigured()) {
                continue;
            }

            try {
                $platform->sync($card, $this->notifyReward);
                $pass->forceFill(['last_synced_at' => now(), 'last_error' => null])->save();
            } catch (Throwable $e) {
                $pass->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 1000)])->save();
                $failure ??= $e;
            }
        }

        if ($failure) {
            throw $failure;
        }
    }
}
