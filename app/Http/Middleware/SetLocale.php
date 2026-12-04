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
        if ($request->is('api/*')) {
            // API: an explicit Accept-Language from the client wins, then the token user's preference.
            $user = $request->user('sanctum');
            $candidates = [
                $request->headers->has('Accept-Language') ? $request->getPreferredLanguage(Locale::SUPPORTED) : null,
                $user?->locale,
                $user?->businessDefaultLocale(),
            ];
        } else {
            $user = $request->user();
            $candidates = $this->webCandidates($request, $user);
        }

        foreach ($candidates as $candidate) {
            if (Locale::isSupported($candidate)) {
                return $candidate;
            }
        }

        return Locale::DEFAULT;
    }

    private function webCandidates(Request $request, $user): array
    {
        return [
            $user?->locale,
            $request->hasSession() ? $request->session()->get('locale') : null,
            $user?->businessDefaultLocale(),
            $request->getPreferredLanguage(Locale::SUPPORTED),
        ];
    }
}
