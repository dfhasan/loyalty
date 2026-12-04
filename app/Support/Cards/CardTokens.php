<?php

namespace App\Support\Cards;

/**
 * Card secrets: 32 random bytes, base64url without padding (43 chars).
 * Only the sha256 hash is used for lookup; raw values never enter logs or resources.
 */
final class CardTokens
{
    public static function generate(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function hash(string $raw): string
    {
        return hash('sha256', $raw);
    }
}
