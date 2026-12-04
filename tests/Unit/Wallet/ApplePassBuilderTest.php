<?php

namespace Tests\Unit\Wallet;

use App\Models\LoyaltyCard;
use App\Models\WalletPass;
use App\Services\Wallet\Apple\ApplePassBuilder;
use App\Services\Wallet\Apple\PassStrings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestCertificates;
use Tests\TestCase;
use ZipArchive;

class ApplePassBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        TestCertificates::configureApple();
    }

    /** @return array<string,string> */
    private function unzip(string $bytes): array
    {
        $path = tempnam(sys_get_temp_dir(), 'pk');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive;
        $zip->open($path);
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            $files[$name] = $zip->getFromIndex($i);
        }
        $zip->close();

        return $files;
    }

    private function card(array $attributes = []): LoyaltyCard
    {
        $card = LoyaltyCard::factory()->create($attributes + ['stamps_count' => 2]);
        $card->program->update(['stamps_required' => 4]);

        return $card->fresh();
    }

    private function passJson(LoyaltyCard $card): array
    {
        return json_decode($this->unzip(app(ApplePassBuilder::class)->build($card))['pass.json'], true);
    }

    public function test_pass_json_fields(): void
    {
        $card = $this->card();
        $pass = $this->passJson($card);

        $this->assertSame(1, $pass['formatVersion']);
        $this->assertSame($card->serial, $pass['serialNumber']);
        $this->assertSame('pass.test.loyalty', $pass['passTypeIdentifier']);
        $this->assertSame('TESTTEAM01', $pass['teamIdentifier']);
        $this->assertSame($card->qrToken(), $pass['barcodes'][0]['message']);
        $this->assertSame('PKBarcodeFormatQR', $pass['barcodes'][0]['format']);
        $this->assertSame($card->display_code, $pass['barcodes'][0]['altText']);
        $this->assertSame('2 / 4', $pass['storeCard']['secondaryFields'][0]['value']);
        $this->assertSame([], $pass['storeCard']['primaryFields']);
        $this->assertStringEndsWith('/api/apple', $pass['webServiceURL']);
        $this->assertGreaterThanOrEqual(32, strlen($pass['authenticationToken']));
        $this->assertTrue($pass['sharingProhibited']);
        $this->assertMatchesRegularExpression('/^rgb\(\d+, \d+, \d+\)$/', $pass['backgroundColor']);
        $this->assertFalse($pass['voided']);
    }

    public function test_authentication_token_is_issued_once_and_stored_hashed(): void
    {
        $card = $this->card();
        $first = $this->passJson($card)['authenticationToken'];
        $second = $this->passJson($card)['authenticationToken'];

        $this->assertSame($first, $second);
        $wallet = WalletPass::where('card_id', $card->id)->where('platform', 'apple')->sole();
        $this->assertSame(hash('sha256', $first), $wallet->authentication_token_hash);
        $this->assertStringNotContainsString($first, (string) $wallet->getRawOriginal('authentication_token_encrypted'));
    }

    public function test_package_contains_required_files(): void
    {
        $files = $this->unzip(app(ApplePassBuilder::class)->build($this->card()));

        foreach (['pass.json', 'manifest.json', 'signature', 'icon.png', 'icon@2x.png', 'icon@3x.png', 'strip.png', 'strip@2x.png', 'strip@3x.png', 'en.lproj/pass.strings', 'ar.lproj/pass.strings'] as $name) {
            $this->assertArrayHasKey($name, $files, $name);
        }
        $this->assertSame([87, 87], array_slice(getimagesizefromstring($files['icon@3x.png']), 0, 2));
        $this->assertSame([1125, 369], array_slice(getimagesizefromstring($files['strip@3x.png']), 0, 2));
    }

    public function test_arabic_business_name_unescaped(): void
    {
        $card = $this->card();
        $card->business->update(['name' => 'صالون لوميير']);

        $raw = $this->unzip(app(ApplePassBuilder::class)->build($card->fresh()))['pass.json'];

        $this->assertStringContainsString('صالون لوميير', $raw);
        $this->assertStringNotContainsString(chr(92).'u0635', $raw); // no JSON \uXXXX escapes
        $this->assertStringNotContainsString('\/', $raw);
    }

    public function test_ar_lproj_strings_are_utf16_with_bom(): void
    {
        $card = $this->card();
        $card->program->setTranslation('reward_title', 'ar', 'تصفيف مجاني')->save();

        $files = $this->unzip(app(ApplePassBuilder::class)->build($card->fresh()));
        $ar = $files['ar.lproj/pass.strings'];

        $this->assertSame("\xFF\xFE", substr($ar, 0, 2));
        $decoded = mb_convert_encoding(substr($ar, 2), 'UTF-8', 'UTF-16LE');
        $this->assertStringContainsString('"READY_LABEL" =', $decoded);
        $this->assertStringContainsString('"REWARD_VALUE" = "تصفيف مجاني";', $decoded);

        $en = mb_convert_encoding(substr($files['en.lproj/pass.strings'], 2), 'UTF-8', 'UTF-16LE');
        $this->assertStringContainsString('"REWARD_VALUE" = "Free blow-dry";', $en);
        $this->assertStringContainsString('"PROGRESS_VALUE" = "2 more visits to your reward";', $en);
    }

    public function test_arabic_reward_falls_back_to_english(): void
    {
        $card = $this->card();
        $card->program->forgetTranslation('reward_title', 'ar')->save();

        $files = $this->unzip(app(ApplePassBuilder::class)->build($card->fresh()));
        $ar = mb_convert_encoding(substr($files['ar.lproj/pass.strings'], 2), 'UTF-8', 'UTF-16LE');

        $this->assertStringContainsString('"REWARD_VALUE" = "Free blow-dry";', $ar);
    }

    public function test_strings_escape_quotes_and_newlines(): void
    {
        $out = mb_convert_encoding(substr(PassStrings::encode(['A' => "Say \"hi\"\nnow \\ ok"]), 2), 'UTF-8', 'UTF-16LE');

        $this->assertSame('"A" = "Say \"hi\"\nnow \\\\ ok";'."\n", $out);
    }

    public function test_header_ready_only_when_reward_available(): void
    {
        $this->assertSame([], $this->passJson($this->card())['storeCard']['headerFields']);

        $header = $this->passJson($this->card(['rewards_available' => 1]))['storeCard']['headerFields'];
        $this->assertSame('ready', $header[0]['key']);
        $this->assertSame(1, $header[0]['value']);
        $this->assertSame('READY_CHANGE', $header[0]['changeMessage']);
    }

    public function test_voided_when_card_trashed(): void
    {
        $card = $this->card();
        $card->delete();

        $this->assertTrue($this->passJson(LoyaltyCard::withTrashed()->find($card->id))['voided']);
    }

    public function test_voided_and_expiry_when_program_ended(): void
    {
        $card = $this->card();
        $card->program->update(['ends_at' => now()->subDay()]);

        $pass = $this->passJson($card->fresh());
        $this->assertTrue($pass['voided']);
        $this->assertSame($card->program->fresh()->ends_at->toIso8601String(), $pass['expirationDate']);
    }
}
