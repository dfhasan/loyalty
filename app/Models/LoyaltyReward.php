<?php

namespace App\Models;

use App\Enums\RewardStatus;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Translatable\HasTranslations;

class LoyaltyReward extends Model
{
    use BelongsToBusiness, HasTranslations;

    public array $translatable = ['title'];

    protected $fillable = [
        'business_id', 'card_id', 'program_id', 'title', 'status', 'issued_transaction_id', 'expires_at', 'redeemed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => RewardStatus::class,
            'expires_at' => 'datetime',
            'redeemed_at' => 'datetime',
        ];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(LoyaltyCard::class, 'card_id')->withoutGlobalScope('business')->withTrashed();
    }

    /** Available and not past its expiry. */
    public function scopeRedeemable(Builder $query): void
    {
        $query->where('status', RewardStatus::Available)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function isRedeemable(): bool
    {
        return $this->status === RewardStatus::Available && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
