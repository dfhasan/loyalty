<?php

namespace App\Policies;

use App\Models\Business;
use App\Models\User;

class BusinessPolicy
{
    public function view(User $user, Business $business): bool
    {
        return $user->currentBusinessId() === $business->id || $user->isPlatformAdmin();
    }

    /** Branding and business settings: owners of this business only. */
    public function update(User $user, Business $business): bool
    {
        return $user->currentBusinessId() === $business->id
            && (bool) $user->employee?->role->canManageBranding();
    }
}
