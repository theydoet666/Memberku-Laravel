<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Add conservative defense-in-depth headers to every web response.
 *
 * A full script-src CSP is deliberately avoided: Livewire and Alpine rely on
 * inline scripts and runtime expression evaluation. The CSP below only
 * controls framing, base URI resolution, and form targets, which are safe for
 * the current stack.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        if (
            config('security.force_https')
            && app()->environment('production')
            && ! $request->isSecure()
        ) {
            return redirect()->secure($request->getRequestUri(), 301);
        }

        $response = $next($request);

        if (! config('security.headers.enabled', true)) {
            return $response;
        }

        $response->headers->set(
            'X-Frame-Options',
            (string) config('security.headers.frame_options', 'DENY'),
        );
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set(
            'Referrer-Policy',
            (string) config('security.headers.referrer_policy', 'strict-origin-when-cross-origin'),
        );
        $response->headers->set(
            'Permissions-Policy',
            (string) config('security.headers.permissions_policy', 'camera=(self), microphone=(), geolocation=()'),
        );
        $response->headers->set(
            'Content-Security-Policy',
            "frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
        );
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if ($request->isSecure() && config('security.hsts.enabled', true)) {
            $hsts = 'max-age='.(int) config('security.hsts.max_age', 31536000);

            if (config('security.hsts.include_subdomains', true)) {
                $hsts .= '; includeSubDomains';
            }

            if (config('security.hsts.preload', false)) {
                $hsts .= '; preload';
            }

            $response->headers->set('Strict-Transport-Security', $hsts);
        }

        return $response;
    }
}
