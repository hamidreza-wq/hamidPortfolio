<?php

namespace App\Services\Seo;

use App\Http\Controllers\ProjectDetailController;
use App\Http\Controllers\PublicBlogController;
use App\Http\Controllers\PublicPageController;
use App\Http\Controllers\PublicPortfolioController;
use App\Models\MediaAsset;
use App\Models\Page;
use App\Models\PortfolioSetting;
use App\Models\Post;
use App\Models\Project;
use App\Models\SeoOverride;
use App\Models\SeoRedirect;
use App\Services\PageContent;
use App\Services\PortfolioSeo;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Renders every public page inside the application (no network request, so it
 * works behind any CDN and never touches visitor analytics) and checks what a
 * search engine would read: title, description, canonical, robots, headings,
 * sharing tags, structured data, image alternative text and internal links.
 *
 * It reports; it never changes content.
 */
class SeoAudit
{
    public const CACHE_KEY = 'seo-audit:v1';

    public const TITLE_MAX = 60;

    public const TITLE_MIN = 15;

    public const DESCRIPTION_MAX = 160;

    public const DESCRIPTION_MIN = 50;

    /** Every public address that is meant to exist, with where to edit it. */
    public function pages(): array
    {
        $pages = [
            ['path' => '/', 'kind' => 'home', 'label' => 'Home page', 'model' => null, 'indexIntended' => true],
            ['path' => '/blog', 'kind' => 'blog', 'label' => 'Blog index', 'model' => null, 'indexIntended' => Post::live()->exists()],
            ['path' => '/privacy', 'kind' => 'privacy', 'label' => 'Privacy notice', 'model' => null, 'indexIntended' => true],
        ];
        foreach (Project::query()->where('is_published', true)->orderBy('sort_order')->get() as $project) {
            $pages[] = ['path' => '/projects/'.$project->slug, 'kind' => 'project', 'label' => $project->name, 'model' => $project, 'indexIntended' => true];
        }
        foreach (Page::live()->orderBy('id')->get() as $page) {
            $pages[] = ['path' => '/'.$page->slug, 'kind' => 'page', 'label' => $page->title, 'model' => $page, 'indexIntended' => ! $page->noindex];
        }
        foreach (Post::live()->latest('published_at')->get() as $post) {
            $pages[] = ['path' => '/blog/'.$post->slug, 'kind' => 'post', 'label' => $post->title, 'model' => $post, 'indexIntended' => ! $post->noindex];
        }
        foreach ($pages as &$page) {
            $override = SeoOverride::forPath($page['path']);
            if ($override?->noindex) {
                $page['indexIntended'] = false;
            }
            $page['override'] = $override;
        }

        return $pages;
    }

    public function cached(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(10), fn () => $this->run());
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function run(): array
    {
        $settings = PortfolioSetting::query()->findOrFail(1);
        $base = app(PortfolioSeo::class)->baseUrl($settings);
        $siteIndexable = $settings->indexing_enabled && ! $settings->maintenance_mode;
        $sitemap = $this->sitemapUrls();
        $pages = $this->pages();
        $knownPaths = array_column($pages, 'path');
        $results = [];

        foreach ($pages as $page) {
            $response = $this->render($page);
            $result = [
                'path' => $page['path'], 'url' => $base.($page['path'] === '/' ? '/' : $page['path']),
                'kind' => $page['kind'], 'label' => $page['label'], 'status' => $response?->getStatusCode() ?? 500,
                'indexIntended' => $page['indexIntended'] && $siteIndexable, 'inSitemap' => false, 'issues' => [],
                'title' => '', 'description' => '', 'canonical' => '', 'robots' => '', 'h1' => [], 'ogTitle' => '',
                'ogDescription' => '', 'ogImage' => '', 'twitterCard' => '', 'schemaTypes' => [], 'schemaJson' => [],
                'imagesWithoutAlt' => 0, 'images' => 0, 'internalLinks' => [], 'brokenLinks' => [], 'redirectedLinks' => [],
            ];
            $result['inSitemap'] = in_array($result['url'], $sitemap, true);
            if (! $response || $response->getStatusCode() !== 200) {
                $this->issue($result, 'error', 'status', 'The page did not render (HTTP '.$result['status'].').');
                $results[] = $result;

                continue;
            }
            $this->inspect($result, (string) $response->getContent(), (string) $response->headers->get('X-Robots-Tag'), $base, $knownPaths);
            $this->check($result, $base, $page['override']);
            $results[] = $result;
        }
        $this->duplicates($results);
        foreach ($sitemap as $url) {
            if (! in_array($url, array_column($results, 'url'), true)) {
                $results[0]['issues'][] = ['level' => 'error', 'code' => 'sitemap-unknown', 'message' => 'The sitemap lists '.$url.', which is not a published page.'];
            }
        }

        $issues = collect($results)->flatMap(fn ($result) => $result['issues']);

        return [
            'generatedAt' => now()->toIso8601String(),
            'base' => $base,
            'siteIndexable' => $siteIndexable,
            'pages' => $results,
            'sitemap' => $sitemap,
            'robots' => $this->robots(),
            'counts' => [
                'pages' => count($results),
                'errors' => $issues->where('level', 'error')->count(),
                'warnings' => $issues->where('level', 'warning')->count(),
                'notices' => $issues->where('level', 'notice')->count(),
                'brokenLinks' => collect($results)->sum(fn ($result) => count($result['brokenLinks'])),
                'missingTitles' => collect($results)->where('title', '')->count(),
                'missingDescriptions' => collect($results)->where('description', '')->count(),
            ],
        ];
    }

    private function render(array $page): ?Response
    {
        $original = app('request');
        try {
            $request = Request::create($page['path'], 'GET', server: ['HTTP_USER_AGENT' => 'HamidPortfolio-Monitor SEO audit']);
            $request->setLaravelSession($original->hasSession() ? $original->session() : app('session.store'));

            return match ($page['kind']) {
                'home' => app(PublicPortfolioController::class)->index($request),
                'blog' => app(PublicBlogController::class)->index($request),
                'privacy' => app(PublicPageController::class)->privacy(),
                'project' => app(ProjectDetailController::class)->show($page['model']->slug),
                'page' => app(PublicPageController::class)->show($page['model']->slug, app(PageContent::class)),
                'post' => app(PublicBlogController::class)->show($page['model']->slug, app(PageContent::class)),
            };
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    private function inspect(array &$result, string $html, string $header, string $base, array $knownPaths): void
    {
        $xpath = new DOMXPath($this->document($html));
        $meta = fn (string $attribute, string $name) => trim($xpath->evaluate('string(//meta[@'.$attribute.'="'.$name.'"]/@content)'));
        $result['title'] = trim(preg_replace('/\s+/u', ' ', $xpath->evaluate('string(//title)')));
        $result['description'] = $meta('name', 'description');
        $result['canonical'] = trim($xpath->evaluate('string(//link[@rel="canonical"]/@href)'));
        $result['robots'] = trim($meta('name', 'robots').($header !== '' ? ' | header: '.$header : ''));
        foreach ($xpath->query('//h1') as $heading) {
            $result['h1'][] = trim(preg_replace('/\s+/u', ' ', $heading->textContent));
        }
        $result['ogTitle'] = $meta('property', 'og:title');
        $result['ogDescription'] = $meta('property', 'og:description');
        $result['ogImage'] = $meta('property', 'og:image');
        $result['twitterCard'] = $meta('name', 'twitter:card');
        foreach ($xpath->query('//script[@type="application/ld+json"]') as $script) {
            try {
                $schema = json_decode($script->textContent, true, 64, JSON_THROW_ON_ERROR);
                $result['schemaJson'][] = $schema;
                foreach ($this->schemaNodes($schema) as $node) {
                    $result['schemaTypes'][] = is_array($node['@type'] ?? null) ? implode('/', $node['@type']) : (string) ($node['@type'] ?? '?');
                }
                foreach ($this->schemaProblems($schema) as $problem) {
                    $this->issue($result, 'error', 'schema', $problem);
                }
            } catch (Throwable) {
                $this->issue($result, 'error', 'schema', 'A JSON-LD block is not valid JSON.');
            }
        }
        foreach ($xpath->query('//img') as $image) {
            $result['images']++;
            $hidden = $xpath->query('ancestor-or-self::*[@aria-hidden="true"]', $image)->length > 0;
            if (! $hidden && (! $image->hasAttribute('alt') || trim($image->getAttribute('alt')) === '') && $image->getAttribute('role') !== 'presentation') {
                $result['imagesWithoutAlt']++;
            }
        }
        $host = parse_url($base, PHP_URL_HOST);
        $links = [];
        foreach ($xpath->query('//a[@href]') as $link) {
            $href = trim($link->getAttribute('href'));
            $parts = parse_url($href);
            if ($href === '' || str_starts_with($href, '#') || $parts === false || isset($parts['scheme']) && ! in_array($parts['scheme'], ['http', 'https'], true)) {
                continue;
            }
            if (isset($parts['host']) && strcasecmp($parts['host'], (string) $host) !== 0) {
                continue;
            }
            $path = '/'.ltrim($parts['path'] ?? '/', '/');
            $links[$path] = true;
        }
        $result['internalLinks'] = array_keys($links);
        foreach ($result['internalLinks'] as $path) {
            $state = $this->linkState($path, $knownPaths);
            if ($state === 'redirect') {
                $result['redirectedLinks'][] = $path;
            } elseif ($state === 'broken') {
                $result['brokenLinks'][] = $path;
            }
        }
    }

    private function check(array &$result, string $base, ?SeoOverride $override): void
    {
        $titleLength = mb_strlen($result['title']);
        $descriptionLength = mb_strlen($result['description']);
        if ($titleLength === 0) {
            $this->issue($result, 'error', 'title', 'The page has no title.');
        } elseif ($titleLength > self::TITLE_MAX) {
            $this->issue($result, 'warning', 'title-length', "The title is {$titleLength} characters; Google usually shows about ".self::TITLE_MAX.'.');
        } elseif ($titleLength < self::TITLE_MIN) {
            $this->issue($result, 'warning', 'title-length', 'The title is very short; say what the page is about.');
        }
        if ($descriptionLength === 0) {
            $this->issue($result, 'error', 'description', 'The page has no meta description.');
        } elseif ($descriptionLength > self::DESCRIPTION_MAX) {
            $this->issue($result, 'notice', 'description-length', "The description is {$descriptionLength} characters; Google may shorten it after about ".self::DESCRIPTION_MAX.'.');
        } elseif ($descriptionLength < self::DESCRIPTION_MIN) {
            $this->issue($result, 'warning', 'description-length', 'The description is short; one or two full sentences work best.');
        }
        if ($result['canonical'] === '') {
            $this->issue($result, 'error', 'canonical', 'The page has no canonical address.');
        } elseif ($result['canonical'] !== $result['url']) {
            $level = $override?->canonical_url ? 'notice' : 'error';
            $this->issue($result, $level, 'canonical', 'The canonical address is '.$result['canonical'].', not this page'.($level === 'notice' ? ' (set on purpose in SEO settings).' : '.'));
        }
        $noindex = str_contains(strtolower($result['robots']), 'noindex');
        if ($result['indexIntended'] && $noindex) {
            $this->issue($result, 'error', 'noindex', 'This page should be indexed but tells search engines not to.');
        }
        if ($result['indexIntended'] && ! $result['inSitemap']) {
            $this->issue($result, 'error', 'sitemap-missing', 'This indexable page is missing from the sitemap.');
        }
        if (! $result['indexIntended'] && $result['inSitemap']) {
            $this->issue($result, 'error', 'sitemap-noindex', 'This page is not meant to be indexed but is in the sitemap.');
        }
        if (count($result['h1']) !== 1) {
            $this->issue($result, 'warning', 'h1', 'The page has '.count($result['h1']).' main (h1) headings; use exactly one.');
        }
        if ($result['ogTitle'] === '' || $result['ogDescription'] === '') {
            $this->issue($result, 'warning', 'open-graph', 'Open Graph title or description is missing, so shared links look bare.');
        }
        if ($result['ogImage'] === '') {
            $this->issue($result, 'notice', 'og-image', 'No sharing image. Pick one in SEO settings or the page editor.');
        }
        if ($result['schemaTypes'] === []) {
            $this->issue($result, 'warning', 'schema', 'No structured data (JSON-LD) on the page.');
        }
        if ($result['imagesWithoutAlt'] > 0) {
            $this->issue($result, 'warning', 'image-alt', $result['imagesWithoutAlt'].' image(s) have no alternative text.');
        }
        foreach ($result['brokenLinks'] as $path) {
            $this->issue($result, 'error', 'broken-link', 'Links to '.$path.', which does not exist.');
        }
        foreach ($result['redirectedLinks'] as $path) {
            $this->issue($result, 'notice', 'redirected-link', 'Links to '.$path.', which redirects. Link to the final address instead.');
        }
    }

    private function duplicates(array &$results): void
    {
        foreach (['title' => 'duplicate-title', 'description' => 'duplicate-description'] as $field => $code) {
            $groups = collect($results)->filter(fn ($result) => $result[$field] !== '' && $result['indexIntended'])->groupBy($field);
            foreach ($results as &$result) {
                $same = $groups->get($result[$field]);
                if ($result['indexIntended'] && $same && $same->count() > 1) {
                    $others = $same->pluck('path')->reject(fn ($path) => $path === $result['path'])->implode(', ');
                    $this->issue($result, 'error', $code, 'The '.$field.' is the same as on '.$others.'.');
                }
            }
            unset($result);
        }
    }

    /** ok | redirect | broken */
    public function linkState(string $path, array $knownPaths): string
    {
        $path = rtrim($path, '/') ?: '/';
        if (in_array($path, $knownPaths, true)
            || in_array($path, ['/blog', '/blog/feed.xml', '/sitemap.xml', '/robots.txt', '/testimonials/new', '/privacy', '/styles.css', '/app.mjs', '/favicon.svg', '/.well-known/security.txt'], true)) {
            return 'ok';
        }
        if (preg_match('~^/media/(\d+)$~', $path, $match)) {
            return MediaAsset::query()->whereKey((int) $match[1])->exists() ? 'ok' : 'broken';
        }
        if (preg_match('~^/fonts/\d+$~', $path)) {
            return 'ok';
        }
        if (SeoRedirect::query()->where('from_path', $path)->where('status_code', '!=', 410)->exists()) {
            return 'redirect';
        }

        return 'broken';
    }

    public function sitemapUrls(): array
    {
        $xml = (string) app(ProjectDetailController::class)->sitemap()->getContent();
        preg_match_all('~<loc>([^<]+)</loc>~', $xml, $matches);

        return array_map(fn ($url) => html_entity_decode(trim($url), ENT_XML1 | ENT_QUOTES, 'UTF-8'), $matches[1]);
    }

    public function robots(): string
    {
        return (string) app(ProjectDetailController::class)->robots()->getContent();
    }

    private function schemaNodes(mixed $schema): array
    {
        if (! is_array($schema)) {
            return [];
        }

        return isset($schema['@graph']) && is_array($schema['@graph']) ? $schema['@graph'] : (array_is_list($schema) ? $schema : [$schema]);
    }

    /** Problems Google's Rich Results test would also flag for the types this site uses. */
    public function schemaProblems(mixed $schema): array
    {
        $problems = [];
        if (! is_array($schema) || ($schema['@context'] ?? null) !== 'https://schema.org') {
            return ['A JSON-LD block has no https://schema.org context.'];
        }
        $ids = [];
        foreach ($this->schemaNodes($schema) as $node) {
            $type = $node['@type'] ?? null;
            if (! is_string($type) || $type === '') {
                $problems[] = 'A structured-data item has no @type.';

                continue;
            }
            if (isset($node['@id'])) {
                if (isset($ids[$node['@id']]) && $ids[$node['@id']] !== $type) {
                    $problems[] = 'Two different items share the id '.$node['@id'].'.';
                }
                $ids[$node['@id']] = $type;
            }
            $required = match ($type) {
                'Person' => ['name'],
                'WebSite', 'WebPage', 'ProfilePage', 'CollectionPage' => ['url'],
                'BlogPosting', 'Article' => ['headline', 'datePublished', 'author'],
                'CreativeWork', 'SoftwareApplication' => ['name'],
                'BreadcrumbList' => ['itemListElement'],
                'Blog' => ['url'],
                default => [],
            };
            foreach ($required as $property) {
                if (empty($node[$property])) {
                    $problems[] = $type.' is missing "'.$property.'".';
                }
            }
            if ($type === 'BreadcrumbList') {
                foreach (array_values($node['itemListElement'] ?? []) as $index => $item) {
                    if (($item['position'] ?? null) !== $index + 1 || empty($item['name']) || empty($item['item'])) {
                        $problems[] = 'Breadcrumb item '.($index + 1).' needs a position, name and address.';
                    }
                }
            }
        }

        return array_values(array_unique($problems));
    }

    private function issue(array &$result, string $level, string $code, string $message): void
    {
        $result['issues'][] = compact('level', 'code', 'message');
    }

    private function document(string $html): DOMDocument
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $dom;
    }

    /** Markdown report for download. */
    public function markdown(array $report): string
    {
        $lines = ['# SEO audit — '.$report['base'], '', 'Generated '.$report['generatedAt'].' by the site\'s built-in audit (pages rendered inside the application; no external crawler).', '',
            '| Pages | Errors | Warnings | Notices | Broken links |', '|---|---|---|---|---|',
            "| {$report['counts']['pages']} | {$report['counts']['errors']} | {$report['counts']['warnings']} | {$report['counts']['notices']} | {$report['counts']['brokenLinks']} |", '',
            'Indexing is '.($report['siteIndexable'] ? 'enabled' : '**disabled** (site setting or maintenance mode)').'. Sitemap URLs: '.count($report['sitemap']).'.', '',
            'This report does not show rankings, clicks or indexed-page counts: those need Google Search Console.', ''];
        foreach ($report['pages'] as $page) {
            $lines[] = '## '.$page['path'].' — '.$page['label'];
            $lines[] = '';
            $lines[] = '- Title ('.mb_strlen($page['title']).'): '.$page['title'];
            $lines[] = '- Description ('.mb_strlen($page['description']).'): '.$page['description'];
            $lines[] = '- Canonical: '.$page['canonical'];
            $lines[] = '- Robots: '.$page['robots'].' · In sitemap: '.($page['inSitemap'] ? 'yes' : 'no');
            $lines[] = '- H1: '.implode(' | ', $page['h1']);
            $lines[] = '- Structured data: '.(implode(', ', $page['schemaTypes']) ?: 'none');
            $lines[] = '- Images: '.$page['images'].' ('.$page['imagesWithoutAlt'].' without alt text) · Internal links: '.count($page['internalLinks']);
            foreach ($page['issues'] as $issue) {
                $lines[] = '- **'.strtoupper($issue['level']).'** ('.$issue['code'].'): '.$issue['message'];
            }
            if ($page['issues'] === []) {
                $lines[] = '- No issues found.';
            }
            $lines[] = '';
        }

        return implode("\n", $lines)."\n";
    }

    /** CSV report for spreadsheets. Cells that could be read as formulas are prefixed. */
    public function csv(array $report): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['path', 'label', 'type', 'title', 'title_length', 'description', 'description_length', 'canonical', 'robots', 'in_sitemap', 'h1_count', 'schema', 'images_without_alt', 'broken_links', 'issues'], escape: '\\');
        foreach ($report['pages'] as $page) {
            $row = [$page['path'], $page['label'], $page['kind'], $page['title'], mb_strlen($page['title']), $page['description'], mb_strlen($page['description']),
                $page['canonical'], $page['robots'], $page['inSitemap'] ? 'yes' : 'no', count($page['h1']), implode(' ', $page['schemaTypes']),
                $page['imagesWithoutAlt'], implode(' ', $page['brokenLinks']), implode(' | ', array_map(fn ($issue) => $issue['level'].': '.$issue['message'], $page['issues']))];
            fputcsv($handle, array_map(fn ($cell) => is_string($cell) && preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell, $row), escape: '\\');
        }
        rewind($handle);

        return stream_get_contents($handle);
    }
}
