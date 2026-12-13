<?php

namespace App\Services;

use App\Models\PortfolioSetting;
use App\Models\Project;
use App\Models\SeoOverride;
use App\Models\Skill;
use App\Models\SocialLink;

class PortfolioSeo
{
    public function baseUrl(PortfolioSetting $settings): string
    {
        return rtrim($settings->canonical_url ?: config('app.url'), '/');
    }

    public function metadata(PortfolioSetting $settings, ?Project $project = null, bool $preview = false): array
    {
        $canonical = $this->baseUrl($settings).($project ? '/projects/'.$project->slug : '/');
        $title = $project ? ($project->seo_title ?: $project->name.' — '.$settings->name) : $settings->site_title;
        $description = $project ? ($project->seo_description ?: $project->description) : $settings->site_description;
        $media = app(MediaLibrary::class)->publicPayload($project?->media_asset_id ?: $settings->og_image_media_id);
        $image = $media['url'] ?? $settings->og_image;
        $indexable = $settings->indexing_enabled && ! $settings->maintenance_mode && ! $preview;
        $base = $this->baseUrl($settings).'/';
        $person = [
            '@type' => 'Person',
            '@id' => $base.'#person',
            'name' => $settings->name,
            'url' => $base,
            'jobTitle' => $settings->professional_title,
            'description' => $settings->site_description,
            // Town, region and country only: enough for local search, never a street address.
            'address' => ($address = array_filter([
                'addressLocality' => $settings->location_locality,
                'addressRegion' => $settings->location_region,
                'addressCountry' => $settings->location_country,
            ])) ? ['@type' => 'PostalAddress', ...$address] : null,
            'homeLocation' => $settings->locationLabel() ? ['@type' => 'Place', 'name' => $settings->locationLabel()] : null,
            'sameAs' => array_values(array_unique(array_filter([$settings->github_url, $settings->linkedin_url, ...SocialLink::visible()->pluck('url')->all()]))),
            // The skills listed on the site, so search engines can connect the person to the topics.
            'knowsAbout' => Skill::query()->where('is_visible', true)
                ->whereHas('category', fn ($query) => $query->where('is_visible', true))
                ->orderBy('sort_order')->limit(30)->pluck('name')->unique()->values()->all(),
        ];
        $person = array_filter($person, fn ($value) => $value !== null && $value !== '' && $value !== []);
        $website = [
            '@type' => 'WebSite',
            '@id' => $base.'#website',
            'name' => $settings->site_title,
            'url' => $base,
            'inLanguage' => $settings->language,
            'publisher' => ['@id' => $person['@id']],
        ];

        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $canonical,
            'language' => $settings->language,
            'robots' => ($indexable ? 'index' : 'noindex').', '.($settings->robots_follow && ! $preview ? 'follow' : 'nofollow'),
            'indexable' => $indexable,
            'siteName' => $settings->site_title,
            'author' => $project ? ($project->rights_confirmed_at ? $project->author_name : null) : $settings->name,
            'ogTitle' => $project ? $title : ($settings->og_title ?: $title),
            'ogDescription' => $project ? $description : ($settings->og_description ?: $description),
            'image' => $image,
            'imageAlt' => ($media['alt'] ?? '') ?: ($project?->name ?? $settings->site_title),
            'imageWidth' => $media['width'] ?? null,
            'imageHeight' => $media['height'] ?? null,
            // The site's own entities, for other page types to include in their structured data.
            'person' => $person,
            'website' => $website,
            'structured' => $project ? [
                '@context' => 'https://schema.org',
                '@graph' => [
                    $website,
                    $person,
                    [
                        '@type' => 'WebPage',
                        '@id' => $canonical,
                        'url' => $canonical,
                        'name' => $title,
                        'description' => $description,
                        'inLanguage' => $settings->language,
                        'isPartOf' => ['@id' => $website['@id']],
                        'mainEntity' => ['@id' => $canonical.'#project'],
                        'breadcrumb' => ['@id' => $canonical.'#breadcrumb'],
                        ...($image ? ['primaryImageOfPage' => $image] : []),
                    ],
                    array_filter([
                        '@type' => 'CreativeWork',
                        '@id' => $canonical.'#project',
                        'name' => $project->name,
                        'description' => $description,
                        'url' => $canonical,
                        'inLanguage' => $settings->language,
                        'mainEntityOfPage' => ['@id' => $canonical],
                        // The portfolio owner made the work unless the project names someone else.
                        'author' => $project->rights_confirmed_at && $project->author_name
                            ? ($project->author_name === $settings->name ? ['@id' => $person['@id']] : ['@type' => 'Person', 'name' => $project->author_name])
                            : null,
                        'license' => $project->license_name ?: null,
                        'copyrightHolder' => $project->rights_confirmed_at && $project->copyright_holder ? ['@type' => 'Person', 'name' => $project->copyright_holder] : null,
                        'keywords' => implode(', ', $project->technologies ?? []) ?: null,
                        'image' => $image ?: null,
                    ], fn ($value) => $value !== null),
                    [
                        '@type' => 'BreadcrumbList',
                        '@id' => $canonical.'#breadcrumb',
                        'itemListElement' => [
                            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $base],
                            ['@type' => 'ListItem', 'position' => 2, 'name' => $project->name, 'item' => $canonical],
                        ],
                    ],
                ],
            ] : [
                '@context' => 'https://schema.org',
                '@graph' => [
                    $website,
                    $person,
                    [
                        '@type' => 'ProfilePage',
                        '@id' => $canonical.'#profile',
                        'name' => $title,
                        'description' => $description,
                        'url' => $canonical,
                        'inLanguage' => $settings->language,
                        'isPartOf' => ['@id' => $website['@id']],
                        'mainEntity' => ['@id' => $person['@id']],
                        ...($image ? ['image' => $image] : []),
                    ],
                ],
            ],
        ];
    }

    /**
     * Apply the dashboard's per-address SEO settings (SEO > Pages). Everything
     * here is plain text and is escaped when printed; a canonical override is
     * already limited to this site's own origin when it is saved.
     */
    public function withOverrides(array $seo, string $path): array
    {
        $override = SeoOverride::forPath($path);
        if (! $override) {
            return $seo;
        }
        $title = $override->title ?: $seo['title'];
        $description = $override->description ?: $seo['description'];
        $seo['ogTitle'] = $override->og_title ?: ($override->title ?: $seo['ogTitle']);
        $seo['ogDescription'] = $override->og_description ?: ($override->description ?: $seo['ogDescription']);
        $seo['title'] = $title;
        $seo['description'] = $description;
        if ($override->canonical_url) {
            $seo['canonical'] = $override->canonical_url;
        }
        if ($override->noindex && $seo['indexable']) {
            $seo['indexable'] = false;
            $seo['robots'] = 'noindex, '.(str_contains($seo['robots'], 'nofollow') ? 'nofollow' : 'follow');
        }
        if ($override->og_image_media_id && ($media = app(MediaLibrary::class)->publicPayload($override->og_image_media_id))) {
            $seo['image'] = $media['url'];
            $seo['imageAlt'] = $media['alt'] ?: $seo['imageAlt'];
            $seo['imageWidth'] = $media['width'];
            $seo['imageHeight'] = $media['height'];
        }

        return $seo;
    }

    /** Paths left out of the sitemap by SEO settings: no-index, or canonical pointing elsewhere. */
    public function excludedPaths(PortfolioSetting $settings): array
    {
        $base = $this->baseUrl($settings);

        return SeoOverride::query()->get()
            ->filter(fn (SeoOverride $override) => $override->noindex
                || ($override->canonical_url && rtrim($override->canonical_url, '/') !== rtrim($base.$override->path, '/')))
            ->pluck('path')->all();
    }

    public function tags(array $seo): string
    {
        return view('portfolio.seo', compact('seo'))->render();
    }
}
