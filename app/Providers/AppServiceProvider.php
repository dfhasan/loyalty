<?php

namespace App\Providers;

use App\Enums\BusinessRole;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        $this->defineGates();
    }

    private function defineGates(): void
    {
        $role = fn (User $user): ?BusinessRole => $user->employee?->role;

        Gate::define('scan', fn (User $user) => (bool) $user->employee?->canScan());
        Gate::define('manage-employees', fn (User $user) => (bool) $role($user)?->canManageEmployees());
        Gate::define('manage-branding', fn (User $user) => (bool) $role($user)?->canManageBranding());
        Gate::define('manage-programs', fn (User $user) => (bool) $role($user)?->canManagePrograms());
        Gate::define('manage-customers', fn (User $user) => (bool) $role($user)?->canManageCustomers());
        Gate::define('view-all-transactions', fn (User $user) => (bool) $role($user)?->canViewAllTransactions());
        Gate::define('view-audit', fn (User $user) => (bool) $role($user)?->canViewAudit());
        Gate::define('platform-admin', fn (User $user) => $user->isPlatformAdmin());
    }
}
