<?php

namespace App\Events;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyTransaction;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class StampAdded implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public LoyaltyCard $card, public LoyaltyTransaction $transaction) {}
}
