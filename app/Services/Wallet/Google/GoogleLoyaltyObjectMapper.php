<?php

namespace App\Services\Wallet\Google;

use App\Models\LoyaltyCard;
use App\Services\Wallet\CardDesign;

/** One Google loyalty object per card (spec §8). Text is localized for the business's default language plus the other. */
class GoogleLoyaltyObjectMapper
{
    public function map(LoyaltyCard $card): array
    {
        $config = GoogleWalletConfig::fromConfig();
        $card->loadMissing(['business', 'program', 'customer']);
        $program = $card->program;
        $locale = $card->business->default_locale ?: 'en';
        $remaining = max(1, $program->stamps_required - $card->stamps_count);

        $progress = [];
        foreach (\App\Support\Locale::SUPPORTED as $l) {
            $progress[$l] = $card->rewards_available > 0 && $card->stamps_count === 0
                ? __('Show this card to redeem your reward', [], $l)
                : trans_choice(':count more visit to your reward|:count more visits to your reward', $remaining, [], $l);
        }

        $rewardTitle = LocalizedString::attribute($program, 'reward_title', $locale);
        $rewardBody = LocalizedString::attribute($program, 'reward_description', $locale);
        if ($rewardBody['defaultValue']['value'] === '') {
            $rewardBody = LocalizedString::make($progress, $locale);
        }

        $object = [
            'id' => $config->objectId($card),
            'classId' => $config->classId($program),
            'state' => $this->state($card),
            'accountId' => $card->display_code,
            'accountName' => $card->customer?->displayName() ?? $card->display_code,
            'hexBackgroundColor' => CardDesign::fromCard($card)->background,
            'loyaltyPoints' => [
                'label' => __('Stamps', [], $locale),
                'localizedLabel' => LocalizedString::trans('Stamps', $locale),
                'balance' => ['string' => "{$card->stamps_count} / {$program->stamps_required}"],
            ],
            'secondaryLoyaltyPoints' => [
                'label' => __('Rewards ready', [], $locale),
                'localizedLabel' => LocalizedString::trans('Rewards ready', $locale),
                'balance' => ['int' => (int) $card->rewards_available],
            ],
            'barcode' => [
                'type' => 'QR_CODE',
                'value' => $card->qrToken(),
                'alternateText' => $card->display_code,
            ],
            'heroImage' => [
                'sourceUri' => ['uri' => route('img.strip', ['serial' => $card->serial, 'scale' => 3])],
                'contentDescription' => LocalizedString::make($progress, $locale),
            ],
            'textModulesData' => [[
                'id' => 'reward',
                'header' => $rewardTitle['defaultValue']['value'],
                'body' => $rewardBody['defaultValue']['value'],
                'localizedHeader' => $rewardTitle,
                'localizedBody' => $rewardBody,
            ]],
        ];

        if ($program->ends_at) {
            $object['validTimeInterval'] = ['end' => ['date' => $program->ends_at->toIso8601String()]];
        }

        return $object;
    }

    private function state(LoyaltyCard $card): string
    {
        $program = $card->program;
        if ($card->trashed() || ! $card->isActive()) {
            return 'INACTIVE';
        }
        if (! $program || $program->trashed() || $program->hasEnded()) {
            return 'EXPIRED';
        }

        return 'ACTIVE';
    }
}
