<?php

namespace Database\Factories;

use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LoyaltyProgramItem> */
class LoyaltyProgramItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'program_id' => LoyaltyProgram::factory(),
            'business_id' => fn (array $attrs) => LoyaltyProgram::withoutGlobalScopes()->find($attrs['program_id'])->business_id,
            'name' => ['en' => $this->faker->randomElement(['Haircut', 'Blow-dry', 'Coloring', 'Manicure'])],
            'is_active' => true,
        ];
    }
}
