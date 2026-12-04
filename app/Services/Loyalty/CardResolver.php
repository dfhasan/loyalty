<?php

namespace App\Services\Loyalty;

use App\Exceptions\Loyalty\InvalidCardException;
use App\Models\Employee;
use App\Models\LoyaltyCard;

/**
 * Turns scanned QR text into a card the employee may act on. Every failure is the same
 * InvalidCardException so a scan never reveals whether a card exists in another business.
 */
class CardResolver
{
    public const MAX_TOKEN_LENGTH = 128;

    public function resolve(Employee $employee, string $rawToken): LoyaltyCard
    {
        $token = trim($rawToken);

        if (! self::isPlausible($token)) {
            throw new InvalidCardException;
        }

        $card = LoyaltyCard::findByQrToken($token);

        if (! $card || $card->business_id !== $employee->business_id) {
            throw new InvalidCardException;
        }

        return $card;
    }

    /** Cheap pre-check before any database lookup (rejects URLs, junk and oversized input). */
    public static function isPlausible(string $token): bool
    {
        return $token !== ''
            && strlen($token) <= self::MAX_TOKEN_LENGTH
            && ! str_contains($token, '://')
            && preg_match('/^[A-Za-z0-9_-]+$/', $token) === 1;
    }
}
