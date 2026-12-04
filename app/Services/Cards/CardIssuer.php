<?php

namespace App\Services\Cards;

use App\Enums\CardStatus;
use App\Models\Customer;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Support\Cards\CardTokens;
use App\Support\Cards\DisplayCode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CardIssuer
{
    /** Idempotent: returns the existing card for (customer, program), restoring it if it was soft-deleted. */
    public function issue(Customer $customer, LoyaltyProgram $program): LoyaltyCard
    {
        if ($customer->business_id !== $program->business_id) {
            throw new InvalidArgumentException('Customer and program belong to different businesses.');
        }

        $existing = $this->existing($customer, $program);
        if ($existing) {
            return $existing;
        }

        $serial = (string) Str::uuid();
        $qr = CardTokens::generate();
        $public = CardTokens::generate();

        try {
            return LoyaltyCard::create([
                'business_id' => $program->business_id,
                'program_id' => $program->id,
                'customer_id' => $customer->id,
                'serial' => $serial,
                'qr_token_hash' => CardTokens::hash($qr),
                'qr_token_encrypted' => Crypt::encryptString($qr),
                'public_token_hash' => CardTokens::hash($public),
                'public_token_encrypted' => Crypt::encryptString($public),
                'display_code' => DisplayCode::fromSerial($serial),
                'status' => CardStatus::Active,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Concurrent enrollment of the same pair: the other request won.
            return $this->existing($customer, $program);
        }
    }

    private function existing(Customer $customer, LoyaltyProgram $program): ?LoyaltyCard
    {
        $card = LoyaltyCard::withoutGlobalScope('business')->withTrashed()
            ->where('program_id', $program->id)
            ->where('customer_id', $customer->id)
            ->first();

        if ($card?->trashed()) {
            $card->restore();
        }

        return $card;
    }
}
