<?php

namespace App\Services\Wallet\Google;

use App\Models\LoyaltyProgram;
use App\Services\Wallet\CardDesign;

/** One Google loyalty class per program (spec §8). */
class GoogleLoyaltyClassMapper
{
    public function map(LoyaltyProgram $program): array
    {
        $config = GoogleWalletConfig::fromConfig();
        $business = $program->business;
        $locale = $business->default_locale ?: 'en';
        $design = CardDesign::preview($program, 0);

        return [
            'id' => $config->classId($program),
            'issuerName' => $business->name,
            'localizedIssuerName' => LocalizedString::make(['en' => $business->name, 'ar' => $business->name], $locale),
            'programName' => LocalizedString::attribute($program, 'name', $locale),
            'programLogo' => [
                'sourceUri' => ['uri' => route('img.logo', ['program' => $program->id])],
                'contentDescription' => LocalizedString::make(['en' => $business->name, 'ar' => $business->name], $locale),
            ],
            'hexBackgroundColor' => $design->background,
            'reviewStatus' => 'UNDER_REVIEW',
            'multipleDevicesAndHoldersAllowedStatus' => 'ONE_USER_ALL_DEVICES',
        ];
    }
}
