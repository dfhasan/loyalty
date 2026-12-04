<?php

namespace App\Http\Resources;

use App\Models\LoyaltyProgram;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Translatable fields come back as {en, ar} so API clients can edit both languages.
 *
 * @mixin LoyaltyProgram
 */
class ProgramResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $t = fn (string $field) => (object) $this->getTranslations($field);

        return [
            'id' => $this->id,
            'name' => $t('name'),
            'description' => $t('description'),
            'reward_title' => $t('reward_title'),
            'reward_description' => $t('reward_description'),
            'terms' => $t('terms'),
            'stamps_required' => $this->stamps_required,
            'stamp_cooldown_minutes' => $this->stamp_cooldown_minutes,
            'max_stamps_per_day' => $this->max_stamps_per_day,
            'reward_validity_days' => $this->reward_validity_days,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'is_active' => (bool) $this->is_active,
            'background_color' => $this->background_color,
            'foreground_color' => $this->foreground_color,
            'label_color' => $this->label_color,
            'stamp_icon' => $this->stamp_icon,
            'items' => ProgramItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
