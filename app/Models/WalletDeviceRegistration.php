<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletDeviceRegistration extends Model
{
    protected $guarded = ['id'];

    public function device(): BelongsTo
    {
        return $this->belongsTo(WalletDevice::class, 'device_id');
    }

    public function walletPass(): BelongsTo
    {
        return $this->belongsTo(WalletPass::class, 'wallet_pass_id');
    }
}
