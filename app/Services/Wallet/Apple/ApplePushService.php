<?php

namespace App\Services\Wallet\Apple;

use App\Models\WalletPass;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tells devices a pass changed: an empty APNs push over HTTP/2, authenticated with the Pass Type ID
 * certificate. The device then calls the web service for the fresh pass.
 */
class ApplePushService
{
    /** @return int devices successfully notified */
    public function pushForPass(WalletPass $pass): int
    {
        $config = AppleWalletConfig::fromConfig();
        if (! $config->isConfigured()) {
            return 0;
        }

        $registrations = $pass->registrations()->with('device')->get();
        $sent = 0;
        $errors = [];

        foreach ($registrations as $registration) {
            $device = $registration->device;
            if (! $device) {
                continue;
            }

            try {
                $response = Http::withOptions([
                    'curl' => [
                        CURLOPT_SSLCERT => $config->certificatePath(),
                        CURLOPT_SSLKEY => $config->keyPath(),
                        CURLOPT_SSLKEYPASSWD => $config->keyPassword(),
                        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2_0,
                    ],
                ])
                    ->timeout(10)
                    ->withHeaders(['apns-topic' => $config->passTypeIdentifier(), 'apns-push-type' => 'background', 'apns-priority' => '5'])
                    ->withBody('{}', 'application/json')
                    ->post($config->apnsHost().'/3/device/'.$device->push_token);
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();

                continue;
            }

            if ($response->successful()) {
                $sent++;
            } elseif ($response->status() === 410) {
                // Token no longer valid for this topic: forget the device's registrations.
                $device->registrations()->delete();
                $device->delete();
            } else {
                $errors[] = $response->status().' '.($response->json('reason') ?? $response->body());
            }
        }

        if ($errors) {
            Log::channel('wallet')->warning('APNs push failed', ['wallet_pass_id' => $pass->id, 'errors' => $errors]);
        }
        $pass->forceFill(['last_error' => $errors ? implode('; ', array_unique($errors)) : null])->save();

        return $sent;
    }
}
