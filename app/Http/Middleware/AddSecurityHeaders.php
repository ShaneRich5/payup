<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers on every response, plus stricter ones on the
 * public token pages (`pay/{token}`, `preview/{token}`), whose URL is the
 * only thing protecting them.
 */
class AddSecurityHeaders
{
    /**
     * Routes opened by people without an account, where the token in the
     * URL is the credential.
     *
     * @var list<string>
     */
    public const array TOKEN_ROUTES = [
        'payment-requests.show',
        'payment-requests.report-paid',
        'preview.show',
    ];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=()');

        if (app()->isProduction() && $request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        if ($request->routeIs(...self::TOKEN_ROUTES)) {
            // Never send the token-bearing URL to a payment app, and keep the
            // page out of search engines and shared caches.
            $headers->set('Referrer-Policy', 'no-referrer');
            $headers->set('X-Robots-Tag', 'noindex, nofollow');
            $headers->set('Cache-Control', 'no-store, private');

            return $response;
        }

        if (! $headers->has('Referrer-Policy')) {
            $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        return $response;
    }
}
