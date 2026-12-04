<?php

namespace App\Http\Middleware;

use App\Models\Business;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin area guard: the signed-in user must be an active employee of a business
 * (or a platform admin). Also records employee activity, at most every 5 minutes.
 */
class EnsureEmployee
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $employee = $user?->employee;

        if (! $employee && ! $user?->isPlatformAdmin()) {
            if ($request->expectsJson()) {
                return response()->json(['error' => ['code' => 'no_business', 'message' => __('Your account is not linked to a business.')]], 403);
            }

            return Inertia::render('Errors/NoBusiness')->toResponse($request)->setStatusCode(403);
        }

        if ($employee && ! $user->isPlatformAdmin() && Business::withTrashed()->whereKey($employee->business_id)->value('suspended_at')) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['error' => ['code' => 'business_suspended', 'message' => __('This business is suspended. Contact support.')]], 403);
            }

            return Inertia::render('Errors/BusinessSuspended')->toResponse($request)->setStatusCode(403);
        }

        if ($employee && Cache::add("employee-active:{$employee->id}", true, now()->addMinutes(5))) {
            $employee->forceFill(['last_active_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
