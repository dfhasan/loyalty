<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CardResource;
use App\Models\LoyaltyCard;
use App\Services\Cards\CardManager;

class CardController extends Controller
{
    public function show(LoyaltyCard $card): CardResource
    {
        $this->authorize('view', $card);

        return CardResource::make($card->load(['program', 'customer']));
    }

    /** The new token is not returned: it only reaches the customer through their pass and card page. */
    public function rotateQr(LoyaltyCard $card, CardManager $cards): CardResource
    {
        $this->authorize('update', $card);
        $cards->rotateQr($card);

        return CardResource::make($card->load(['program', 'customer']));
    }
}
