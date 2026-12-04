<?php

namespace App\Console\Commands;

use App\Services\Wallet\Apple\AppleWalletConfig;
use App\Services\Wallet\Google\GoogleWalletClient;
use App\Services\Wallet\Google\GoogleWalletConfig;
use Illuminate\Console\Command;
use Throwable;

/**
 * Checks the Apple and Google Wallet set-up without printing any secret. Exits 1 when a platform
 * is not configured or a check fails, so it can gate a deploy.
 */
class WalletDoctor extends Command
{
    protected $signature = 'wallet:doctor {--live : Also ask Google for an access token and read the issuer (network call)}';

    protected $description = 'Check Apple Wallet and Google Wallet credentials and settings';

    private bool $failed = false;

    public function handle(): int
    {
        $this->apple();
        $this->newLine();
        $this->google();
        $this->newLine();

        if ($this->failed) {
            $this->error('Wallet set-up is incomplete. See docs/SETUP.md.');

            return self::FAILURE;
        }
        $this->info('All wallet checks passed.');

        return self::SUCCESS;
    }

    private function apple(): void
    {
        $config = AppleWalletConfig::fromConfig();
        $raw = (array) config('wallet.apple');

        if (! $config->isConfigured()) {
            $this->line('<fg=red>✗</> Apple Wallet: not configured');
            foreach ($config->missing() as $key) {
                $this->line("    missing or unreadable: wallet.apple.{$key}");
            }
            $this->failed = true;

            return;
        }

        $this->line('<fg=green>✓</> Apple Wallet: configured');
        $this->check('Pass Type ID looks like pass.*', str_starts_with($config->passTypeIdentifier(), 'pass.'));
        $this->check('Team ID is 10 characters', strlen($config->teamIdentifier()) === 10);

        $cert = @openssl_x509_read((string) file_get_contents($config->certificatePath()));
        $this->check('Pass certificate is a readable PEM', $cert !== false);
        if ($cert !== false) {
            $key = @openssl_pkey_get_private((string) file_get_contents($config->keyPath()), $config->keyPassword());
            $this->check('Private key opens with the configured password', $key !== false);
            if ($key !== false) {
                $this->check('Private key matches the certificate', openssl_x509_check_private_key($cert, $key));
            }

            $info = openssl_x509_parse($cert) ?: [];
            $expires = isset($info['validTo_time_t']) ? now()->setTimestamp($info['validTo_time_t']) : null;
            $this->check('Certificate is valid'.($expires ? ' (expires '.$expires->toDateString().')' : ''), $expires?->isFuture() ?? false);
            if ($expires?->isFuture() && $expires->diffInDays(now(), true) < 30) {
                $this->warn('    renew soon: fewer than 30 days left');
            }
            $uid = $info['subject']['UID'] ?? null;
            $this->check('Certificate UID matches the Pass Type ID', $uid === null || $uid === $config->passTypeIdentifier());
        }

        $wwdr = @openssl_x509_read((string) file_get_contents($config->wwdrPath()));
        $subject = $wwdr !== false ? (openssl_x509_parse($wwdr)['subject']['CN'] ?? '') : '';
        $this->check('WWDR certificate is Apple Worldwide Developer Relations', str_contains($subject, 'Apple Worldwide Developer Relations'));

        $https = str_starts_with($config->webServiceUrl(), 'https://');
        $this->check('Web service URL is HTTPS ('.parse_url($config->webServiceUrl(), PHP_URL_HOST).')', $https, warnOnly: ! app()->isProduction());

        if (! empty($raw['apns_host'])) {
            $this->line('    APNs host: '.$config->apnsHost());
        }
    }

    private function google(): void
    {
        $config = GoogleWalletConfig::fromConfig();

        if (! $config->isConfigured()) {
            $this->line('<fg=red>✗</> Google Wallet: not configured');
            foreach ($config->missing() as $key) {
                $this->line("    missing or invalid: wallet.google.{$key}");
            }
            $this->failed = true;

            return;
        }

        $this->line('<fg=green>✓</> Google Wallet: configured');
        $account = $config->serviceAccount();
        $this->check('Issuer ID is numeric', ctype_digit($config->issuerId()));
        $this->check('Service-account JSON parses (account '.($account['client_email'] ?? '?').')', ($account['type'] ?? null) === 'service_account');
        $this->check('Service-account key is a valid RSA key', @openssl_pkey_get_private((string) ($account['private_key'] ?? '')) !== false);
        $origins = $config->origins();
        $this->check('Save-button origins set ('.implode(', ', $origins).')', $origins !== []);

        if ($this->option('live')) {
            try {
                app(GoogleWalletClient::class)->request('GET', 'issuer/'.$config->issuerId());
                $this->check('Live: token issued and issuer readable', true);
            } catch (Throwable $e) {
                $this->check('Live: token issued and issuer readable ('.class_basename($e).')', false);
            }
        } else {
            $this->line('    (run with --live to test the Google API connection)');
        }
    }

    private function check(string $label, bool $ok, bool $warnOnly = false): void
    {
        if ($ok) {
            $this->line("    <fg=green>✓</> {$label}");

            return;
        }
        if ($warnOnly) {
            $this->line("    <fg=yellow>!</> {$label}");

            return;
        }
        $this->line("    <fg=red>✗</> {$label}");
        $this->failed = true;
    }
}
