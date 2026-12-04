<?php

namespace App\Providers;

use App\Enums\BusinessRole;
use App\Models\User;
use App\Services\Wallet\Apple\AppleWalletPlatform;
use App\Services\Wallet\Google\GoogleWalletPlatform;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Every wallet the sync job pushes card changes to.
        $this->app->tag([AppleWalletPlatform::class, GoogleWalletPlatform::class], 'wallet.platforms');
    }

    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        $this->defineGates();

        RateLimiter::for('scan', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->id ?: $request->ip()));
        // Public enrollment: 5 sign-ups per minute per IP keeps scripted spam out without bothering a busy counter.
        RateLimiter::for('enroll', fn (Request $request) => Limit::perMinute(5)->by('enroll:'.$request->ip()));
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
