<?php

namespace Tests\Feature;

use App\Models\LoyaltyCard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestCertificates;
use Tests\TestCase;

class ApplePassDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_unconfigured_download_returns_503_envelope(): void
    {
        config(['wallet.apple.certificate_path' => null]);
        $card = LoyaltyCard::factory()->create();

        $this->getJson("/c/{$card->publicToken()}/apple.pkpass")
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'wallet_not_configured');

        $this->get("/c/{$card->publicToken()}/apple.pkpass")->assertStatus(503);
    }

    public function test_download_has_pkpass_mime(): void
    {
        TestCertificates::configureApple();
        $card = LoyaltyCard::factory()->create();

        $response = $this->get("/c/{$card->publicToken()}/apple.pkpass")->assertOk();

        $this->assertSame('application/vnd.apple.pkpass', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('PK', $response->getContent());
    }

    public function test_unknown_or_trashed_card_is_404(): void
    {
        TestCertificates::configureApple();
        $this->get('/c/'.str_repeat('a', 43).'/apple.pkpass')->assertNotFound();

        $card = LoyaltyCard::factory()->create();
        $token = $card->publicToken();
        $card->delete();
        $this->get("/c/{$token}/apple.pkpass")->assertNotFound();
    }
}
