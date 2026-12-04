<?php

namespace App\Http\Middleware;

use App\Support\Locale;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolution order: user preference → session → business default → Accept-Language → en.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale($this->resolve($request));

        return $next($request);
    }

    private function resolve(Request $request): string
    {
        $user = $request->user();

        $candidates = [
            $user?->locale,
            $request->hasSession() ? $request->session()->get('locale') : null,
            $user?->businessDefaultLocale(),
            $request->getPreferredLanguage(Locale::SUPPORTED),
        ];

        foreach ($candidates as $candidate) {
            if (Locale::isSupported($candidate)) {
                return $candidate;
            }
        }

        return Locale::DEFAULT;
    }
}
