<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\PortfolioSection;
use App\Models\PortfolioSetting;
use App\Models\Post;
use App\Models\Project;
use App\Services\FontLibrary;
use App\Services\MediaLibrary;
use App\Services\PortfolioSeo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ProjectDetailController extends Controller
{
    public function show(string $slug)
    {
        $project = Project::query()->where('is_published', true)->where('slug', $slug)->first();
        if (! $project) {
            $projectId = DB::table('project_slug_redirects')->where('slug', $slug)->value('project_id');
            $redirectedProject = $projectId ? Project::query()->where('is_published', true)->find($projectId) : null;
            abort_unless($redirectedProject, 404);

            return redirect()->route('portfolio.projects.show', $redirectedProject->slug, 301);
        }
        $settings = PortfolioSetting::query()->findOrFail(1);
        if ($settings->maintenance_mode) {
            return response()->view('maintenance', [], 503)->header('X-Robots-Tag', 'noindex, nofollow');
        }
        $seo = app(PortfolioSeo::class)->withOverrides(app(PortfolioSeo::class)->metadata($settings, $project), '/projects/'.$project->slug);

        return response()->view('portfolio.project', [
            'project' => $project,
            'settings' => $settings,
            'seo' => $seo,
            'fontCss' => app(FontLibrary::class)->css(),
            'image' => app(MediaLibrary::class)->publicPayload($project->media_asset_id),
            'gallery' => collect($project->gallery_media_ids ?? [])->map(fn ($id) => app(MediaLibrary::class)->publicPayload($id))->filter(),
            // The next projects in portfolio order, so each project page links on to others.
            'others' => Project::query()->where('is_published', true)->whereKeyNot($project->id)
                ->orderByRaw('sort_order <= ?', [$project->sort_order])->orderBy('sort_order')->limit(3)->get(),
            'analyticsMeasurementId' => config('services.google_analytics.measurement_id'),
        ])->header('X-Robots-Tag', $seo['robots'])->header('Cache-Control', 'private, no-store');
    }

    public function sitemap()
    {
        $settings = PortfolioSetting::query()->findOrFail(1);
        $projects = $settings->indexing_enabled && ! $settings->maintenance_mode
            ? Project::query()->where('is_published', true)->orderBy('id')->get()
            : collect();

        $excluded = app(PortfolioSeo::class)->excludedPaths($settings);
        $keep = fn (string $path) => ! in_array($path, $excluded, true);
        $projects = $projects->filter(fn (Project $project) => $keep('/projects/'.$project->slug))->values();

        return response()->view('portfolio.sitemap', [
            'settings' => $settings,
            'includeHome' => $keep('/'),
            'includePrivacy' => $keep('/privacy'),
            'includeBlog' => $keep('/blog'),
            'projects' => $projects,
            'pages' => $settings->indexing_enabled && ! $settings->maintenance_mode
                ? Page::live()->where('noindex', false)->orderBy('id')->get()->filter(fn (Page $page) => $keep('/'.$page->slug)) : collect(),
            'posts' => $settings->indexing_enabled && ! $settings->maintenance_mode
                ? Post::live()->where('noindex', false)->latest('published_at')->get()->filter(fn (Post $post) => $keep('/blog/'.$post->slug)) : collect(),
            'baseUrl' => app(PortfolioSeo::class)->baseUrl($settings),
            // The home page shows sections, projects and the latest posts, so it changes whenever any of them do.
            'homeModified' => collect([
                $settings->updated_at,
                PortfolioSection::query()->max('updated_at'),
                $projects->max('updated_at'),
                Post::live()->max('updated_at'),
            ])->filter()->map(fn ($date) => Carbon::parse($date))->max(),
        ])->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots()
    {
        $settings = PortfolioSetting::query()->findOrFail(1);
        $body = "User-agent: *\n";
        if (! $settings->indexing_enabled || $settings->maintenance_mode) {
            $body .= "Disallow: /\n";
        } else {
            // Private areas are listed so well-behaved crawlers skip them; they also answer
            // with "noindex" (X-Robots-Tag), so they stay out of results if linked elsewhere.
            $body .= "Allow: /\nDisallow: /admin\nDisallow: /preview\nDisallow: /testimonials/new\n";
        }
        $body .= 'Sitemap: '.app(PortfolioSeo::class)->baseUrl($settings)."/sitemap.xml\n";

        return response($body)->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    /** RFC 9116 security contact. Expires is always a year ahead, so it never goes stale. */
    public function securityTxt()
    {
        $contact = trim((string) (config('portfolio.security_contact') ?: config('portfolio.contact_recipient')));
        abort_if($contact === '', 404);
        if (! preg_match('~^(mailto:|https://)~i', $contact)) {
            $contact = 'mailto:'.$contact;
        }
        $base = app(PortfolioSeo::class)->baseUrl(PortfolioSetting::query()->findOrFail(1));
        $body = "Contact: {$contact}\n"
            .'Expires: '.now()->addYear()->startOfDay()->utc()->format('Y-m-d\TH:i:s\Z')."\n"
            ."Preferred-Languages: en\n"
            ."Canonical: {$base}/.well-known/security.txt\n";

        return response($body)->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
