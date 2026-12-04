<?php

namespace App\Exceptions\Loyalty;

/** Unknown, malformed, deleted or other-business card — deliberately indistinguishable. */
class InvalidCardException extends LoyaltyException
{
    public function errorCode(): string
    {
        return 'invalid_card';
    }

    public function status(): int
    {
        return 404;
    }
}
