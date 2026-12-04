<?php

namespace App\Http\Middleware;

use App\Support\Abilities;
use App\Support\Locale;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user?->only(['id', 'name', 'email', 'locale', 'email_verified_at']),
                'role' => $user?->employee?->role->value,
                'abilities' => fn () => Abilities::for($user),
                'business' => fn () => ($business = $user?->business()) ? [
                    'id' => $business->id,
                    'name' => $business->name,
                    'slug' => $business->slug,
                    'default_locale' => $business->default_locale,
                    'logo_url' => $business->logoUrl(),
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
            // Lazy: a controller may still pick the locale (the card page speaks the customer's language).
            'locale' => fn () => app()->getLocale(),
            'dir' => fn () => Locale::direction(app()->getLocale()),
            'locales' => Locale::SUPPORTED,
        ];
    }
}
