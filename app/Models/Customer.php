<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Support\Locale;
use Database\Factories\CustomerFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Customer extends Model implements HasLocalePreference
{
    /** @use HasFactory<CustomerFactory> */
    use BelongsToBusiness, HasFactory, Notifiable, SoftDeletes;

    /** Mail goes out in the customer's language, else the business's default. */
    public function preferredLocale(): ?string
    {
        if (Locale::isSupported($this->locale)) {
            return $this->locale;
        }
        $default = Business::withTrashed()->whereKey($this->business_id)->value('default_locale');

        return Locale::isSupported($default) ? $default : Locale::DEFAULT;
    }

    protected $fillable = ['business_id', 'name', 'email', 'phone', 'locale', 'marketing_consent'];

    protected function casts(): array
    {
        return ['marketing_consent' => 'boolean'];
    }

    public function cards(): HasMany
    {
        return $this->hasMany(LoyaltyCard::class);
    }

    /** "Sarah K." — what staff see on the scanner; never contact details. */
    public function displayName(): string
    {
        $parts = preg_split('/\s+/u', trim($this->name)) ?: [];
        $first = $parts[0] ?? '';
        $last = count($parts) > 1 ? end($parts) : '';

        return trim($first.($last !== '' ? ' '.Str::upper(Str::substr($last, 0, 1)).'.' : ''));
    }
}
