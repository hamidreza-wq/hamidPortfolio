<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\PortfolioSetting;
use App\Services\FontLibrary;
use App\Services\MediaLibrary;
use App\Services\PageContent;
use App\Services\PortfolioSeo;

class PublicPageController extends Controller
{
    public function show(string $pageSlug, PageContent $content)
    {
        $page = Page::live()->where('slug', $pageSlug)->first();
        abort_unless($page, 404);

        return $this->render($page, $content);
    }

    /** The privacy notice: fixed text, with the same metadata and sharing tags as every other public page. */
    public function privacy()
    {
        $settings = PortfolioSetting::query()->findOrFail(1);
        if ($settings->maintenance_mode) {
            return response()->view('maintenance', [], 503)->header('X-Robots-Tag', 'noindex, nofollow');
        }
        $seo = app(PortfolioSeo::class)->metadata($settings);
        $canonical = app(PortfolioSeo::class)->baseUrl($settings).'/privacy';
        $title = 'Privacy notice — '.$settings->name;
        $description = 'How '.parse_url($canonical, PHP_URL_HOST).' handles analytics, first-party page-view counts, testimonials and contact messages, and the rights you have over your data.';
        $seo = app(PortfolioSeo::class)->withOverrides(array_merge($seo, [
            'title' => $title, 'ogTitle' => $title, 'description' => $description, 'ogDescription' => $description, 'canonical' => $canonical,
            'structured' => [
                '@context' => 'https://schema.org',
                '@graph' => [
                    $seo['website'],
                    $seo['person'],
                    [
                        '@type' => 'WebPage', '@id' => $canonical, 'url' => $canonical, 'name' => $title, 'description' => $description,
                        'inLanguage' => $settings->language, 'isPartOf' => ['@id' => $seo['website']['@id']],
                        'publisher' => ['@id' => $seo['person']['@id']],
                        'breadcrumb' => [
                            '@type' => 'BreadcrumbList',
                            'itemListElement' => [
                                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $seo['website']['url']],
                                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Privacy notice', 'item' => $canonical],
                            ],
                        ],
                    ],
                ],
            ],
        ]), '/privacy');

        return response()->view('portfolio.privacy', ['seo' => $seo, 'owner' => $settings])
            ->header('X-Robots-Tag', $seo['robots'])->header('Cache-Control', 'private, no-store');
    }

    public function render(Page $page, PageContent $content, bool $preview = false)
    {
        $settings = PortfolioSetting::query()->findOrFail(1);
        if ($settings->maintenance_mode && ! $preview) {
            return response()->view('maintenance', [], 503)->header('X-Robots-Tag', 'noindex, nofollow');
        }
        $seo = app(PortfolioSeo::class)->metadata($settings, null, $preview);
        $media = app(MediaLibrary::class)->publicPayload($page->media_asset_id);
        $canonical = app(PortfolioSeo::class)->baseUrl($settings).'/'.$page->slug;
        $indexable = $seo['indexable'] && ! $page->noindex;
        $title = $page->seo_title ?: $page->title.' — '.$settings->name;
        $description = $page->seo_description ?: ($page->summary ?: $settings->site_description);
        $seo = array_merge($seo, [
            'title' => $title, 'ogTitle' => $title, 'description' => $description, 'ogDescription' => $description,
            'canonical' => $canonical, 'indexable' => $indexable,
            'robots' => ($indexable ? 'index' : 'noindex').', '.($settings->robots_follow && ! $preview ? 'follow' : 'nofollow'),
            'image' => $media['url'] ?? $seo['image'], 'imageAlt' => $media['alt'] ?? $seo['imageAlt'],
            'imageWidth' => $media['width'] ?? $seo['imageWidth'], 'imageHeight' => $media['height'] ?? $seo['imageHeight'],
            // The page is about the site's owner, so it carries the same Person (with location and
            // skills) as the homepage; search engines then connect a page like "Software developer
            // in Glasgow" to that person.
            'structured' => [
                '@context' => 'https://schema.org',
                '@graph' => [
                    $seo['website'],
                    $seo['person'],
                    [
                        '@type' => 'WebPage', '@id' => $canonical,
                        'url' => $canonical, 'name' => $title, 'description' => $description, 'inLanguage' => $settings->language,
                        'isPartOf' => ['@id' => $seo['website']['@id']],
                        'about' => ['@id' => $seo['person']['@id']],
                        'breadcrumb' => [
                            '@type' => 'BreadcrumbList',
                            'itemListElement' => [
                                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $seo['website']['url']],
                                ['@type' => 'ListItem', 'position' => 2, 'name' => $page->title, 'item' => $canonical],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        if (! $preview) {
            $seo = app(PortfolioSeo::class)->withOverrides($seo, '/'.$page->slug);
        }

        return response()->view('portfolio.page', [
            'page' => $page, 'settings' => $settings, 'seo' => $seo, 'preview' => $preview,
            'html' => $content->render($page->body),
            'image' => $media,
            'fontCss' => app(FontLibrary::class)->css(),
        ])->header('X-Robots-Tag', $seo['robots'])->header('Cache-Control', 'private, no-store');
    }
}
