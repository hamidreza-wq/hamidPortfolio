<?php

namespace App\Http\Controllers;

use App\Models\PortfolioSection;
use App\Models\PortfolioSetting;
use App\Models\Post;
use App\Models\Project;
use App\Models\SkillCategory;
use App\Models\SocialLink;
use App\Models\Testimonial;
use App\Services\ContactSubmissionGuard;
use App\Services\FontLibrary;
use App\Services\MediaLibrary;
use App\Services\MenuBuilder;
use App\Services\PortfolioRenderer;
use App\Services\PortfolioSeo;
use App\Support\PublicAsset;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PublicPortfolioController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->renderPortfolio($request, false);
    }

    public function preview(Request $request): Response
    {
        return $this->renderPortfolio($request, true);
    }

    public function previewPayloadForAdmin(): array
    {
        $payload = $this->payload(PortfolioSetting::query()->findOrFail(1), true);

        // The admin live preview matches projects by repository name, so it gets every
        // name back; the public payload only carries names of public repositories.
        $repositories = Project::query()->pluck('repository_url', 'slug');
        $payload['projects'] = array_map(fn (array $project) => [
            ...$project,
            'repo' => $this->repositoryName($repositories[$project['slug']] ?? null),
        ], $payload['projects']);

        return $payload;
    }

    private function repositoryName(?string $url): string
    {
        return basename(parse_url((string) $url, PHP_URL_PATH) ?: '');
    }

    public function asset(string $asset): Response
    {
        $allowed = ['styles.css', 'app.mjs', 'portfolio-data.mjs', 'favicon.svg'];
        abort_unless(in_array($asset, $allowed, true), 404);

        $path = dirname(base_path()).DIRECTORY_SEPARATOR.$asset;
        abort_unless(is_file($path) && is_readable($path), 404);

        $types = [
            'styles.css' => 'text/css; charset=UTF-8',
            'app.mjs' => 'text/javascript; charset=UTF-8',
            'portfolio-data.mjs' => 'text/javascript; charset=UTF-8',
            'favicon.svg' => 'image/svg+xml',
        ];

        $fingerprinted = request()->query('v') !== null && request()->query('v') === PublicAsset::version($asset);

        return response(file_get_contents($path), 200, [
            'Content-Type' => $types[$asset],
            'Cache-Control' => ! app()->isProduction() ? 'no-store' : ($fingerprinted ? 'public, max-age=31536000, immutable' : 'public, max-age=300'),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function renderPortfolio(Request $request, bool $isPreview): Response
    {
        $settings = PortfolioSetting::query()->find(1);
        abort_unless($settings, 503, 'Portfolio content has not been installed. Run the migrations and seed command first.');

        if ($settings->maintenance_mode && ! $isPreview) {
            return response()->view('maintenance', [], 503)
                ->header('X-Robots-Tag', 'noindex, nofollow')
                ->header('Cache-Control', 'private, no-store');
        }

        $htmlPath = dirname(base_path()).DIRECTORY_SEPARATOR.'index.html';
        abort_unless(is_file($htmlPath) && is_readable($htmlPath), 503, 'Portfolio frontend could not be loaded.');
        $html = file_get_contents($htmlPath);
        $payload = $this->payload($settings, $isPreview);
        $html = app(PortfolioRenderer::class)->render($html, $payload);
        $serialized = json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        $previewFlag = $isPreview ? 'window.portfolioPreview = true;' : '';
        $marker = '<script type="module" src="/app.mjs"></script>';
        $script = '<script>window.portfolioPayload = '.$serialized.';'.$previewFlag.'</script>'.$marker;
        $html = str_replace($marker, $script, $html, $replacements);
        abort_unless($replacements === 1, 500, 'Portfolio integration marker is missing from index.html.');
        $html = str_replace(['href="/styles.css"', 'src="/app.mjs"'], ['href="'.PublicAsset::url('styles.css').'"', 'src="'.PublicAsset::url('app.mjs').'"'], $html);

        $seo = app(PortfolioSeo::class)->metadata($settings, preview: $isPreview);
        if (! $isPreview) {
            $seo = app(PortfolioSeo::class)->withOverrides($seo, '/');
        }
        $html = preg_replace('/<title>.*?<\\/title>/s', '', $html, 1);
        $html = preg_replace_callback('/<meta\\b[^>]*>/i', function (array $match) use ($settings): string {
            $tag = $match[0];
            if (preg_match('/\\bname="theme-color"/i', $tag)) {
                return '<meta name="theme-color" content="'.e($settings->color_background).'">';
            }
            if (preg_match('/\\bname="description"/i', $tag)
                || preg_match('/\\b(?:property|name)="(?:og:|twitter:|robots)/i', $tag)) {
                return '';
            }

            return $tag;
        }, $html) ?? $html;
        $html = preg_replace('/<link\\s+rel="canonical"[^>]*>/i', '', $html) ?? $html;
        $html = preg_replace('/<html\\b[^>]*>/i', '<html lang="'.e($seo['language']).'"'.app(PortfolioRenderer::class)->themeAttributes($settings).'>', $html, 1) ?? $html;
        $html = str_replace('</head>', app(PortfolioSeo::class)->tags($seo).'<style>'.app(FontLibrary::class)->css().'</style></head>', $html);
        if (! $isPreview) {
            $consentUi = view('portfolio.analytics-consent', [
                'measurementId' => config('services.google_analytics.measurement_id'),
            ])->render();
            $html = str_replace('</body>', $consentUi.'</body>', $html);
        }

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->header('X-Robots-Tag', $seo['robots'])
            ->header('Cache-Control', 'private, no-store');
    }

    private function payload(PortfolioSetting $settings, bool $isPreview = false): array
    {
        $projects = Project::query()
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Project $project) => [
                'name' => $project->name,
                'slug' => $project->slug,
                'detailUrl' => route('portfolio.projects.show', $project->slug),
                'status' => $project->status,
                'featured' => $project->is_featured,
                'image' => app(MediaLibrary::class)->publicPayload($project->media_asset_id),
                'gallery' => collect($project->gallery_media_ids ?? [])->map(fn ($id) => app(MediaLibrary::class)->publicPayload($id))->filter()->values()->all(),
                'category' => $project->category,
                'categoryLabel' => $project->category_label,
                // A private repository's name stays out of the page source.
                'repo' => $project->repository_is_public ? $this->repositoryName($project->repository_url) : null,
                'sourcePublic' => $project->repository_is_public,
                'repositoryUrl' => $project->repository_is_public ? $project->repository_url : null,
                'sortOrder' => $project->sort_order,
                'liveUrl' => $project->live_url_verified ? $project->live_url : null,
                'description' => $project->description,
                'detail' => $project->details,
                'technologies' => $project->technologies ?? [],
                'features' => $project->features ?? [],
                'visual' => $project->visual,
                'visualLabel' => $project->visual_label,
            ])->all();

        return [
            'profile' => [
                'name' => $settings->name,
                'title' => $settings->professional_title,
                'github' => $settings->github_url,
                'email' => $settings->email,
                'linkedin' => $settings->linkedin_url,
            ],
            'social' => SocialLink::visible()->get()->map->toPayload()->all(),
            // null header = automatic (built from sections), as before.
            'menus' => [
                'header' => app(MenuBuilder::class)->isHeaderCustom() ? app(MenuBuilder::class)->links('header') : null,
                'footer' => app(MenuBuilder::class)->links('footer'),
            ],
            'settings' => [
                'footer_text' => $settings->footer_text,
                'site_title' => $settings->site_title,
                'site_description' => $settings->site_description,
                'canonical_url' => $settings->canonical_url,
                'language' => $settings->language,
                'contact_action_url' => route('contact.store'),
                'csrf_token' => csrf_token(),
                'contact_feedback' => session('contact_status') ?? session('errors')?->first(),
                'contact_submission_token' => app(ContactSubmissionGuard::class)->issueToken(),
            ],
            'theme' => [
                'background' => $settings->color_background,
                'foreground' => $settings->color_foreground,
                'primary' => $settings->color_primary,
                'accent' => $settings->color_accent,
                'cyan' => $settings->color_cyan,
                'font_body' => $settings->font_body,
                'font_heading' => $settings->font_heading,
                'max_width' => $settings->max_width,
                'section_spacing' => $settings->section_spacing,
                'border_radius' => $settings->border_radius,
                'animations_enabled' => $settings->animations_enabled,
                'particles_enabled' => $settings->particles_enabled,
            ],
            'fonts' => app(FontLibrary::class)->payload(),
            'media' => $isPreview ? app(MediaLibrary::class)->options()->map(fn ($media) => app(MediaLibrary::class)->publicPayload($media->id))->filter()->values()->all() : [],
            'sections' => PortfolioSection::query()
                ->when(! $isPreview, fn ($query) => $query->where('is_visible', true))
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                // A Blog section with nothing published yet stays off the public page.
                ->reject(fn (PortfolioSection $section) => ! $isPreview && $section->type === 'blog' && ! Post::live()->exists())
                ->values()
                ->map(fn (PortfolioSection $section) => [
                    'key' => $section->key,
                    'type' => $section->type,
                    'label' => $section->label,
                    'show_in_navigation' => $section->show_in_navigation,
                    'items' => match ($section->type) {
                        'testimonials' => [...Testimonial::published()->limit(20)->get()->map->toSectionItem()->all(), ...($section->items ?? [])],
                        'blog' => $this->latestPosts(),
                        default => $section->items ?? [],
                    },
                    'link' => $section->type === 'blog' ? ['label' => 'All posts', 'url' => '/blog'] : null,
                    'image' => app(MediaLibrary::class)->publicPayload($section->image_media_id),
                    'background' => app(MediaLibrary::class)->publicPayload($section->background_media_id),
                    'background_effect' => $section->background_effect,
                    'spacing_top' => $section->spacing_top,
                    'spacing_bottom' => $section->spacing_bottom,
                    'title' => $section->title,
                    'subtitle' => $section->subtitle,
                    'body' => $section->body,
                    'is_visible' => $section->is_visible,
                    'sort_order' => $section->sort_order,
                ])->all(),
            'projects' => $projects,
            'craft' => SkillCategory::query()
                ->where('is_visible', true)
                ->with(['skills' => fn ($query) => $query->where('is_visible', true)->orderBy('sort_order')])
                ->orderBy('sort_order')
                ->get()
                ->map(fn (SkillCategory $category) => [
                    'title' => $category->title,
                    'items' => $category->skills->pluck('name')->all(),
                ])->all(),
        ];
    }

    /** The newest live posts as section items: a title linking to the post, its date and reading time, and its summary. */
    private function latestPosts(): array
    {
        return Post::live()->latest('published_at')->limit(PortfolioSection::BLOG_POSTS)->get()
            ->map(fn (Post $post) => [
                'title' => $post->title,
                'subtitle' => $post->published_at->format('j F Y').' · '.$post->readingMinutes().' min read',
                'body' => $post->summary ?? '',
                'url' => '/blog/'.$post->slug,
            ])->all();
    }
}
