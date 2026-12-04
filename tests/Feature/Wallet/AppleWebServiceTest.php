<?php

namespace Tests\Feature\Wallet;

use App\Models\LoyaltyCard;
use App\Models\WalletDevice;
use App\Models\WalletDeviceRegistration;
use App\Models\WalletPass;
use App\Services\Wallet\Apple\ApplePassBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\TestCertificates;
use Tests\TestCase;
use ZipArchive;

class AppleWebServiceTest extends TestCase
{
    use RefreshDatabase;

    private const PASS_TYPE = 'pass.test.loyalty';

    protected function setUp(): void
    {
        parent::setUp();
        TestCertificates::configureApple();
    }

    /** @return array{LoyaltyCard, WalletPass, string} */
    private function pass(): array
    {
        $card = LoyaltyCard::factory()->create();
        $wallet = app(ApplePassBuilder::class)->walletPass($card);

        return [$card, $wallet, $wallet->authentication_token_encrypted];
    }

    private function auth(string $token): array
    {
        return ['Authorization' => 'ApplePass '.$token];
    }

    private function registerUrl(string $device, string $serial): string
    {
        return "/api/apple/v1/devices/{$device}/registrations/".self::PASS_TYPE."/{$serial}";
    }

    private function register(string $device, LoyaltyCard $card, string $token, string $push = 'push-token-1')
    {
        return $this->postJson($this->registerUrl($device, $card->serial), ['pushToken' => $push], $this->auth($token));
    }

    public function test_register_requires_valid_token(): void
    {
        [$card, , $token] = $this->pass();

        $this->register('device-1', $card, 'wrong-token-wrong-token-wrong-tok')->assertStatus(401);
        $this->postJson($this->registerUrl('device-1', $card->serial), ['pushToken' => 'x'])->assertStatus(401);
        $this->register('device-1', $card, $token)->assertStatus(201);
        $this->register('device-1', $card, $token, 'push-token-2')->assertStatus(200);

        $this->assertSame('push-token-2', WalletDevice::where('device_library_identifier', 'device-1')->value('push_token'));
        $this->assertSame(1, WalletDeviceRegistration::count());
    }

    public function test_token_of_another_pass_is_rejected(): void
    {
        [$card] = $this->pass();
        [, , $otherToken] = $this->pass();

        $this->register('device-1', $card, $otherToken)->assertStatus(401);
    }

    public function test_wrong_pass_type_is_404(): void
    {
        [$card, , $token] = $this->pass();

        $this->postJson("/api/apple/v1/devices/d/registrations/pass.other/{$card->serial}", ['pushToken' => 'x'], $this->auth($token))->assertNotFound();
    }

    public function test_updated_since_filters_serials(): void
    {
        [$first, $firstPass, $firstToken] = $this->pass();
        [$second, $secondPass, $secondToken] = $this->pass();
        $this->register('device-1', $first, $firstToken)->assertStatus(201);
        $this->register('device-1', $second, $secondToken)->assertStatus(201);

        $t1 = Carbon::parse('2026-12-01 10:00:00');
        $t2 = Carbon::parse('2026-12-01 11:00:00');
        $t3 = Carbon::parse('2026-12-01 12:00:00');
        $firstPass->forceFill(['last_updated_at' => $t1])->save();
        $secondPass->forceFill(['last_updated_at' => $t3])->save();

        $url = '/api/apple/v1/devices/device-1/registrations/'.self::PASS_TYPE;

        $this->getJson($url)->assertOk()->assertJsonCount(2, 'serialNumbers');

        $this->getJson($url.'?passesUpdatedSince='.$t2->timestamp)
            ->assertOk()
            ->assertExactJson(['serialNumbers' => [$second->serial], 'lastUpdated' => (string) $t3->timestamp]);

        $this->get($url.'?passesUpdatedSince='.$t3->timestamp)->assertNoContent();
        $this->get('/api/apple/v1/devices/unknown/registrations/'.self::PASS_TYPE)->assertNoContent();
    }

    public function test_latest_pass_honors_if_modified_since(): void
    {
        [$card, $wallet, $token] = $this->pass();
        $wallet->forceFill(['last_updated_at' => Carbon::parse('2026-12-01 10:00:00')])->save();
        $url = '/api/apple/v1/passes/'.self::PASS_TYPE.'/'.$card->serial;

        $response = $this->get($url, $this->auth($token))->assertOk();
        $this->assertSame('application/vnd.apple.pkpass', $response->headers->get('Content-Type'));
        $this->assertSame('Tue, 01 Dec 2026 10:00:00 GMT', $response->headers->get('Last-Modified'));

        $this->get($url, $this->auth($token) + ['If-Modified-Since' => 'Tue, 01 Dec 2026 10:00:00 GMT'])->assertStatus(304);
        $this->get($url, $this->auth($token) + ['If-Modified-Since' => 'Tue, 01 Dec 2026 09:00:00 GMT'])->assertOk();
        $this->get($url, $this->auth('nope'))->assertStatus(401);
    }

    public function test_trashed_card_returns_voided_pass(): void
    {
        [$card, , $token] = $this->pass();
        $card->delete();

        $response = $this->get('/api/apple/v1/passes/'.self::PASS_TYPE.'/'.$card->serial, $this->auth($token))->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'pk');
        file_put_contents($path, $response->getContent());
        $zip = new ZipArchive;
        $zip->open($path);
        $this->assertTrue(json_decode($zip->getFromName('pass.json'), true)['voided']);
        $zip->close();
    }

    public function test_unregister_removes_registration(): void
    {
        [$card, , $token] = $this->pass();
        $this->register('device-1', $card, $token)->assertStatus(201);

        $this->deleteJson($this->registerUrl('device-1', $card->serial), [], $this->auth($token))->assertOk();

        $this->assertSame(0, WalletDeviceRegistration::count());
        $this->assertSame(0, WalletDevice::count());
    }

    public function test_log_endpoint_accepts_messages(): void
    {
        $this->postJson('/api/apple/v1/log', ['logs' => ['Something happened']])->assertOk();
    }
}
