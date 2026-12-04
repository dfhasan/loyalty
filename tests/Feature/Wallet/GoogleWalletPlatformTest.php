<?php

namespace Tests\Feature\Wallet;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyReward;
use App\Models\WalletPass;
use App\Services\Wallet\Google\GoogleWalletPlatform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\TestCertificates;
use Tests\TestCase;

class GoogleWalletPlatformTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://walletobjects.googleapis.com/walletobjects/v1/';

    private string $issuer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->issuer = TestCertificates::configureGoogle()['issuer_id'];
    }

    private function fakeGoogle(bool $classExists = false, bool $objectExists = true): void
    {
        Http::fake(function (Request $request) use ($classExists, $objectExists) {
            $url = $request->url();
            if (str_starts_with($url, 'https://oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'test-access-token', 'expires_in' => 3600, 'token_type' => 'Bearer']);
            }
            $isClass = str_contains($url, '/loyaltyClass');
            $exists = $isClass ? $classExists : $objectExists;
            if ($request->method() === 'GET') {
                return $exists ? Http::response(['id' => 'x']) : Http::response(['error' => ['code' => 404, 'message' => 'not found']], 404);
            }

            return Http::response(['id' => 'x']);
        });
    }

    private function savedCard(): LoyaltyCard
    {
        $card = LoyaltyCard::factory()->create();
        WalletPass::create(['card_id' => $card->id, 'platform' => WalletPass::GOOGLE, 'google_object_id' => "{$this->issuer}.card_{$card->serial}"]);

        return $card;
    }

    public function test_sync_creates_class_then_patches_object(): void
    {
        $this->fakeGoogle(classExists: false, objectExists: true);
        $card = $this->savedCard();

        app(GoogleWalletPlatform::class)->sync($card);

        $classId = "{$this->issuer}.program_{$card->program_id}";
        $objectId = "{$this->issuer}.card_{$card->serial}";
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === self::API.'loyaltyClass' && $r['id'] === $classId);
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && $r->url() === self::API.'loyaltyObject/'.$objectId
            && $r->header('Authorization')[0] === 'Bearer test-access-token'
            && $r['loyaltyPoints']['balance']['string'] === '0 / 4');
        Http::assertNotSent(fn (Request $r) => $r->method() === 'POST' && str_contains($r->url(), 'loyaltyObject'));

        $this->assertNotNull(WalletPass::where('card_id', $card->id)->value('last_synced_at'));
    }

    public function test_sync_inserts_missing_object_and_patches_existing_class(): void
    {
        $this->fakeGoogle(classExists: true, objectExists: false);
        $card = $this->savedCard();

        app(GoogleWalletPlatform::class)->sync($card);

        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && str_contains($r->url(), 'loyaltyClass/'));
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === self::API.'loyaltyObject');
    }

    public function test_sync_skips_cards_never_saved_to_google(): void
    {
        Http::fake();
        app(GoogleWalletPlatform::class)->sync(LoyaltyCard::factory()->create());
        Http::assertNothingSent();
    }

    public function test_reward_notification_uses_text_and_notify(): void
    {
        $this->fakeGoogle(classExists: true);
        $card = $this->savedCard();
        $reward = LoyaltyReward::create([
            'business_id' => $card->business_id, 'card_id' => $card->id, 'program_id' => $card->program_id,
            'title' => ['en' => 'Free blow-dry'], 'status' => 'available',
        ]);

        app(GoogleWalletPlatform::class)->sendRewardMessage($card, $reward);

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->url() === self::API."loyaltyObject/{$this->issuer}.card_{$card->serial}/addMessage"
            && $r['message']['messageType'] === 'TEXT_AND_NOTIFY'
            && $r['message']['id'] === 'reward-'.$reward->id
            && str_contains($r['message']['body'], 'Free blow-dry'));
    }

    public function test_api_error_is_recorded_and_thrown(): void
    {
        Http::fake(fn (Request $r) => str_contains($r->url(), 'oauth2')
            ? Http::response(['access_token' => 't', 'expires_in' => 3600])
            : Http::response(['error' => ['code' => 403, 'message' => 'Issuer not approved']], 403));
        $card = $this->savedCard();

        try {
            app(GoogleWalletPlatform::class)->sync($card);
            $this->fail('expected RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Issuer not approved', $e->getMessage());
        }
        $this->assertStringContainsString('Issuer not approved', WalletPass::where('card_id', $card->id)->value('last_error'));
    }

    public function test_unconfigured_is_configured_false_and_route_503(): void
    {
        config(['wallet.google.issuer_id' => null]);
        $card = LoyaltyCard::factory()->create();

        $this->assertFalse(app(GoogleWalletPlatform::class)->isConfigured());
        $this->getJson("/c/{$card->publicToken()}/google")->assertStatus(503)->assertJsonPath('error.code', 'wallet_not_configured');
    }

    public function test_save_route_creates_object_and_redirects(): void
    {
        $this->fakeGoogle(classExists: true, objectExists: false);
        $card = LoyaltyCard::factory()->create();

        $location = $this->get("/c/{$card->publicToken()}/google")->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://pay.google.com/gp/v/save/', $location);

        $this->assertDatabaseHas('wallet_passes', ['card_id' => $card->id, 'platform' => 'google', 'google_object_id' => "{$this->issuer}.card_{$card->serial}"]);
    }

    public function test_class_logo_route_serves_png(): void
    {
        $card = LoyaltyCard::factory()->create();

        $response = $this->get("/img/logo/{$card->program_id}.png")->assertOk();
        $this->assertSame([660, 660], array_slice(getimagesizefromstring($response->getContent()), 0, 2));
    }
}
