<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Render's load balancer terminates TLS; trusting it makes Laravel
        // build https:// URLs. Safe because the app is only reachable through it.
        $middleware->trustProxies(at: '*');

        $middleware->append(AddSecurityHeaders::class);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Integration::handles($exceptions);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A policy denial with a code (e.g. `bill_locked`) keeps it in the API's
        // 403 body, so the mobile app can branch on it rather than on wording.
        // A FormRequest whose authorize() returns false throws without a gate
        // response at all, hence the rescue: no response simply means no code.
        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) {
            $denial = $e->getPrevious();
            $code = $denial instanceof AuthorizationException
                ? rescue(fn () => $denial->response()->code(), null, false)
                : null;

            if (! $request->is('api/*') || ! is_string($code) || $code === '') {
                return null;
            }

            return response()->json(['message' => $e->getMessage(), 'code' => $code], 403);
        });
    })->create();
