<?php

namespace App\Models\Concerns;

use App\Models\Business;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Scopes every query to the signed-in user's business and stamps business_id on create.
 *
 * Fail closed: a signed-in user without a business (including platform admins) sees nothing;
 * platform views must call withoutGlobalScope('business') explicitly.
 * Guests (console, queue workers, public token pages, wallet web services) are not scoped:
 * those paths must look records up explicitly by token hash.
 */
trait BelongsToBusiness
{
    protected static function bootBelongsToBusiness(): void
    {
        static::addGlobalScope('business', function (Builder $query) {
            if (! Auth::hasUser()) {
                return;
            }

            $businessId = Auth::user()->currentBusinessId();

            $businessId
                ? $query->where($query->qualifyColumn('business_id'), $businessId)
                : $query->whereRaw('1 = 0');
        });

        static::creating(function ($model) {
            if (! $model->business_id && Auth::hasUser() && $businessId = Auth::user()->currentBusinessId()) {
                $model->business_id = $businessId;
            }
        });
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
