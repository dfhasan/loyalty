<?php

namespace App\Listeners;

use App\Events\CardDesignChanged;
use App\Events\RewardEarned;
use App\Events\RewardRedeemed;
use App\Events\StampAdded;
use App\Jobs\SyncWalletPasses;
use App\Models\LoyaltyCard;

/** Every change a customer can see on their pass queues a wallet sync. */
class QueueWalletSync
{
    public function handleStampAdded(StampAdded $event): void
    {
        SyncWalletPasses::dispatch($event->card->id);
    }

    public function handleRewardEarned(RewardEarned $event): void
    {
        SyncWalletPasses::dispatch($event->card->id, true);
    }

    public function handleRewardRedeemed(RewardRedeemed $event): void
    {
        SyncWalletPasses::dispatch($event->card->id);
    }

    /** Only cards that are actually in a wallet; chunked so a big program never loads at once. */
    public function handleCardDesignChanged(CardDesignChanged $event): void
    {
        LoyaltyCard::withoutGlobalScope('business')
            ->where('business_id', $event->businessId)
            ->when($event->programId, fn ($q) => $q->where('program_id', $event->programId))
            ->whereHas('walletPasses')
            ->select('id')
            ->chunkById(500, function ($cards) {
                foreach ($cards as $card) {
                    SyncWalletPasses::dispatch($card->id);
                }
            });
    }
}
