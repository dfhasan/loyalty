<?php

namespace App\Services\Wallet\Apple;

use App\Exceptions\Wallet\WalletNotConfiguredException;
use App\Models\LoyaltyCard;
use App\Models\WalletPass;
use App\Services\Wallet\CardDesign;
use App\Services\Wallet\StripImageRenderer;
use App\Support\Branding\Contrast;
use App\Support\Locale;
use GdImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Builds a signed storeCard .pkpass for a loyalty card (spec §7, §10.1).
 *
 * All human-readable text is a key into en.lproj / ar.lproj pass.strings, so Wallet shows the
 * device's language. The business-entered program name, reward and terms are written into both
 * strings files, Arabic falling back to English when no translation was entered.
 */
class ApplePassBuilder
{
    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    public function __construct(private StripImageRenderer $strips) {}

    public function build(LoyaltyCard $card): string
    {
        $config = AppleWalletConfig::fromConfig();
        if (! $config->isConfigured()) {
            throw WalletNotConfiguredException::for('apple');
        }

        $card->loadMissing(['business', 'program']);
        $wallet = $this->walletPass($card, $config);
        $design = CardDesign::fromCard($card);

        $files = ['pass.json' => json_encode($this->passJson($card, $wallet, $config, $design), self::JSON)];
        $files += $this->images($card, $design);
        foreach (Locale::SUPPORTED as $locale) {
            $files["{$locale}.lproj/pass.strings"] = PassStrings::encode($this->strings($card, $locale));
        }

        return $config->signer()->package($files);
    }

    /** Find or create the Apple WalletPass row; the web-service token is minted once and reused. */
    public function walletPass(LoyaltyCard $card, ?AppleWalletConfig $config = null): WalletPass
    {
        $config ??= AppleWalletConfig::fromConfig();
        $wallet = WalletPass::firstOrCreate(
            ['card_id' => $card->id, 'platform' => WalletPass::APPLE],
            ['pass_type_identifier' => $config->passTypeIdentifier(), 'last_updated_at' => now()],
        );

        if (! $wallet->authentication_token_encrypted) {
            $token = Str::random(32);
            $wallet->forceFill([
                'authentication_token_hash' => hash('sha256', $token),
                'authentication_token_encrypted' => $token,
                'pass_type_identifier' => $config->passTypeIdentifier(),
            ])->save();
        }

        return $wallet;
    }

    private function passJson(LoyaltyCard $card, WalletPass $wallet, AppleWalletConfig $config, CardDesign $design): array
    {
        $program = $card->program;
        $business = $card->business;

        $pass = [
            'formatVersion' => 1,
            'passTypeIdentifier' => $config->passTypeIdentifier(),
            'teamIdentifier' => $config->teamIdentifier(),
            'serialNumber' => $card->serial,
            'authenticationToken' => $wallet->authentication_token_encrypted,
            'webServiceURL' => $config->webServiceUrl(),
            'organizationName' => $business->name ?: $config->organizationName(),
            'description' => 'DESCRIPTION',
            'logoText' => $business->name,
            'backgroundColor' => $this->rgb($design->background),
            'foregroundColor' => $this->rgb($design->foreground),
            'labelColor' => $this->rgb($design->label),
            'sharingProhibited' => true,
            'suppressStripShine' => true,
            'voided' => $this->isVoided($card),
            'storeCard' => [
                'headerFields' => $card->rewards_available > 0 ? [[
                    'key' => 'ready',
                    'label' => 'READY_LABEL',
                    'value' => (int) $card->rewards_available,
                    'changeMessage' => 'READY_CHANGE',
                ]] : [],
                // Empty on purpose: a storeCard primary field is drawn over the strip and would hide the stamps.
                'primaryFields' => [],
                'secondaryFields' => [
                    ['key' => 'stamps', 'label' => 'STAMPS_LABEL', 'value' => "{$card->stamps_count} / {$program->stamps_required}", 'changeMessage' => 'STAMPS_CHANGE'],
                    ['key' => 'reward', 'label' => 'REWARD_LABEL', 'value' => 'REWARD_VALUE', 'textAlignment' => 'PKTextAlignmentNatural'],
                ],
                'auxiliaryFields' => [
                    ['key' => 'progress', 'label' => 'PROGRESS_LABEL', 'value' => 'PROGRESS_VALUE'],
                ],
                'backFields' => $this->backFields($card),
            ],
            'barcodes' => [[
                'format' => 'PKBarcodeFormatQR',
                'message' => $card->qrToken(),
                'messageEncoding' => 'iso-8859-1',
                'altText' => $card->display_code,
            ]],
        ];

        if ($program->ends_at) {
            $pass['expirationDate'] = $program->ends_at->toIso8601String();
        }

        return $pass;
    }

    private function backFields(LoyaltyCard $card): array
    {
        $program = $card->program;
        $business = $card->business;
        $fields = [['key' => 'program', 'label' => 'PROGRAM_LABEL', 'value' => 'PROGRAM_VALUE']];

        if ($this->translated($program, 'reward_description', 'en') !== '') {
            $fields[] = ['key' => 'reward_details', 'label' => 'REWARD_LABEL', 'value' => 'REWARD_DESCRIPTION_VALUE'];
        }
        if ($program->reward_validity_days) {
            $fields[] = ['key' => 'reward_validity', 'label' => 'REWARD_VALIDITY_LABEL', 'value' => 'REWARD_VALIDITY_VALUE'];
        }
        if ($program->ends_at) {
            $fields[] = ['key' => 'valid_until', 'label' => 'VALID_UNTIL_LABEL', 'value' => $program->ends_at->toIso8601String(), 'dateStyle' => 'PKDateStyleMedium', 'timeStyle' => 'PKDateStyleNone'];
        }
        if ($this->translated($program, 'terms', 'en') !== '') {
            $fields[] = ['key' => 'terms', 'label' => 'TERMS_LABEL', 'value' => 'TERMS_VALUE'];
        }

        $contact = array_filter([$business->contact_phone, $business->contact_email]);
        if ($contact) {
            $fields[] = ['key' => 'contact', 'label' => 'CONTACT_LABEL', 'value' => implode("\n", $contact), 'dataDetectorTypes' => ['PKDataDetectorTypePhoneNumber', 'PKDataDetectorTypeLink']];
        }
        $fields[] = ['key' => 'card_code', 'label' => 'CARD_CODE_LABEL', 'value' => $card->display_code];

        return $fields;
    }

    /** @return array<string,string> */
    private function strings(LoyaltyCard $card, string $locale): array
    {
        $program = $card->program;
        $remaining = max(1, $program->stamps_required - $card->stamps_count);
        $t = fn (string $key, array $replace = []) => __($key, $replace, $locale);

        return [
            'DESCRIPTION' => $t('Loyalty card for :business', ['business' => $card->business->name]),
            'READY_LABEL' => $t('Rewards ready'),
            'READY_CHANGE' => $t('Rewards ready: %@'),
            'STAMPS_LABEL' => $t('Stamps'),
            'STAMPS_CHANGE' => $t('Stamps: %@'),
            'REWARD_LABEL' => $t('Reward'),
            'REWARD_VALUE' => $this->translated($program, 'reward_title', $locale),
            'PROGRESS_LABEL' => $t('Next reward'),
            'PROGRESS_VALUE' => $card->rewards_available > 0 && $card->stamps_count === 0
                ? $t('Show this card to redeem your reward')
                : trans_choice(':count more visit to your reward|:count more visits to your reward', $remaining, [], $locale),
            'PROGRAM_LABEL' => $t('Program'),
            'PROGRAM_VALUE' => $this->translated($program, 'name', $locale),
            'REWARD_DESCRIPTION_VALUE' => $this->translated($program, 'reward_description', $locale),
            'REWARD_VALIDITY_LABEL' => $t('Reward validity'),
            'REWARD_VALIDITY_VALUE' => $program->reward_validity_days
                ? trans_choice(':count day after it is earned|:count days after it is earned', (int) $program->reward_validity_days, [], $locale)
                : '',
            'VALID_UNTIL_LABEL' => $t('Valid until'),
            'TERMS_LABEL' => $t('Terms'),
            'TERMS_VALUE' => $this->translated($program, 'terms', $locale),
            'CONTACT_LABEL' => $t('Contact'),
            'CARD_CODE_LABEL' => $t('Card code'),
        ];
    }

    private function translated($program, string $attribute, string $locale): string
    {
        $value = (string) $program->getTranslation($attribute, $locale, false);

        return $value !== '' ? $value : (string) $program->getTranslation($attribute, Locale::DEFAULT, false);
    }

    private function isVoided(LoyaltyCard $card): bool
    {
        $program = $card->program;

        return $card->trashed() || ! $card->isActive() || ! $program || $program->trashed() || $program->hasEnded();
    }

    private function rgb(string $hex): string
    {
        [$r, $g, $b] = Contrast::rgb($hex);

        return "rgb({$r}, {$g}, {$b})";
    }

    // ---- images --------------------------------------------------------------------------------

    /** @return array<string,string> */
    private function images(LoyaltyCard $card, CardDesign $design): array
    {
        $business = $card->business;
        $files = [];

        $iconSource = $this->load($business->icon_path) ?? $this->load($business->logo_path);
        $logoSource = $this->load($business->logo_path);

        foreach ([1 => '', 2 => '@2x', 3 => '@3x'] as $scale => $suffix) {
            $files["icon{$suffix}.png"] = $this->png($iconSource
                ? $this->cover($iconSource, 29 * $scale, 29 * $scale, $design->background)
                : $this->defaultIcon($design, 29 * $scale));

            if ($logoSource) {
                $files["logo{$suffix}.png"] = $this->png($this->fitInside($logoSource, 160 * $scale, 50 * $scale));
            }

            $files["strip{$suffix}.png"] = $this->strips->render($design, $scale);
        }

        return $files;
    }

    private function load(?string $path): ?GdImage
    {
        if (! $path || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        return @imagecreatefromstring((string) Storage::disk('public')->get($path)) ?: null;
    }

    /** Square-crop and resize, flattening transparency onto the card background (icons have no alpha in Wallet's list view). */
    private function cover(GdImage $source, int $w, int $h, string $background): GdImage
    {
        $sw = imagesx($source);
        $sh = imagesy($source);
        $side = min($sw, $sh);

        $out = imagecreatetruecolor($w, $h);
        [$r, $g, $b] = Contrast::rgb($background);
        imagefill($out, 0, 0, imagecolorallocate($out, $r, $g, $b));
        imagealphablending($out, true);
        imagecopyresampled($out, $source, 0, 0, (int) (($sw - $side) / 2), (int) (($sh - $side) / 2), $w, $h, $side, $side);

        return $out;
    }

    private function fitInside(GdImage $source, int $maxW, int $maxH): GdImage
    {
        $sw = imagesx($source);
        $sh = imagesy($source);
        $ratio = min($maxW / $sw, $maxH / $sh);
        $w = max(1, (int) round($sw * $ratio));
        $h = max(1, (int) round($sh * $ratio));

        $out = imagecreatetruecolor($w, $h);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $source, 0, 0, 0, 0, $w, $h, $sw, $sh);

        return $out;
    }

    /** No uploaded icon: the stamp glyph on the brand background. */
    private function defaultIcon(CardDesign $design, int $size): GdImage
    {
        $out = imagecreatetruecolor($size, $size);
        [$r, $g, $b] = Contrast::rgb($design->background);
        imagefill($out, 0, 0, imagecolorallocate($out, $r, $g, $b));
        imagealphablending($out, true);

        $path = $design->customIconPath ?? resource_path("wallet/icons/{$design->icon}@3x.png");
        $glyph = $this->strips->tintedGlyph($path, (int) round($size * 0.62), $design->foreground);
        imagecopy($out, $glyph, (int) (($size - imagesx($glyph)) / 2), (int) (($size - imagesy($glyph)) / 2), 0, 0, imagesx($glyph), imagesy($glyph));

        return $out;
    }

    private function png(GdImage $image): string
    {
        imagesavealpha($image, true);
        ob_start();
        imagepng($image, null, 6);

        return (string) ob_get_clean();
    }
}
