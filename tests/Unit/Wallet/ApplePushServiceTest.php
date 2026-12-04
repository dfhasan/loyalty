<?php

namespace Tests\Unit\Wallet;

use App\Models\LoyaltyCard;
use App\Models\WalletDevice;
use App\Models\WalletDeviceRegistration;
use App\Models\WalletPass;
use App\Services\Wallet\Apple\ApplePassBuilder;
use App\Services\Wallet\Apple\ApplePushService;
use App\Services\Wallet\Apple\AppleWalletPlatform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\TestCertificates;
use Tests\TestCase;

class ApplePushServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        TestCertificates::configureApple();
        config(['wallet.apple.apns_host' => 'https://api.push.apple.com']);
    }

    private function registeredPass(array $pushTokens): WalletPass
    {
        $card = LoyaltyCard::factory()->create();
        $wallet = app(ApplePassBuilder::class)->walletPass($card);
        foreach ($pushTokens as $i => $token) {
            $device = WalletDevice::create(['device_library_identifier' => "device-{$i}", 'push_token' => $token]);
            WalletDeviceRegistration::create(['device_id' => $device->id, 'wallet_pass_id' => $wallet->id]);
        }

        return $wallet;
    }

    public function test_pushes_to_each_device_with_topic(): void
    {
        Http::fake(['api.push.apple.com/*' => Http::response('', 200)]);
        $wallet = $this->registeredPass(['aaa111', 'bbb222']);

        $this->assertSame(2, app(ApplePushService::class)->pushForPass($wallet));

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/3/device/aaa111')
            && $r->method() === 'POST'
            && $r->header('apns-topic')[0] === 'pass.test.loyalty'
            && $r->body() === '{}');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/3/device/bbb222'));
    }

    public function test_410_removes_registration(): void
    {
        Http::fake([
            'api.push.apple.com/3/device/gone' => Http::response(['reason' => 'Unregistered'], 410),
            'api.push.apple.com/*' => Http::response('', 200),
        ]);
        $wallet = $this->registeredPass(['gone', 'alive']);

        $this->assertSame(1, app(ApplePushService::class)->pushForPass($wallet));

        $this->assertSame(1, WalletDeviceRegistration::count());
        $this->assertFalse(WalletDevice::where('push_token', 'gone')->exists());
    }

    public function test_other_failures_are_recorded_not_thrown(): void
    {
        Http::fake(['api.push.apple.com/*' => Http::response(['reason' => 'BadCertificate'], 403)]);
        $wallet = $this->registeredPass(['aaa111']);

        $this->assertSame(0, app(ApplePushService::class)->pushForPass($wallet));
        $this->assertStringContainsString('BadCertificate', $wallet->fresh()->last_error);
        $this->assertSame(1, WalletDeviceRegistration::count());
    }

    public function test_sync_bumps_and_pushes(): void
    {
        Http::fake(['api.push.apple.com/*' => Http::response('', 200)]);
        $wallet = $this->registeredPass(['aaa111']);
        $wallet->forceFill(['last_updated_at' => now()->subDay()])->save();

        app(AppleWalletPlatform::class)->sync($wallet->card);

        $this->assertTrue($wallet->fresh()->last_updated_at->isToday());
        Http::assertSentCount(1);
    }
}
