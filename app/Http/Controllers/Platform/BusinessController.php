<?php

namespace App\Http\Controllers\Platform;

use App\Enums\BusinessRole;
use App\Enums\TransactionType;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Employee;
use App\Models\LoyaltyTransaction;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform-admin oversight of every business. Tenant scopes are lifted explicitly on each
 * relation, because a platform admin belongs to no business.
 */
class BusinessController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');

        $businesses = $this->withCounts(Business::query())
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('slug', 'like', "%{$search}%")
                ->orWhere('contact_email', 'like', "%{$search}%")))
            ->when($status === 'suspended', fn (Builder $q) => $q->whereNotNull('suspended_at'))
            ->when($status === 'active', fn (Builder $q) => $q->whereNull('suspended_at'))
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Business $b) => $this->row($b));

        return Inertia::render('Platform/Businesses/Index', [
            'businesses' => $businesses,
            'filters' => ['search' => $search, 'status' => $status],
            'totals' => [
                'businesses' => Business::count(),
                'suspended' => Business::whereNotNull('suspended_at')->count(),
            ],
        ]);
    }

    public function show(Business $business): Response
    {
        $business = $this->withCounts(Business::query())->findOrFail($business->id);
        $tx = fn () => LoyaltyTransaction::withoutGlobalScope('business')->where('business_id', $business->id);

        return Inertia::render('Platform/Businesses/Show', [
            'business' => [
                ...$this->row($business),
                'contact_email' => $business->contact_email,
                'contact_phone' => $business->contact_phone,
                'default_locale' => $business->default_locale,
                'timezone' => $business->timezone,
                'logo_url' => $business->logoUrl(),
            ],
            'stats' => [
                'stamps_30d' => $tx()->where('type', TransactionType::Stamp->value)->where('created_at', '>=', now()->subDays(30))->count(),
                'redemptions_30d' => $tx()->where('type', TransactionType::RewardRedeemed->value)->where('created_at', '>=', now()->subDays(30))->count(),
                'last_activity_at' => $tx()->max('created_at'),
            ],
            'employees' => Employee::withoutGlobalScope('business')->with('user:id,name,email')
                ->where('business_id', $business->id)->orderBy('id')->get()
                ->map(fn (Employee $e) => [
                    'id' => $e->id,
                    'name' => $e->user?->name,
                    'email' => $e->user?->email,
                    'role' => $e->role->value,
                    'last_active_at' => $e->last_active_at?->toIso8601String(),
                ]),
        ]);
    }

    public function suspend(Business $business, AuditLogger $audit): RedirectResponse
    {
        if (! $business->isSuspended()) {
            $business->forceFill(['suspended_at' => now()])->save();
            $audit->logPlatform('business.suspended', $business, ['name' => $business->name]);
        }

        return back()->with('success', __(':business is suspended.', ['business' => $business->name]));
    }

    public function restore(Business $business, AuditLogger $audit): RedirectResponse
    {
        if ($business->isSuspended()) {
            $business->forceFill(['suspended_at' => null])->save();
            $audit->logPlatform('business.restored', $business, ['name' => $business->name]);
        }

        return back()->with('success', __(':business is active again.', ['business' => $business->name]));
    }

    private function withCounts(Builder $query): Builder
    {
        $unscoped = fn ($q) => $q->withoutGlobalScope('business');

        return $query->withCount([
            'customers' => $unscoped,
            'cards' => $unscoped,
            'programs' => $unscoped,
            'employees' => $unscoped,
        ]);
    }

    private function row(Business $b): array
    {
        $owner = Employee::withoutGlobalScope('business')->with('user:id,name,email')
            ->where('business_id', $b->id)->where('role', BusinessRole::Owner->value)->orderBy('id')->first();

        return [
            'id' => $b->id,
            'name' => $b->name,
            'slug' => $b->slug,
            'owner' => $owner?->user ? ['name' => $owner->user->name, 'email' => $owner->user->email] : null,
            'customers_count' => $b->customers_count,
            'cards_count' => $b->cards_count,
            'programs_count' => $b->programs_count,
            'employees_count' => $b->employees_count,
            'created_at' => $b->created_at?->toIso8601String(),
            'suspended_at' => $b->suspended_at?->toIso8601String(),
        ];
    }
}
