<?php

namespace Database\Factories;

use App\Enums\BusinessRole;
use App\Models\Business;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Employee> */
class EmployeeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'user_id' => User::factory(),
            'email' => fn (array $attrs) => User::find($attrs['user_id'])?->email ?? $this->faker->unique()->safeEmail(),
            'role' => BusinessRole::Staff,
            'can_scan' => true,
            'accepted_at' => now(),
        ];
    }

    public function owner(): static
    {
        return $this->state(['role' => BusinessRole::Owner]);
    }

    public function manager(): static
    {
        return $this->state(['role' => BusinessRole::Manager]);
    }

    public function staff(): static
    {
        return $this->state(['role' => BusinessRole::Staff]);
    }

    public function invited(): static
    {
        return $this->state(['user_id' => null, 'accepted_at' => null, 'invited_at' => now()]);
    }
}
