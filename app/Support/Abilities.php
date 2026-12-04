<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** The boolean ability map shared with the UI (nav visibility); the server re-checks every action. */
final class Abilities
{
    public const MAP = [
        'scan' => 'scan',
        'manageCustomers' => 'manage-customers',
        'managePrograms' => 'manage-programs',
        'manageEmployees' => 'manage-employees',
        'manageBranding' => 'manage-branding',
        'viewAllTransactions' => 'view-all-transactions',
        'viewAudit' => 'view-audit',
        'platformAdmin' => 'platform-admin',
    ];

    /** @return array<string, bool> */
    public static function for(?User $user): array
    {
        $gate = $user ? Gate::forUser($user) : null;

        return array_map(fn (string $ability) => (bool) $gate?->allows($ability), self::MAP);
    }
}
