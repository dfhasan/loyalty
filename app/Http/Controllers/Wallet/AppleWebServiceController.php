<?php

namespace App\Http\Controllers\Wallet;

use App\Http\Controllers\Controller;
use App\Models\WalletDevice;
use App\Models\WalletDeviceRegistration;
use App\Models\WalletPass;
use App\Services\Wallet\Apple\ApplePassBuilder;
use App\Services\Wallet\Apple\AppleWalletConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Apple Wallet web service (PassKit Web Service Reference), mounted at /api/apple/v1.
 * Response codes follow Apple's contract exactly; bodies are empty unless Apple expects one.
 */
class AppleWebServiceController extends Controller
{
    public function register(Request $request, string $deviceId, string $passTypeId, string $serial): Response
    {
        $this->assertPassType($passTypeId);
        $pushToken = (string) $request->json('pushToken', '');
        if ($pushToken === '' || strlen($pushToken) > 255) {
            return response('', 400);
        }

        $wallet = $this->wallet($request);

        $created = DB::transaction(function () use ($deviceId, $pushToken, $wallet) {
            $device = WalletDevice::updateOrCreate(['device_library_identifier' => $deviceId], ['push_token' => $pushToken]);

            return WalletDeviceRegistration::firstOrCreate(['device_id' => $device->id, 'wallet_pass_id' => $wallet->id])->wasRecentlyCreated;
        });

        return response('', $created ? 201 : 200);
    }

    public function unregister(Request $request, string $deviceId, string $passTypeId, string $serial): Response
    {
        $this->assertPassType($passTypeId);
        $wallet = $this->wallet($request);

        $device = WalletDevice::where('device_library_identifier', $deviceId)->first();
        if ($device) {
            $device->registrations()->where('wallet_pass_id', $wallet->id)->delete();
            if (! $device->registrations()->exists()) {
                $device->delete();
            }
        }

        return response('', 200);
    }

    /** Serial numbers on this device changed since the tag Apple got last time (our tag = unix seconds). */
    public function updatedSerials(Request $request, string $deviceId, string $passTypeId): Response
    {
        $this->assertPassType($passTypeId);

        $query = WalletPass::query()
            ->join('wallet_device_registrations as r', 'r.wallet_pass_id', '=', 'wallet_passes.id')
            ->join('wallet_devices as d', 'd.id', '=', 'r.device_id')
            ->join('loyalty_cards as c', 'c.id', '=', 'wallet_passes.card_id')
            ->where('d.device_library_identifier', $deviceId)
            ->where('wallet_passes.platform', WalletPass::APPLE)
            ->where('wallet_passes.pass_type_identifier', $passTypeId);

        $since = $request->query('passesUpdatedSince');
        if (is_string($since) && ctype_digit($since)) {
            $query->where('wallet_passes.last_updated_at', '>', Carbon::createFromTimestamp((int) $since));
        }

        $rows = $query->get(['c.serial', 'wallet_passes.last_updated_at']);
        if ($rows->isEmpty()) {
            return response('', 204);
        }

        return response()->json([
            'serialNumbers' => $rows->pluck('serial')->values()->all(),
            'lastUpdated' => (string) $rows->max(fn ($row) => $row->last_updated_at?->timestamp ?? 0),
        ]);
    }

    public function latest(Request $request, string $passTypeId, string $serial, ApplePassBuilder $builder): Response
    {
        $this->assertPassType($passTypeId);
        $wallet = $this->wallet($request);
        $lastModified = ($wallet->last_updated_at ?? $wallet->updated_at)->copy()->startOfSecond();

        $since = $request->header('If-Modified-Since');
        if ($since && ($parsed = rescue(fn () => Carbon::parse($since), null, false)) && $lastModified->lte($parsed)) {
            return response('', 304, ['Last-Modified' => $lastModified->toRfc7231String()]);
        }

        return response($builder->build($wallet->card), 200, [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Last-Modified' => $lastModified->toRfc7231String(),
            'Cache-Control' => 'no-cache',
        ]);
    }

    public function log(Request $request): Response
    {
        foreach (array_slice((array) $request->json('logs', []), 0, 50) as $message) {
            Log::channel('wallet')->warning('Apple Wallet: '.mb_substr((string) $message, 0, 1000));
        }

        return response('', 200);
    }

    private function wallet(Request $request): WalletPass
    {
        return $request->attributes->get('walletPass');
    }

    private function assertPassType(string $passTypeId): void
    {
        abort_unless(hash_equals(AppleWalletConfig::fromConfig()->passTypeIdentifier(), $passTypeId), 404);
    }
}
