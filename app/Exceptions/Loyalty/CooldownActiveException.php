<?php

namespace App\Exceptions\Loyalty;

class CooldownActiveException extends LoyaltyException
{
    public static function for(int $seconds): self
    {
        return new self(['retry_after_seconds' => $seconds]);
    }

    public function errorCode(): string
    {
        return 'cooldown_active';
    }

    public function status(): int
    {
        return 422;
    }

    protected function messageReplacements(): array
    {
        return ['minutes' => (int) ceil(($this->context['retry_after_seconds'] ?? 0) / 60)];
    }
}
