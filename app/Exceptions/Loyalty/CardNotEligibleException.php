<?php

namespace App\Exceptions\Loyalty;

/** reason: program_inactive | card_inactive | item_not_eligible */
class CardNotEligibleException extends LoyaltyException
{
    public static function because(string $reason): self
    {
        return new self(['reason' => $reason]);
    }

    public function errorCode(): string
    {
        return 'card_not_eligible';
    }

    public function status(): int
    {
        return 422;
    }

    public function userMessage(): string
    {
        return __('errors.card_not_eligible.'.($this->context['reason'] ?? 'unknown'));
    }
}
