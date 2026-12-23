<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    /**
     * Apply security headers to every response.
     *
     * Mirrors the headers fexretail.com already serves so that any deployment
     * of this codebase (pos.kytech.info, etc.) gets the same baseline
     * protection without needing server-level nginx configuration.
     */
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        // Only set headers that are not already present (avoids duplicates when
        // a server-level WAF/nginx also adds them).
        $headers = [
            // Clickjacking protection.
            'X-Frame-Options' => 'SAMEORIGIN',
            // Stop browsers from MIME-sniffing responses.
            'X-Content-Type-Options' => 'nosniff',
            // Minimal CSP: block framing, plugins, base-uri hijack; force HTTPS on subresources.
            'Content-Security-Policy' => "frame-ancestors 'self'; object-src 'none'; base-uri 'self'; upgrade-insecure-requests",
            // Limit referrer leakage to third parties.
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            // Disable browser features the POS app does not use.
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
        ];

        // HSTS: only send over HTTPS so it cannot poison plain-HTTP responses.
        if ($request->secure() || $request->header('x-forwarded-proto') === 'https') {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}