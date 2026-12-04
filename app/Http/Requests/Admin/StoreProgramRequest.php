<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesCardColors;
use App\Models\LoyaltyProgram;
use App\Services\Wallet\CardDesign;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreProgramRequest extends FormRequest
{
    use ValidatesCardColors;

    public function authorize(): bool
    {
        return $this->user()->can('create', LoyaltyProgram::class);
    }

    public function rules(): array
    {
        $text = fn (int $max, bool $required = false) => [
            'en' => [$required ? 'required' : 'nullable', 'string', "max:{$max}"],
            'ar' => ['nullable', 'string', "max:{$max}"],
        ];
        $custom = ! $this->boolean('use_business_colors');

        $rules = [
            'stamps_required' => ['required', 'integer', 'min:1', 'max:50'],
            'stamp_cooldown_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'max_stamps_per_day' => ['nullable', 'integer', 'min:1', 'max:50'],
            'reward_validity_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at', 'after:now'],
            'is_active' => ['required', 'boolean'],
            'use_business_colors' => ['required', 'boolean'],
            'background_color' => [Rule::requiredIf($custom), 'nullable', self::HEX],
            'foreground_color' => [Rule::requiredIf($custom), 'nullable', self::HEX],
            'label_color' => [Rule::requiredIf($custom), 'nullable', self::HEX],
            'stamp_icon' => ['nullable', Rule::in(CardDesign::ICONS)],
        ];

        foreach (['name' => [120, true], 'description' => [500, false], 'reward_title' => [120, true], 'reward_description' => [500, false], 'terms' => [2000, false]] as $field => [$max, $required]) {
            $rules[$field] = [$required ? 'required' : 'nullable', 'array'];
            foreach ($text($max, $required) as $locale => $rule) {
                $rules["{$field}.{$locale}"] = $rule;
            }
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if (! $this->boolean('use_business_colors')) {
                $this->guardContrast($v, $this->input('background_color'), [
                    'foreground_color' => $this->input('foreground_color'),
                    'label_color' => $this->input('label_color'),
                ]);
            }
        }];
    }

    public function attributes(): array
    {
        return [
            'name.en' => __('Program name (English)'),
            'reward_title.en' => __('Reward (English)'),
            'ends_at' => __('End date'),
        ];
    }

    /** Validated data in model shape: empty translations dropped, colours nulled when inheriting. */
    public function programData(): array
    {
        $data = $this->safe()->except('use_business_colors');
        foreach (['name', 'description', 'reward_title', 'reward_description', 'terms'] as $field) {
            $data[$field] = array_filter($data[$field] ?? [], fn ($value) => filled($value));
        }
        if ($this->boolean('use_business_colors')) {
            $data['background_color'] = $data['foreground_color'] = $data['label_color'] = null;
        }

        return $data;
    }
}
