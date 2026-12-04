<?php

namespace Tests\Unit\Wallet;

use App\Models\LoyaltyCard;
use App\Services\Wallet\Google\GoogleSaveLinkFactory;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestCertificates;
use Tests\TestCase;

class GoogleSaveLinkFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_jwt_claims(): void
    {
        $google = TestCertificates::configureGoogle();
        $card = LoyaltyCard::factory()->create();

        $url = app(GoogleSaveLinkFactory::class)->make($card);

        $this->assertStringStartsWith('https://pay.google.com/gp/v/save/', $url);
        $jwt = substr($url, strlen('https://pay.google.com/gp/v/save/'));
        $claims = JWT::decode($jwt, new Key($google['public_key'], 'RS256'));

        $this->assertSame($google['client_email'], $claims->iss);
        $this->assertSame('google', $claims->aud);
        $this->assertSame('savetowallet', $claims->typ);
        $this->assertSame(['https://loyalty.test'], $claims->origins);
        $this->assertSame("{$google['issuer_id']}.card_{$card->serial}", $claims->payload->loyaltyObjects[0]->id);
        $this->assertEqualsWithDelta(time(), $claims->iat, 5);
    }
}
