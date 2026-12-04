<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'locale'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The user's employment. Loaded without the tenant scope: the scope itself
     * depends on this relation, so scoping it would recurse.
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class)->withoutGlobalScope('business');
    }

    public function currentBusinessId(): ?int
    {
        return $this->employee?->business_id;
    }

    public function business(): ?Business
    {
        return $this->employee?->business()->first();
    }

    public function isPlatformAdmin(): bool
    {
        return (bool) $this->is_platform_admin;
    }

    /** Default locale of the business this user works for, if any. */
    public function businessDefaultLocale(): ?string
    {
        return $this->employee ? Business::whereKey($this->employee->business_id)->value('default_locale') : null;
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
        ];
    }
}
