<?php

namespace App\Models;

use Database\Factories\BusinessFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Business extends Model
{
    /** @use HasFactory<BusinessFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'slug', 'logo_path', 'icon_path', 'stamp_icon_path', 'theme_preset',
        'background_color', 'foreground_color', 'label_color', 'stamp_icon',
        'default_locale', 'timezone', 'contact_email', 'contact_phone',
    ];

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    /** A URL-safe slug unique across businesses (soft-deleted included). Arabic-only names fall back to a random slug. */
    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug(Str::ascii($name)) ?: 'business-'.Str::lower(Str::random(6));
        if (strlen($base) < 3) {
            $base .= '-'.Str::lower(Str::random(4));
        }

        $slug = $base;
        $n = 2;
        while (static::withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$n}";
            $n++;
        }

        return $slug;
    }
}
