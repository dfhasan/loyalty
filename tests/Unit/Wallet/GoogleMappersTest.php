<?php

namespace Tests\Unit\Wallet;

use App\Enums\CardStatus;
use App\Models\LoyaltyCard;
use App\Services\Wallet\Google\GoogleLoyaltyClassMapper;
use App\Services\Wallet\Google\GoogleLoyaltyObjectMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestCertificates;
use Tests\TestCase;

class GoogleMappersTest extends TestCase
{
    use RefreshDatabase;

    private string $issuer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->issuer = TestCertificates::configureGoogle()['issuer_id'];
    }

    private function card(array $attributes = []): LoyaltyCard
    {
        $card = LoyaltyCard::factory()->create($attributes + ['stamps_count' => 2]);
        $card->program->update(['stamps_required' => 4]);
        $card->business->update(['default_locale' => 'en']);

        return $card->fresh();
    }

    public function test_object_mapping_values(): void
    {
        $card = $this->card(['rewards_available' => 1]);
        $object = app(GoogleLoyaltyObjectMapper::class)->map($card);

        $this->assertSame("{$this->issuer}.card_{$card->serial}", $object['id']);
        $this->assertSame("{$this->issuer}.program_{$card->program_id}", $object['classId']);
        $this->assertSame('ACTIVE', $object['state']);
        $this->assertSame('2 / 4', $object['loyaltyPoints']['balance']['string']);
        $this->assertSame(1, $object['secondaryLoyaltyPoints']['balance']['int']);
        $this->assertSame('QR_CODE', $object['barcode']['type']);
        $this->assertSame($card->qrToken(), $object['barcode']['value']);
        $this->assertSame($card->display_code, $object['barcode']['alternateText']);
        $this->assertStringEndsWith("/img/strip/{$card->serial}/3.png", $object['heroImage']['sourceUri']['uri']);
        $this->assertSame($card->customer->displayName(), $object['accountName']);
        $this->assertSame('reward', $object['textModulesData'][0]['id']);
    }

    public function test_trashed_card_object_inactive(): void
    {
        $card = $this->card();
        $card->delete();

        $this->assertSame('INACTIVE', app(GoogleLoyaltyObjectMapper::class)->map(LoyaltyCard::withTrashed()->find($card->id))['state']);
    }

    public function test_suspended_inactive_and_ended_program_expired(): void
    {
        $suspended = $this->card(['status' => CardStatus::Suspended]);
        $this->assertSame('INACTIVE', app(GoogleLoyaltyObjectMapper::class)->map($suspended)['state']);

        $ended = $this->card();
        $ended->program->update(['ends_at' => now()->subDay()]);
        $this->assertSame('EXPIRED', app(GoogleLoyaltyObjectMapper::class)->map($ended->fresh())['state']);
    }

    public function test_localized_strings_carry_arabic(): void
    {
        $card = $this->card();
        $card->program->setTranslation('reward_title', 'ar', 'تجفيف مجاني')->save();

        $header = app(GoogleLoyaltyObjectMapper::class)->map($card->fresh())['textModulesData'][0]['localizedHeader'];

        $this->assertSame('en', $header['defaultValue']['language']);
        $this->assertSame('Free blow-dry', $header['defaultValue']['value']);
        $this->assertSame('ar', $header['translatedValues'][0]['language']);
        $this->assertSame('تجفيف مجاني', $header['translatedValues'][0]['value']);
    }

    public function test_arabic_default_locale_puts_arabic_first(): void
    {
        $card = $this->card();
        $card->business->update(['default_locale' => 'ar']);
        $card->program->setTranslation('name', 'ar', 'بطاقة الولاء')->save();

        $name = app(GoogleLoyaltyClassMapper::class)->map($card->program->fresh())['programName'];

        $this->assertSame(['language' => 'ar', 'value' => 'بطاقة الولاء'], $name['defaultValue']);
        $this->assertSame('en', $name['translatedValues'][0]['language']);
    }

    public function test_class_mapping_values(): void
    {
        $card = $this->card();
        $class = app(GoogleLoyaltyClassMapper::class)->map($card->program);

        $this->assertSame("{$this->issuer}.program_{$card->program_id}", $class['id']);
        $this->assertSame($card->business->name, $class['issuerName']);
        $this->assertSame('UNDER_REVIEW', $class['reviewStatus']);
        $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/', $class['hexBackgroundColor']);
        $this->assertStringStartsWith('http', $class['programLogo']['sourceUri']['uri']);
        $this->assertArrayHasKey('defaultValue', $class['localizedIssuerName']);
    }
}
