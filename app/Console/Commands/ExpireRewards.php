<?php

namespace App\Console\Commands;

use App\Enums\RewardStatus;
use App\Jobs\SyncWalletPasses;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyReward;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireRewards extends Command
{
    protected $signature = 'loyalty:expire-rewards';

    protected $description = 'Mark rewards past their expiry date as expired and update card counters';

    public function handle(): int
    {
        $expired = 0;

        LoyaltyReward::withoutGlobalScopes()
            ->where('status', RewardStatus::Available)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->chunkById(500, function ($rewards) use (&$expired) {
                foreach ($rewards as $reward) {
                    DB::transaction(function () use ($reward, &$expired) {
                        // Conditional update keeps this safe against a concurrent redemption.
                        $updated = LoyaltyReward::withoutGlobalScopes()
                            ->whereKey($reward->id)
                            ->where('status', RewardStatus::Available)
                            ->update(['status' => RewardStatus::Expired, 'updated_at' => now()]);

                        if ($updated) {
                            LoyaltyCard::withoutGlobalScopes()->whereKey($reward->card_id)
                                ->where('rewards_available', '>', 0)
                                ->decrement('rewards_available');
                            $expired++;
                            // The pass header still shows the reward: refresh it once this commits.
                            SyncWalletPasses::dispatch($reward->card_id)->afterCommit();
                        }
                    });
                }
            });

        $this->info("Expired {$expired} reward(s).");

        return self::SUCCESS;
    }
}
