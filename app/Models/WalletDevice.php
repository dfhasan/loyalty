<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WalletDevice extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['push_token'];

    public function registrations(): HasMany
    {
        return $this->hasMany(WalletDeviceRegistration::class, 'device_id');
    }
}
