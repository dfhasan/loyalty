<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Carbon\CarbonInterface;
use Database\Factories\LoyaltyProgramFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Translatable\HasTranslations;

class LoyaltyProgram extends Model
{
    /** @use HasFactory<LoyaltyProgramFactory> */
    use BelongsToBusiness, HasFactory, HasTranslations, SoftDeletes;

    public array $translatable = ['name', 'description', 'reward_title', 'reward_description', 'terms'];

    protected $fillable = [
        'business_id', 'name', 'description', 'reward_title', 'reward_description', 'terms',
        'stamps_required', 'starts_at', 'ends_at', 'is_active', 'stamp_cooldown_minutes',
        'max_stamps_per_day', 'reward_validity_days', 'background_color', 'foreground_color',
        'label_color', 'stamp_icon',
    ];

    protected $attributes = [
        'is_active' => true,
        'stamp_cooldown_minutes' => 60,
    ];

    protected function casts(): array
    {
        return [
            'stamps_required' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'stamp_cooldown_minutes' => 'integer',
            'max_stamps_per_day' => 'integer',
            'reward_validity_days' => 'integer',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(LoyaltyProgramItem::class, 'program_id');
    }

    public function cards(): HasMany
    {
        return $this->hasMany(LoyaltyCard::class, 'program_id');
    }

    public function isRunning(?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return $this->is_active
            && ($this->starts_at === null || $this->starts_at->lte($at))
            && ($this->ends_at === null || $this->ends_at->gt($at));
    }

    public function hasEnded(?CarbonInterface $at = null): bool
    {
        return $this->ends_at !== null && $this->ends_at->lte($at ?? now());
    }
}
