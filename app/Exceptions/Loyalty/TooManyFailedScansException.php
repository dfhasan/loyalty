<?php

namespace App\Exceptions\Loyalty;

class TooManyFailedScansException extends LoyaltyException
{
    public function errorCode(): string
    {
        return 'too_many_failed_scans';
    }

    public function status(): int
    {
        return 429;
    }
}
