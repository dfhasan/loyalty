<?php

namespace App\Models;

use App\Enums\BusinessRole;
use App\Models\Concerns\BelongsToBusiness;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use BelongsToBusiness, HasFactory, SoftDeletes;

    protected $fillable = [
        'business_id', 'user_id', 'email', 'role', 'can_scan', 'last_active_at',
        'invitation_token_hash', 'invited_at', 'accepted_at',
    ];

    protected $hidden = ['invitation_token_hash'];

    protected function casts(): array
    {
        return [
            'role' => BusinessRole::class,
            'can_scan' => 'boolean',
            'last_active_at' => 'datetime',
            'invited_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function canScan(): bool
    {
        return $this->can_scan && $this->role->canScan();
    }
}
