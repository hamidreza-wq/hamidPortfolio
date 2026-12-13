<?php

namespace App\Http\Controllers;

use App\Models\PortfolioSetting;
use App\Models\Post;
use App\Services\FontLibrary;
use App\Services\MediaLibrary;
use App\Services\PageContent;
use App\Services\PortfolioSeo;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class PublicBlogController extends Controller
{
    public const PER_PAGE = 10;

    public function index(Request $request)
    {
        $settings = PortfolioSetting::query()->findOrFail(1);
        if ($settings->maintenance_mode) {
            return $this->maintenance();
        }
        $tagSlug = is_string($request->query('tag')) ? Post::tagSlug($request->query('tag')) : '';
        $page = max(1, (int) $request->query('page', 1));

        if ($tagSlug !== '') {
            // Tags live in a JSON list, so match them by slug here. A personal blog stays small.
            $matching = Post::live()->latest('published_at')->get()
                ->filter(fn (Post $post) => collect($post->tagList())->contains(fn ($tag) => Post::tagSlug($tag) === $tagSlug))->values();
            abort_if($matching->isEmpty(), 404);
            $tag = collect($matching->first()->tagList())->first(fn ($tag) => Post::tagSlug($tag) === $tagSlug);
            $posts = new LengthAwarePaginator($matching->forPage($page, self::PER_PAGE)->values(), $matching->count(), self::PER_PAGE, $page,
                ['path' => url('/blog'), 'query' => ['tag' => $tagSlug]]);
        } else {
            $tag = null;
            $posts = Post::live()->latest('published_at')->paginate(self::PER_PAGE)->withPath(url('/blog'));
        }
        abort_if($page > 1 && $posts->isEmpty(), 404);

        $base = app(PortfolioSeo::class)->baseUrl($settings);
        $seo = app(PortfolioSeo::class)->metadata($settings);
        $canonical = $base.'/blog'.($tag ? '?tag='.$tagSlug : '').($page > 1 ? ($tag ? '&' : '?').'page='.$page : '');
        $title = $tag ? $tag.' posts — '.$settings->name : 'Blog — '.$settings->name.($settings->professional_title ? ', '.$settings->professional_title : '');
        if (mb_strlen($title) > 60) {
            $title = ($tag ? $tag.' — ' : '').'Blog — '.$settings->name;
        }
        $topics = Post::live()->latest('published_at')->limit(10)->get()->flatMap(fn (Post $post) => $post->tagList())->countBy()->sortDesc()->keys()->take(4)->values();
        $who = $settings->name.($settings->professional_title ? ', '.$settings->professional_title : '').($settings->locationLabel() ? ' in '.($settings->location_locality ?: $settings->locationLabel()) : '');
        $description = $tag
            ? "Posts about {$tag} by {$who}."
            : 'Plain-English notes and news by '.$who.($topics->isNotEmpty() ? ', on '.$this->listing($topics->all()) : '').'.';
        // Tag and later pages are useful for readers but thin for search, so they are not indexed;
        // their links are still followed so every post is found from /blog itself.
        $indexable = $seo['indexable'] && ! $tag && $page === 1;
        $person = $seo['person'];
        $seo = array_merge($seo, [
            'title' => $title, 'ogTitle' => $title, 'description' => $description, 'ogDescription' => $description, 'canonical' => $canonical,
            'indexable' => $indexable,
            'robots' => ($indexable ? 'index' : 'noindex').', '.($settings->robots_follow ? 'follow' : 'nofollow'),
            'structured' => [
                '@context' => 'https://schema.org',
                '@graph' => [
                    $seo['website'],
                    $person,
                    [
                        '@type' => 'Blog', '@id' => $base.'/blog', 'url' => $base.'/blog',
                        'name' => 'Blog — '.$settings->name, 'description' => $description, 'inLanguage' => $settings->language,
                        'isPartOf' => ['@id' => $seo['website']['@id']],
                        'author' => ['@id' => $person['@id']], 'publisher' => ['@id' => $person['@id']],
                        'blogPost' => $posts->getCollection()->map(fn (Post $post) => [
                            '@type' => 'BlogPosting', 'headline' => $post->title, 'url' => $base.'/blog/'.$post->slug,
                            'datePublished' => $post->published_at->toAtomString(),
                            'author' => ['@id' => $person['@id']],
                        ])->values()->all(),
                    ],
                    [
                        '@type' => 'BreadcrumbList',
                        'itemListElement' => [
                            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $base.'/'],
                            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Blog', 'item' => $base.'/blog'],
                        ],
                    ],
                ],
            ],
        ]);
        if (! $tag && $page === 1) {
            $seo = app(PortfolioSeo::class)->withOverrides($seo, '/blog');
        }

        return response()->view('portfolio.blog', [
            'posts' => $posts, 'tag' => $tag, 'settings' => $settings, 'seo' => $seo,
            'images' => $posts->getCollection()->mapWithKeys(fn (Post $post) => [$post->id => app(MediaLibrary::class)->publicPayload($post->media_asset_id)]),
            'feedUrl' => $base.'/blog/feed.xml',
            'fontCss' => app(FontLibrary::class)->css(),
        ])->header('X-Robots-Tag', $seo['robots'])->header('Cache-Control', 'private, no-store');
    }

    public function show(string $postSlug, PageContent $content)
    {
        $post = Post::live()->where('slug', $postSlug)->first();
        abort_unless($post, 404);

        return $this->render($post, $content);
    }

    public function render(Post $post, PageContent $content, bool $preview = false)
    {
        $settings = PortfolioSetting::query()->findOrFail(1);
        if ($settings->maintenance_mode && ! $preview) {
            return $this->maintenance();
        }
        $base = app(PortfolioSeo::class)->baseUrl($settings);
        $seo = app(PortfolioSeo::class)->metadata($settings, null, $preview);
        $media = app(MediaLibrary::class)->publicPayload($post->media_asset_id);
        $canonical = $base.'/blog/'.$post->slug;
        $indexable = $seo['indexable'] && ! $post->noindex;
        // Search results show about 60 characters, so the name is only added when it fits.
        $suffixed = $post->title.' — '.$settings->name;
        $title = $post->seo_title ?: (mb_strlen($suffixed) <= 60 ? $suffixed : $post->title);
        $description = $post->seo_description ?: ($post->summary ?: $settings->site_description);
        $seo = array_merge($seo, [
            'title' => $title, 'ogTitle' => $title, 'description' => $description, 'ogDescription' => $description,
            'canonical' => $canonical, 'indexable' => $indexable, 'ogType' => 'article',
            'article' => array_filter([
                'published_time' => $post->published_at?->toAtomString(),
                'modified_time' => $post->updated_at?->toAtomString(),
                'author' => $base.'/',
                'tag' => $post->tagList(),
            ]),
            'robots' => ($indexable ? 'index' : 'noindex').', '.($settings->robots_follow && ! $preview ? 'follow' : 'nofollow'),
            'image' => $media['url'] ?? $seo['image'], 'imageAlt' => $media['alt'] ?? $seo['imageAlt'],
            'imageWidth' => $media['width'] ?? $seo['imageWidth'], 'imageHeight' => $media['height'] ?? $seo['imageHeight'],
            'structured' => [
                '@context' => 'https://schema.org',
                '@graph' => [
                    array_filter([
                        '@type' => 'BlogPosting', '@id' => $canonical.'#post', 'url' => $canonical,
                        'mainEntityOfPage' => $canonical, 'headline' => $post->title, 'description' => $description,
                        'datePublished' => $post->published_at?->toAtomString(), 'dateModified' => $post->updated_at?->toAtomString(),
                        'inLanguage' => $settings->language, 'keywords' => $post->tagList() ? implode(', ', $post->tagList()) : null,
                        'wordCount' => str_word_count(strip_tags($post->body)),
                        'image' => $media['url'] ?? $seo['image'],
                        'author' => ['@type' => 'Person', '@id' => $base.'/#person', 'name' => $settings->name, 'url' => $base.'/'],
                        'publisher' => ['@id' => $base.'/#person'],
                        'isPartOf' => ['@type' => 'Blog', '@id' => $base.'/blog', 'url' => $base.'/blog'],
                    ]),
                    [
                        '@type' => 'BreadcrumbList',
                        'itemListElement' => [
                            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $base.'/'],
                            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Blog', 'item' => $base.'/blog'],
                            ['@type' => 'ListItem', 'position' => 3, 'name' => $post->title, 'item' => $canonical],
                        ],
                    ],
                ],
            ],
        ]);

        if (! $preview) {
            $seo = app(PortfolioSeo::class)->withOverrides($seo, '/blog/'.$post->slug);
        }

        return response()->view('portfolio.post', [
            'post' => $post, 'settings' => $settings, 'seo' => $seo, 'preview' => $preview,
            'html' => $content->render($post->body),
            'related' => $this->related($post),
            'image' => $media,
            'feedUrl' => $base.'/blog/feed.xml',
            'fontCss' => app(FontLibrary::class)->css(),
        ])->header('X-Robots-Tag', $seo['robots'])->header('Cache-Control', 'private, no-store');
    }

    /** RSS 2.0 feed of the 20 newest live posts. */
    public function feed(PageContent $content)
    {
        $settings = PortfolioSetting::query()->findOrFail(1);
        if ($settings->maintenance_mode) {
            return $this->maintenance();
        }
        $posts = Post::live()->latest('published_at')->limit(20)->get();

        return response()->view('portfolio.blog-feed', [
            'posts' => $posts, 'settings' => $settings, 'content' => $content,
            'baseUrl' => app(PortfolioSeo::class)->baseUrl($settings),
        ])->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }

    /** Up to three other live posts, those sharing the most tags first, then the newest. */
    private function related(Post $post)
    {
        $tags = collect($post->tagList())->map(fn ($tag) => Post::tagSlug($tag));

        return Post::live()->whereKeyNot($post->id)->latest('published_at')->limit(30)->get()
            ->sortByDesc(fn (Post $other) => collect($other->tagList())->map(fn ($tag) => Post::tagSlug($tag))->intersect($tags)->count())
            ->take(3)->values();
    }

    /** "a, b and c" */
    private function listing(array $items): string
    {
        return count($items) > 1 ? implode(', ', array_slice($items, 0, -1)).' and '.end($items) : (string) ($items[0] ?? '');
    }

    private function maintenance()
    {
        return response()->view('maintenance', [], 503)->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
