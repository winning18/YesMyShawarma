<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alpine.js's default (non-CSP) build needs 'unsafe-eval' for its
 * expression evaluation, and this app's inline <script> blocks (Blade
 * templates throughout resources/views) aren't nonced, so 'unsafe-inline'
 * is required too — a nonce/hash refactor across every view is a much
 * larger, separate change. This still meaningfully restricts what a
 * successful injection could load or exfiltrate to (no arbitrary
 * third-party script/connect targets), which is the actual threat CSP
 * defends against here.
 *
 * static.cloudflareinsights.com / cloudflareinsights.com: Cloudflare Web
 * Analytics, which Cloudflare injects into every page itself — blocked
 * here, its visitor numbers were silently missing (owner, 2026-11-11).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $origin = $request->getSchemeAndHttpHost();
        $wsOrigin = 'wss://'.$request->getHost();
        // The install's own address (APP_URL). On a business's own website
        // domain (e.g. yesmyshawarma.com), photos (Storage URLs) and the
        // real-time connection (Reverb) are served from the POS address, so
        // both must be allowed or the browser blocks them (2026-11-25).
        $appOrigin = rtrim((string) config('app.url'), '/');
        $appWs = 'wss://'.(parse_url($appOrigin, PHP_URL_HOST) ?: $request->getHost());

        // Facebook Pixel (2026-12-11): its script and its beacons, only on an
        // install with the module on; everyone else keeps the stricter policy.
        $facebook = $this->facebookPixelOn() ? ['https://connect.facebook.net', 'https://www.facebook.com'] : [];
        $fbScript = $facebook ? ' https://connect.facebook.net' : '';
        $fbSend = $facebook ? ' https://www.facebook.com' : '';

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://challenges.cloudflare.com https://static.cloudflareinsights.com{$fbScript}",
            "style-src 'self' 'unsafe-inline'",
            "font-src 'self'",
            // blob: is a photo chosen for upload, previewed on this device
            // before it's sent (x-image-upload); it never leaves the browser.
            "img-src 'self' {$appOrigin} data: blob: https://*.tile.openstreetmap.org{$fbSend}",
            "connect-src 'self' {$origin} {$wsOrigin} {$appOrigin} {$appWs} https://nominatim.openstreetmap.org https://cloudflareinsights.com{$fbSend}",
            "frame-src 'self' https://www.google.com https://challenges.cloudflare.com",
            "frame-ancestors 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ]);

        $response->headers->set('Content-Security-Policy', $csp);
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function facebookPixelOn(): bool
    {
        try {
            return app(\App\Services\Modules\ModuleService::class)->enabled(\App\Services\Modules\ModuleService::FACEBOOK_PIXEL);
        } catch (\Throwable) {
            return false; // no database yet (install, maintenance): no Facebook
        }
    }
}
