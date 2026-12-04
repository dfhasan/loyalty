<?php

namespace App\Services\Wallet\Google;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;

final class GoogleWalletConfig
{
    private ?array $account = null;

    public function __construct(private array $config) {}

    public static function fromConfig(): self
    {
        return new self((array) config('wallet.google', []));
    }

    public function isConfigured(): bool
    {
        return $this->missing() === [];
    }

    /** @return list<string> */
    public function missing(): array
    {
        $missing = [];
        if (blank($this->config['issuer_id'] ?? null)) {
            $missing[] = 'issuer_id';
        }
        $account = $this->serviceAccount();
        if (! $account || blank($account['client_email'] ?? null) || blank($account['private_key'] ?? null)) {
            $missing[] = 'service_account_path';
        }

        return $missing;
    }

    public function issuerId(): string
    {
        return (string) $this->config['issuer_id'];
    }

    public function baseUri(): string
    {
        return rtrim((string) ($this->config['base_uri'] ?? 'https://walletobjects.googleapis.com/walletobjects/v1/'), '/').'/';
    }

    /** @return list<string> */
    public function origins(): array
    {
        return array_values((array) ($this->config['origins'] ?? []));
    }

    /** Decoded service-account JSON, or null when the file is missing or unreadable. */
    public function serviceAccount(): ?array
    {
        if ($this->account !== null) {
            return $this->account;
        }
        $path = $this->config['service_account_path'] ?? null;
        if (blank($path) || ! is_readable($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return $this->account = is_array($decoded) ? $decoded : null;
    }

    public function classId(LoyaltyProgram $program): string
    {
        return $this->issuerId().'.program_'.$program->id;
    }

    public function objectId(LoyaltyCard $card): string
    {
        return $this->issuerId().'.card_'.$card->serial;
    }
}
