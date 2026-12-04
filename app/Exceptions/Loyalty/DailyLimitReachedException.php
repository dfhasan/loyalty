<?php

namespace App\Exceptions\Loyalty;

class DailyLimitReachedException extends LoyaltyException
{
    public function errorCode(): string
    {
        return 'daily_limit_reached';
    }

    public function status(): int
    {
        return 422;
    }
}
