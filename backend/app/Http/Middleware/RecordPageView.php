<?php

namespace App\Http\Middleware;

use App\Models\PageView;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordPageView
{
    /**
     * Requests that are not a person reading the site: the server's own health,
     * SEO and self-test crawls (sent as HamidPortfolio-Monitor), search and
     * social crawlers, link previews, uptime checkers and scripted clients.
     * The user agent is only inspected here and is never stored.
     */
    private const AUTOMATED_AGENT = '~HamidPortfolio-Monitor|bot\b|bot/|crawl|spider|slurp|preview|facebookexternalhit|embedly|whatsapp|telegram|discord|skype|headless|lighthouse|pagespeed|uptime|pingdom|monitor|curl/|wget/|python-|go-http-client|okhttp|java/|libwww|httpclient|axios/|node-fetch~i';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $route = $request->route();

        if ($response->getStatusCode() !== 200
            || ! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            || ! $route
            || $this->isExcluded($request)) {
            return $response;
        }

        $path = match ($route->getName()) {
            'portfolio.home' => '/',
            'portfolio.projects.show' => '/projects/'.$route->parameter('slug'),
            'portfolio.blog.index' => '/blog',
            'portfolio.blog.show' => '/blog/'.$route->parameter('postSlug'),
            'portfolio.pages.show' => '/'.$route->parameter('pageSlug'),
            'portfolio.privacy' => '/privacy',
            default => null,
        };

        if ($path === null) {
            return $response;
        }

        PageView::create([
            'path' => $path,
            'referrer_host' => $this->externalReferrerHost($request),
        ]);

        return $response;
    }

    /** Signed-in administrators and automated clients are not visitors. */
    private function isExcluded(Request $request): bool
    {
        if ($request->user() !== null) {
            return true;
        }
        $agent = trim((string) $request->userAgent());

        return $agent === '' || preg_match(self::AUTOMATED_AGENT, $agent) === 1;
    }

    private function externalReferrerHost(Request $request): ?string
    {
        $referer = $request->headers->get('referer');
        if (! $referer) {
            return null;
        }

        $scheme = parse_url($referer, PHP_URL_SCHEME);
        $host = parse_url($referer, PHP_URL_HOST);
        if (! in_array(strtolower((string) $scheme), ['http', 'https'], true) || ! is_string($host)) {
            return null;
        }

        $host = strtolower(rtrim($host, '.'));
        $requestHost = strtolower(rtrim($request->getHost(), '.'));
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }
        if (str_starts_with($requestHost, 'www.')) {
            $requestHost = substr($requestHost, 4);
        }

        return $host === $requestHost ? null : substr($host, 0, 255);
    }
}
