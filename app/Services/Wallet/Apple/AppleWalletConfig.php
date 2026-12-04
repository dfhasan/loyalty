<?php

namespace App\Services\Wallet\Apple;

final class AppleWalletConfig
{
    public function __construct(private array $config) {}

    public static function fromConfig(): self
    {
        return new self((array) config('wallet.apple', []));
    }

    public function isConfigured(): bool
    {
        return $this->missing() === [];
    }

    /** @return list<string> config keys that are empty or point at unreadable files (for wallet:doctor). */
    public function missing(): array
    {
        $missing = [];
        foreach (['pass_type_identifier', 'team_identifier', 'web_service_url'] as $key) {
            if (blank($this->config[$key] ?? null)) {
                $missing[] = $key;
            }
        }
        foreach (['certificate_path', 'key_path', 'wwdr_path'] as $key) {
            $path = $this->config[$key] ?? null;
            if (blank($path) || ! is_readable($path)) {
                $missing[] = $key;
            }
        }

        return $missing;
    }

    public function passTypeIdentifier(): string
    {
        return (string) $this->config['pass_type_identifier'];
    }

    public function teamIdentifier(): string
    {
        return (string) $this->config['team_identifier'];
    }

    public function webServiceUrl(): string
    {
        return rtrim((string) $this->config['web_service_url'], '/');
    }

    public function organizationName(): string
    {
        return (string) ($this->config['organization_name'] ?? config('app.name'));
    }

    public function apnsHost(): string
    {
        return rtrim((string) ($this->config['apns_host'] ?? 'https://api.push.apple.com'), '/');
    }

    public function certificatePath(): string
    {
        return (string) $this->config['certificate_path'];
    }

    public function keyPath(): string
    {
        return (string) $this->config['key_path'];
    }

    public function keyPassword(): string
    {
        return (string) ($this->config['key_password'] ?? '');
    }

    public function wwdrPath(): string
    {
        return (string) $this->config['wwdr_path'];
    }

    public function signer(): PassSigner
    {
        return new PassSigner($this->certificatePath(), $this->keyPath(), $this->keyPassword(), $this->wwdrPath());
    }
}
