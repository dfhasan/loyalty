<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\LoyaltyProgram;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LoyaltyProgram> */
class LoyaltyProgramFactory extends Factory
{
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'name' => ['en' => 'Loyalty Card', 'ar' => 'بطاقة الولاء'],
            'reward_title' => ['en' => 'Free blow-dry', 'ar' => 'تجفيف شعر مجاني'],
            'reward_description' => ['en' => 'Collect 4 stamps and enjoy a free blow-dry.'],
            'stamps_required' => 4,
            'starts_at' => null,
            'ends_at' => null,
            'is_active' => true,
            'stamp_cooldown_minutes' => 60,
            'max_stamps_per_day' => null,
            'reward_validity_days' => null,
        ];
    }

    public function noCooldown(): static
    {
        return $this->state(['stamp_cooldown_minutes' => 0]);
    }
}
