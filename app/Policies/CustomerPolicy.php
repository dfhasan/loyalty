<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

/** Owners and managers manage the customers of their own business; staff never see contact details. */
class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->employee?->role->canManageCustomers();
    }

    public function view(User $user, Customer $customer): bool
    {
        return $this->viewAny($user) && $customer->business_id === $user->currentBusinessId();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Customer $customer): bool
    {
        return $this->view($user, $customer);
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $this->view($user, $customer);
    }
}
