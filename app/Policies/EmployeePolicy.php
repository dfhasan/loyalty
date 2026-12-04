<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;

class EmployeePolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->employee?->role->canManageEmployees();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Employee $employee): bool
    {
        return $this->viewAny($user) && $employee->business_id === $user->currentBusinessId();
    }

    public function delete(User $user, Employee $employee): bool
    {
        return $this->update($user, $employee) && $employee->user_id !== $user->id;
    }
}
