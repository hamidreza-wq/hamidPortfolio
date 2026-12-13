<?php

namespace App\Services\Seo;

use App\Models\SeoRedirect;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Safe redirect rules. A source is always one of this site's own addresses, a
 * target is either one of this site's addresses or an https:// address, and
 * a rule never points at another rule (no chains, no loops).
 */
class SeoRedirects
{
    /** Addresses that belong to the application and can never be redirected. */
    public const RESERVED = '~^/(admin|preview|login|logout|up|media|fonts|build|vendor|storage|sitemap\.xml|robots\.txt|\.well-known)(/|$)~i';

    public static function respond(Request $request): ?Response
    {
        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return null;
        }
        try {
            $path = self::normalise('/'.ltrim($request->getPathInfo(), '/'));
            if ($path === null || preg_match(self::RESERVED, $path)) {
                return null;
            }
            $rule = SeoRedirect::query()->where('from_path', $path)->first();
        } catch (Throwable) {
            return null; // Before the migration has run, or with no database.
        }
        if (! $rule) {
            return null;
        }
        $rule->newQuery()->whereKey($rule->id)->update(['hits' => $rule->hits + 1, 'last_hit_at' => now()]);
        if ($rule->status_code === 410) {
            return response('This page has been removed.', 410)->header('X-Robots-Tag', 'noindex');
        }
        $target = str_starts_with($rule->to_path, '/') ? $rule->to_path.(($query = $request->getQueryString()) && ! str_contains($rule->to_path, '?') ? '?'.$query : '') : $rule->to_path;

        return redirect()->to($target, $rule->status_code);
    }

    /** "/Old-Page/" -> "/old-page"; null when it is not a plain site path. */
    public static function normalise(string $path): ?string
    {
        $path = trim($path);
        if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//') || preg_match('~[\s\\\\<>"\'`{}|^\x00-\x1f\x7f]~', $path) || str_contains($path, '..')) {
            return null;
        }
        $path = explode('#', explode('?', $path, 2)[0], 2)[0];
        $path = rawurldecode($path);
        if (preg_match('~[\x00-\x1f\x7f]~', $path) || mb_strlen($path) > 190) {
            return null;
        }
        $path = '/'.trim(mb_strtolower($path), '/');

        return $path;
    }

    /** A target: a site path (query allowed) or an https:// address. Null when unsafe. */
    public static function normaliseTarget(string $target): ?string
    {
        $target = trim($target);
        if (str_starts_with($target, '/') && ! str_starts_with($target, '//')) {
            if (preg_match('~[\s\\\\<>"\'`{}|^\x00-\x1f\x7f]~', $target) || mb_strlen($target) > 250) {
                return null;
            }

            return $target;
        }
        $parts = parse_url($target);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || preg_match('~[\s<>"\'`\x00-\x1f\x7f]~', $target) || mb_strlen($target) > 250) {
            return null;
        }

        return $target;
    }
}
