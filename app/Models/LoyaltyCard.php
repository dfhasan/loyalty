<?php

namespace App\Models;

use App\Enums\CardStatus;
use App\Models\Concerns\BelongsToBusiness;
use App\Support\Cards\CardTokens;
use Database\Factories\LoyaltyCardFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;

class LoyaltyCard extends Model
{
    /** @use HasFactory<LoyaltyCardFactory> */
    use BelongsToBusiness, HasFactory, SoftDeletes;

    protected $fillable = [
        'business_id', 'program_id', 'customer_id', 'serial', 'qr_token_hash', 'qr_token_encrypted',
        'public_token_hash', 'public_token_encrypted', 'display_code', 'stamps_count',
        'rewards_available', 'lifetime_stamps', 'status', 'last_stamped_at',
    ];

    protected $hidden = ['qr_token_hash', 'qr_token_encrypted', 'public_token_hash', 'public_token_encrypted'];

    protected $attributes = [
        'stamps_count' => 0,
        'rewards_available' => 0,
        'lifetime_stamps' => 0,
        'status' => 'active',
    ];

    protected function casts(): array
    {
        return [
            'status' => CardStatus::class,
            'stamps_count' => 'integer',
            'rewards_available' => 'integer',
            'lifetime_stamps' => 'integer',
            'last_stamped_at' => 'datetime',
        ];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class, 'program_id')->withoutGlobalScope('business')->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScope('business')->withTrashed();
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class)->withTrashed();
    }

    /** Unscoped: wallet sync jobs run without a signed-in user. */
    public function rewards(): HasMany
    {
        return $this->hasMany(LoyaltyReward::class, 'card_id')->withoutGlobalScope('business');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(LoyaltyTransaction::class, 'card_id')->withoutGlobalScope('business');
    }

    public function walletPasses(): HasMany
    {
        return $this->hasMany(WalletPass::class, 'card_id');
    }

    public function qrToken(): string
    {
        return Crypt::decryptString($this->qr_token_encrypted);
    }

    public function publicToken(): string
    {
        return Crypt::decryptString($this->public_token_encrypted);
    }

    /** Unscoped lookup by the secret printed in the QR code. Trashed cards are never found. */
    public static function findByQrToken(string $raw): ?self
    {
        return static::withoutGlobalScope('business')->where('qr_token_hash', CardTokens::hash($raw))->first();
    }

    /** Unscoped lookup by the customer's card-page link token. */
    public static function findByPublicToken(string $raw): ?self
    {
        return static::withoutGlobalScope('business')->where('public_token_hash', CardTokens::hash($raw))->first();
    }

    /** Issue a new QR secret; the old one stops resolving immediately. Returns the new raw token. */
    public function rotateQrToken(): string
    {
        $raw = CardTokens::generate();
        $this->forceFill([
            'qr_token_hash' => CardTokens::hash($raw),
            'qr_token_encrypted' => Crypt::encryptString($raw),
        ])->save();

        return $raw;
    }

    public function isActive(): bool
    {
        return $this->status === CardStatus::Active && ! $this->trashed();
    }
}
