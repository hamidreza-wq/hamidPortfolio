<?php

namespace App\Services;

use App\Models\PortfolioSetting;
use App\Models\Project;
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
                '@type' => 'CreativeWork',
                '@id' => $canonical.'#project',
                'name' => $project->name,
                'description' => $description,
                'url' => $canonical,
                'inLanguage' => $settings->language,
                'mainEntityOfPage' => [
                    '@type' => 'WebPage',
                    '@id' => $canonical,
                    'url' => $canonical,
                    'name' => $title,
                    'isPartOf' => ['@type' => 'WebSite', '@id' => $website['@id'], 'url' => $base, 'name' => $settings->site_title],
                    'breadcrumb' => [
                        '@type' => 'BreadcrumbList',
                        'itemListElement' => [
                            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $base],
                            ['@type' => 'ListItem', 'position' => 2, 'name' => $project->name, 'item' => $canonical],
                        ],
                    ],
                ],
                ...($project->rights_confirmed_at && $project->author_name ? ['author' => ['@type' => 'Person', 'name' => $project->author_name]] : []),
                ...($project->license_name ? ['license' => $project->license_name] : []),
                ...($project->rights_confirmed_at && $project->copyright_holder ? ['copyrightHolder' => ['@type' => 'Person', 'name' => $project->copyright_holder]] : []),
                'keywords' => implode(', ', $project->technologies ?? []),
                ...($image ? ['image' => $image] : []),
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

    public function tags(array $seo): string
    {
        return view('portfolio.seo', compact('seo'))->render();
    }
}
