<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per card per wallet platform. Not tenant-scoped: Apple's web service and the sync jobs
 * reach it without a signed-in user; access always goes through the card or an auth token.
 */
class WalletPass extends Model
{
    public const APPLE = 'apple';

    public const GOOGLE = 'google';

    protected $guarded = ['id'];

    protected $hidden = ['authentication_token_hash', 'authentication_token_encrypted'];

    protected function casts(): array
    {
        return [
            'authentication_token_encrypted' => 'encrypted',
            'last_updated_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(LoyaltyCard::class, 'card_id')->withoutGlobalScope('business')->withTrashed();
    }

    public function registrations(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WalletDeviceRegistration::class, 'wallet_pass_id');
    }

    /** Bump the version Apple devices compare against (passesUpdatedSince / If-Modified-Since). */
    public function markUpdated(): void
    {
        $this->forceFill(['last_updated_at' => now()])->save();
    }
}
