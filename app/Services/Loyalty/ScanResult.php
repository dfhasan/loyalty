<?php

namespace App\Services\Loyalty;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyTransaction;

final class ScanResult
{
    public function __construct(
        public LoyaltyCard $card,
        public string $action, // 'stamp' | 'redeem'
        public bool $replayed,
        public ?LoyaltyReward $reward,
        public LoyaltyTransaction $transaction,
    ) {}
}
