<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);

        // API clients get messages in their language too (Accept-Language: ar).
        $middleware->api(append: [
            \App\Http\Middleware\SetLocale::class,
        ]);

        $middleware->alias([
            'employee' => \App\Http\Middleware\EnsureEmployee::class,
            'public.headers' => \App\Http\Middleware\PublicPageHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // One JSON error envelope for the API and for JSON calls from the web scanner:
        // {"error": {"code": "...", "message": "...", ...context}}
        $wantsEnvelope = fn (\Illuminate\Http\Request $request) => $request->is('api/*')
            || ($request->expectsJson() && ! $request->header('X-Inertia'));

        $envelope = fn (string $code, string $message, int $status, array $extra = []) => response()->json(
            ['error' => ['code' => $code, 'message' => $message, ...$extra]],
            $status,
        );

        $exceptions->render(function (\App\Exceptions\Loyalty\LoyaltyException $e, $request) use ($wantsEnvelope, $envelope) {
            if ($wantsEnvelope($request)) {
                return $envelope($e->errorCode(), $e->userMessage(), $e->status(), $e->context());
            }

            // Browser hits (e.g. "Add to Apple Wallet" before credentials exist): the real status, a readable message.
            return response($e->userMessage(), $e->status())->header('Content-Type', 'text/plain; charset=UTF-8');
        });

        $exceptions->render(function (\Illuminate\Validation\ValidationException $e, $request) use ($wantsEnvelope, $envelope) {
            if ($wantsEnvelope($request)) {
                return $envelope('validation_failed', $e->getMessage(), 422, ['fields' => $e->errors()]);
            }
        });

        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, $request) use ($wantsEnvelope, $envelope) {
            if ($wantsEnvelope($request)) {
                return $envelope('unauthenticated', __('Unauthenticated.'), 401);
            }
        });

        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, $request) use ($wantsEnvelope, $envelope) {
            if ($wantsEnvelope($request)) {
                return $envelope('too_many_requests', __('Too many requests. Please slow down.'), 429, [
                    'retry_after_seconds' => (int) ($e->getHeaders()['Retry-After'] ?? 60),
                ])->withHeaders($e->getHeaders());
            }
        });

        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e, $request) use ($wantsEnvelope, $envelope) {
            if (! $wantsEnvelope($request)) {
                return null;
            }

            return match ($e->getStatusCode()) {
                403 => $envelope('forbidden', __('You are not allowed to do this.'), 403),
                404 => $envelope('not_found', __('Not found.'), 404),
                default => null,
            };
        });
    })->create();
