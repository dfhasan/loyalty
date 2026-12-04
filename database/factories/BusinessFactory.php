<?php

namespace Database\Factories;

use App\Models\Business;
use App\Support\Branding\ThemePresets;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Business> */
class BusinessFactory extends Factory
{
    public function definition(): array
    {
        $name = $this->faker->unique()->company();
        $preset = $this->faker->randomElement(ThemePresets::names());
        $colors = ThemePresets::get($preset);

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'theme_preset' => $preset,
            'background_color' => $colors['background'],
            'foreground_color' => $colors['foreground'],
            'label_color' => $colors['label'],
            'stamp_icon' => 'check',
            'default_locale' => 'en',
            'timezone' => 'UTC',
        ];
    }
}
