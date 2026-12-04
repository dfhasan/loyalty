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
        $locale = app()->getLocale();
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
            'locale' => $locale,
            'dir' => Locale::direction($locale),
            'locales' => Locale::SUPPORTED,
        ];
    }
}
