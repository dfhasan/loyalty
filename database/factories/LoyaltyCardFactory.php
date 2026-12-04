<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Support\Cards\CardTokens;
use App\Support\Cards\DisplayCode;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/** @extends Factory<LoyaltyCard> */
class LoyaltyCardFactory extends Factory
{
    public function definition(): array
    {
        $serial = (string) Str::uuid();
        $qr = CardTokens::generate();
        $public = CardTokens::generate();

        return [
            'program_id' => LoyaltyProgram::factory(),
            'business_id' => fn (array $attrs) => LoyaltyProgram::withoutGlobalScopes()->find($attrs['program_id'])->business_id,
            'customer_id' => fn (array $attrs) => Customer::factory()->create(['business_id' => $attrs['business_id']])->id,
            'serial' => $serial,
            'qr_token_hash' => CardTokens::hash($qr),
            'qr_token_encrypted' => Crypt::encryptString($qr),
            'public_token_hash' => CardTokens::hash($public),
            'public_token_encrypted' => Crypt::encryptString($public),
            'display_code' => DisplayCode::fromSerial($serial),
            'stamps_count' => 0,
            'rewards_available' => 0,
            'lifetime_stamps' => 0,
            'status' => 'active',
        ];
    }

    public function stamps(int $count): static
    {
        return $this->state(['stamps_count' => $count, 'lifetime_stamps' => $count]);
    }
}
