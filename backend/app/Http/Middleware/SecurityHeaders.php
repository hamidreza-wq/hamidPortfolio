<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->is('up')) {
            $response->headers->set('X-Portfolio-Version', trim(file_get_contents(base_path('../VERSION'))));
        }
        $nonce = base64_encode(random_bytes(24));
        if (str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            $content = $response->getContent();
            if (is_string($content)) {
                $response->setContent(preg_replace('/<(script|style)\b(?![^>]*\bnonce=)/i', '<$1 nonce="'.$nonce.'"', $content));
            }
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        // A response that sets its own, stricter policy (the Mailbox's email
        // frame and attachment downloads) keeps it.
        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', "default-src 'self'; script-src 'self' 'nonce-{$nonce}' https://www.googletagmanager.com; style-src 'self' 'nonce-{$nonce}'; style-src-attr 'unsafe-inline'; img-src 'self' data: https://*.google-analytics.com; font-src 'self'; connect-src 'self' https://*.google-analytics.com https://analytics.google.com; frame-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // The dashboard, its sign-in and the draft preview must never appear in search
        // results, even when a crawler finds a link to them somewhere else.
        if ($request->is('admin', 'admin/*', 'preview')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        if (! $response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        if (app()->isProduction() && $request->isSecure()) {
            // includeSubDomains only when every subdomain is known to serve HTTPS.
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000'.(config('portfolio.hsts_include_subdomains') ? '; includeSubDomains' : ''));
        }

        return $response;
    }
}
