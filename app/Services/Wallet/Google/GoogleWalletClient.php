<?php

namespace App\Services\Wallet\Google;

use Google\Auth\Credentials\ServiceAccountCredentials;
use Google\Auth\HttpHandler\HttpHandlerFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Thin REST client for the Google Wallet API, authenticated with the issuer's service account. */
class GoogleWalletClient
{
    public const SCOPE = 'https://www.googleapis.com/auth/wallet_object.issuer';

    /**
     * @return array decoded JSON; `[]` for a 404 on GET (resource does not exist yet)
     *
     * @throws RuntimeException with Google's error message on any other 4xx/5xx
     */
    public function request(string $method, string $path, array $body = []): array
    {
        $config = GoogleWalletConfig::fromConfig();
        $method = strtoupper($method);

        $request = Http::withToken($this->accessToken($config))->acceptJson()->timeout(15);
        $url = $config->baseUri().ltrim($path, '/');
        $response = $method === 'GET' ? $request->get($url) : $request->send($method, $url, ['json' => $body]);

        if ($response->status() === 404 && $method === 'GET') {
            return [];
        }
        if ($response->failed()) {
            $message = $response->json('error.message') ?? $response->body();
            throw new RuntimeException("Google Wallet {$method} {$path} failed ({$response->status()}): {$message}");
        }

        return $response->json() ?? [];
    }

    private function accessToken(GoogleWalletConfig $config): string
    {
        return Cache::remember('google-wallet:token:'.md5($config->issuerId()), now()->addMinutes(50), function () use ($config) {
            $credentials = new ServiceAccountCredentials(self::SCOPE, $config->serviceAccount());
            $token = $credentials->fetchAuthToken(HttpHandlerFactory::build(Http::buildClient()));

            return $token['access_token'] ?? throw new RuntimeException('Google OAuth returned no access token.');
        });
    }
}
