<?php

namespace App\Enums;

/**
 * Fixed role set per business. Capability methods are the single source of truth
 * for Gates, Policies and the abilities shared with the UI.
 */
enum BusinessRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Staff = 'staff';

    public function canManageEmployees(): bool
    {
        return $this === self::Owner;
    }

    public function canManageBranding(): bool
    {
        return $this === self::Owner;
    }

    public function canViewAudit(): bool
    {
        return $this === self::Owner;
    }

    public function canManagePrograms(): bool
    {
        return $this !== self::Staff;
    }

    public function canManageCustomers(): bool
    {
        return $this !== self::Staff;
    }

    public function canViewAllTransactions(): bool
    {
        return $this !== self::Staff;
    }

    /** Role permits scanning; the employee's can_scan flag must also be true. */
    public function canScan(): bool
    {
        return true;
    }

    public function label(): string
    {
        return __(ucfirst($this->value));
    }
}
