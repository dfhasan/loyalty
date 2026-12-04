<?php

namespace App\Events;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyReward;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RewardRedeemed implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public LoyaltyCard $card, public LoyaltyReward $reward) {}
}
