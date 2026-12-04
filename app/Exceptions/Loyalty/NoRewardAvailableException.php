<?php

namespace App\Exceptions\Loyalty;

class NoRewardAvailableException extends LoyaltyException
{
    public function errorCode(): string
    {
        return 'no_reward_available';
    }

    public function status(): int
    {
        return 422;
    }
}
