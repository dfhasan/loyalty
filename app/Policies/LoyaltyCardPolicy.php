<?php

namespace App\Policies;

use App\Models\LoyaltyCard;
use App\Models\User;

/** Card management (adjust, rotate QR, suspend) follows customer management. */
class LoyaltyCardPolicy
{
    public function view(User $user, LoyaltyCard $card): bool
    {
        return (bool) $user->employee?->role->canManageCustomers() && $card->business_id === $user->currentBusinessId();
    }

    public function update(User $user, LoyaltyCard $card): bool
    {
        return $this->view($user, $card);
    }
}
