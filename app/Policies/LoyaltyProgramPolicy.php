<?php

namespace App\Policies;

use App\Models\LoyaltyProgram;
use App\Models\User;

/** Owners and managers manage programs of their own business. */
class LoyaltyProgramPolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->employee?->role->canManagePrograms();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, LoyaltyProgram $program): bool
    {
        return $this->viewAny($user) && $program->business_id === $user->currentBusinessId();
    }

    public function delete(User $user, LoyaltyProgram $program): bool
    {
        return $this->update($user, $program);
    }
}
