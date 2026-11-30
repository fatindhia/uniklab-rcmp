<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser hardening headers on every response, error pages included. A
 * header a controller already set on its own response is left alone.
 * Settings live in config/security.php.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // PHP's own "X-Powered-By: PHP/8.3.x" (expose_php). The
        // "X-Powered-By: PleskLin" one is added by the web server after
        // PHP is done, so it has to be removed in Plesk.
        header_remove('X-Powered-By');
        $response->headers->remove('X-Powered-By');

        $this->setUnlessPresent($response, 'X-Content-Type-Options', 'nosniff');
        $this->setUnlessPresent($response, 'X-Frame-Options', 'SAMEORIGIN');
        $this->setUnlessPresent($response, 'Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->setUnlessPresent($response, 'Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');

        // Browsers ignore HSTS received over plain HTTP, so it's only worth
        // sending on HTTPS. No includeSubDomains/preload: this app answers
        // for its own host only.
        $maxAge = (int) config('security.hsts_max_age');
        if ($request->isSecure() && $maxAge > 0) {
            $this->setUnlessPresent($response, 'Strict-Transport-Security', 'max-age='.$maxAge);
        }

        $mode = config('security.csp');
        if ($mode === 'enforce') {
            $this->setUnlessPresent($response, 'Content-Security-Policy', $this->contentSecurityPolicy());
        } elseif ($mode === 'report-only') {
            $this->setUnlessPresent($response, 'Content-Security-Policy-Report-Only', $this->contentSecurityPolicy());
        }

        return $response;
    }

    private function contentSecurityPolicy(): string
    {
        return implode('; ', [
            "default-src 'self'",
            // The views still carry inline <script> blocks and on*="" handler
            // attributes, so 'unsafe-inline' stays until those move into
            // public/js; nonces can replace it then. No 'unsafe-eval'.
            "script-src 'self' 'unsafe-inline'",
            // Inline style="" attributes, SweetAlert2's injected <style>, and
            // the Google Fonts stylesheet in the layouts.
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' https://fonts.gstatic.com data:",
            "img-src 'self' data:",
            // Every fetch() in the views and public/js goes to this app's own routes.
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "frame-ancestors 'self'",
            // "Sign in with Microsoft" posts to this app, which redirects on
            // to the Entra authority; browsers apply form-action to that
            // redirect as well, so the authority has to be listed.
            "form-action 'self' ".rtrim((string) config('sso.authority'), '/'),
        ]);
    }

    private function setUnlessPresent(Response $response, string $name, string $value): void
    {
        if (! $response->headers->has($name)) {
            $response->headers->set($name, $value);
        }
    }
}
