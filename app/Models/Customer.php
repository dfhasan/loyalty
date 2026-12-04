<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use BelongsToBusiness, HasFactory, SoftDeletes;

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
