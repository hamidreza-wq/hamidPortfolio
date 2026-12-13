<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\MediaAsset;
use App\Models\Page;
use App\Models\PortfolioSetting;
use App\Models\Post;
use App\Models\Project;
use App\Models\SeoOverride;
use App\Models\SeoRedirect;
use App\Services\MediaLibrary;
use App\Services\PortfolioSeo;
use App\Services\Seo\SeoAudit;
use App\Services\Seo\SeoRedirects;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * SEO management: every public page's search and sharing settings in one place,
 * with the built-in audit, image alternative text, redirects and the sitemap.
 *
 * Every field is plain text. Angle brackets and control characters are refused,
 * and everything is escaped again when printed, so nothing typed here can add
 * markup or scripts to a page.
 */
class SeoController extends Controller
{
    public function __construct(private SeoAudit $audit) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'show' => ['nullable', Rule::in(['all', 'issues', 'errors'])],
            'kind' => ['nullable', Rule::in(['home', 'blog', 'privacy', 'project', 'page', 'post'])],
        ]);
        $report = $this->audit->cached();
        $q = mb_strtolower(trim($filters['q'] ?? ''));
        $pages = collect($report['pages'])
            ->when($q !== '', fn ($pages) => $pages->filter(fn ($page) => str_contains(mb_strtolower($page['path'].' '.$page['label'].' '.$page['title'].' '.$page['description']), $q)))
            ->when(($filters['kind'] ?? null), fn ($pages, $kind) => $pages->where('kind', $kind))
            ->when(($filters['show'] ?? 'all') === 'issues', fn ($pages) => $pages->filter(fn ($page) => $page['issues'] !== []))
            ->when(($filters['show'] ?? 'all') === 'errors', fn ($pages) => $pages->filter(fn ($page) => collect($page['issues'])->contains('level', 'error')))
            ->values();

        return view('admin.seo.index', [
            'report' => $report, 'pages' => $pages, 'filters' => $filters,
            'fields' => collect($report['pages'])->mapWithKeys(fn ($page) => [$page['path'] => $this->fieldValues($page['path'])]),
        ]);
    }

    public function refresh()
    {
        $this->audit->forget();
        $this->audit->cached();

        return back()->with('status', 'The SEO audit was run again just now.');
    }

    public function edit(Request $request)
    {
        $path = $this->knownPath($request->query('path'));
        $result = collect($this->audit->cached()['pages'])->firstWhere('path', $path);

        return view('admin.seo.edit', [
            'path' => $path,
            'page' => collect($this->audit->pages())->firstWhere('path', $path),
            'result' => $result,
            'values' => $this->fieldValues($path),
            'override' => SeoOverride::forPath($path),
            'media' => app(MediaLibrary::class)->options(),
            'base' => app(PortfolioSeo::class)->baseUrl(PortfolioSetting::query()->findOrFail(1)),
        ]);
    }

    public function update(Request $request)
    {
        $path = $this->knownPath($request->input('path'));
        $data = $request->validate([
            'title' => $this->textRules(120),
            'description' => $this->textRules(320),
            'og_title' => $this->textRules(120),
            'og_description' => $this->textRules(320),
            'og_image_media_id' => app(MediaLibrary::class)->selectionRules(),
            'canonical_url' => ['nullable', 'string', 'max:255', function ($attribute, $value, $fail) {
                if ($value !== null && $this->canonicalError($value)) {
                    $fail($this->canonicalError($value));
                }
            }],
            'noindex' => ['nullable', 'boolean'],
        ]);
        DB::transaction(function () use ($path, $data, $request): void {
            $this->saveTitleAndDescription($path, $this->clean($data['title'] ?? null), $this->clean($data['description'] ?? null));
            $this->saveOverride($path, [
                'og_title' => $this->clean($data['og_title'] ?? null),
                'og_description' => $this->clean($data['og_description'] ?? null),
                'og_image_media_id' => $data['og_image_media_id'] ?? null,
                'canonical_url' => $this->clean($data['canonical_url'] ?? null),
                'noindex' => (bool) ($data['noindex'] ?? false),
            ]);
            $this->log($request, 'seo.update', ['path' => $path]);
        });
        $this->audit->forget();

        return redirect()->route('admin.seo.edit', ['path' => $path])->with('status', 'Search settings saved for '.$path.'.');
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'pages' => ['required', 'array', 'max:500'],
            'pages.*.path' => ['required', 'string', 'max:191'],
            'pages.*.title' => $this->textRules(120),
            'pages.*.description' => $this->textRules(320),
        ]);
        $known = array_column($this->audit->pages(), 'path');
        $changed = 0;
        DB::transaction(function () use ($data, $known, &$changed): void {
            foreach ($data['pages'] as $row) {
                if (! in_array($row['path'], $known, true)) {
                    continue;
                }
                $title = $this->clean($row['title'] ?? null);
                $description = $this->clean($row['description'] ?? null);
                $current = $this->fieldValues($row['path']);
                if ($title === $current['title'] && $description === $current['description']) {
                    continue;
                }
                $this->saveTitleAndDescription($row['path'], $title, $description);
                $changed++;
            }
        });
        $this->log($request, 'seo.bulk', ['pages' => $changed]);
        $this->audit->forget();

        return back()->with('status', $changed === 0 ? 'Nothing changed.' : "Saved titles and descriptions for {$changed} page(s).");
    }

    public function images()
    {
        return view('admin.seo.images', [
            'assets' => MediaAsset::query()->orderByRaw("COALESCE(alt_text, '') = '' DESC")->orderBy('label')->paginate(40),
            'missing' => MediaAsset::query()->where(fn ($query) => $query->whereNull('alt_text')->orWhere('alt_text', ''))->count(),
        ]);
    }

    public function updateImages(Request $request)
    {
        $data = $request->validate([
            'alt' => ['required', 'array', 'max:200'],
            'alt.*' => $this->textRules(255),
        ]);
        $changed = 0;
        foreach ($data['alt'] as $id => $alt) {
            $asset = MediaAsset::query()->find((int) $id);
            $alt = $this->clean($alt);
            if ($asset && $asset->alt_text !== $alt) {
                $asset->forceFill(['alt_text' => $alt])->save();
                $changed++;
            }
        }
        $this->log($request, 'seo.alt-text', ['images' => $changed]);
        $this->audit->forget();

        return back()->with('status', $changed === 0 ? 'Nothing changed.' : "Saved alternative text for {$changed} image(s).");
    }

    public function redirects()
    {
        return view('admin.seo.redirects', ['redirects' => SeoRedirect::query()->orderBy('from_path')->paginate(50)]);
    }

    public function storeRedirect(Request $request)
    {
        $data = $request->validate([
            'from_path' => ['required', 'string', 'max:191'],
            'to_path' => ['nullable', 'string', 'max:255', 'required_unless:status_code,410'],
            'status_code' => ['required', Rule::in(array_keys(SeoRedirect::STATUS_CODES))],
            'note' => $this->textRules(191),
        ]);
        $from = SeoRedirects::normalise($data['from_path']);
        if ($from === null || $from === '/' || preg_match(SeoRedirects::RESERVED, $from)) {
            throw ValidationException::withMessages(['from_path' => 'Use an old address on this site, such as /old-page. The home page and dashboard addresses can\'t be redirected.']);
        }
        if ($this->audit->linkState($from, array_column($this->audit->pages(), 'path')) === 'ok') {
            throw ValidationException::withMessages(['from_path' => $from.' is a live page, so a redirect would never be used. Unpublish or rename the page first.']);
        }
        $to = (int) $data['status_code'] === 410 ? '' : SeoRedirects::normaliseTarget((string) $data['to_path']);
        if ($to === null) {
            throw ValidationException::withMessages(['to_path' => 'Use an address on this site (starting with /) or a full https:// address.']);
        }
        if ($to !== '' && str_starts_with($to, '/')) {
            $target = SeoRedirects::normalise($to);
            if ($target === $from) {
                throw ValidationException::withMessages(['to_path' => 'A page can\'t redirect to itself.']);
            }
            if (SeoRedirect::query()->where('from_path', $target)->exists()) {
                throw ValidationException::withMessages(['to_path' => $target.' is itself redirected. Point straight at the final address to avoid a chain.']);
            }
        }
        if (SeoRedirect::query()->where('to_path', $from)->exists()) {
            throw ValidationException::withMessages(['from_path' => 'Another redirect already points to '.$from.'. Change that one to the final address instead of making a chain.']);
        }
        $redirect = SeoRedirect::query()->updateOrCreate(['from_path' => $from], [
            'to_path' => $to, 'status_code' => (int) $data['status_code'], 'note' => $this->clean($data['note'] ?? null),
        ]);
        $this->log($request, 'seo.redirect.save', ['from' => $from, 'to' => $to, 'status' => $redirect->status_code]);
        $this->audit->forget();

        return back()->with('status', 'Redirect saved: '.$from.' → '.($to ?: 'gone (410)').'.');
    }

    public function destroyRedirect(Request $request, SeoRedirect $seoRedirect)
    {
        $seoRedirect->delete();
        $this->log($request, 'seo.redirect.delete', ['from' => $seoRedirect->from_path]);
        $this->audit->forget();

        return back()->with('status', 'Redirect removed: '.$seoRedirect->from_path.'.');
    }

    public function indexing()
    {
        $settings = PortfolioSetting::query()->findOrFail(1);
        $report = $this->audit->cached();

        return view('admin.seo.indexing', [
            'settings' => $settings, 'report' => $report,
            'base' => app(PortfolioSeo::class)->baseUrl($settings),
            'verification' => ['google' => (bool) config('services.site_verification.google'), 'bing' => (bool) config('services.site_verification.bing')],
        ]);
    }

    public function export(Request $request)
    {
        $format = $request->validate(['format' => ['required', Rule::in(['md', 'csv'])]])['format'];
        $report = $this->audit->run();
        $name = 'seo-audit-'.now()->format('Y-m-d-His').'.'.$format;
        $body = $format === 'md' ? $this->audit->markdown($report) : $this->audit->csv($report);

        return response($body, 200, [
            'Content-Type' => $format === 'md' ? 'text/markdown; charset=UTF-8' : 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Current editable values: blank means "worked out automatically". */
    private function fieldValues(string $path): array
    {
        $override = SeoOverride::forPath($path);
        $model = $this->modelFor($path);

        return [
            'title' => $model ? $model->seo_title : $override?->title,
            'description' => $model ? $model->seo_description : $override?->description,
        ];
    }

    private function saveTitleAndDescription(string $path, ?string $title, ?string $description): void
    {
        $model = $this->modelFor($path);
        if ($model) {
            // Projects, pages and posts keep these on the item itself, so their own editors show the same values.
            $model->forceFill(['seo_title' => $title, 'seo_description' => $description])->save();

            return;
        }
        $this->saveOverride($path, ['title' => $title, 'description' => $description]);
    }

    private function saveOverride(string $path, array $values): void
    {
        $override = SeoOverride::query()->firstOrNew(['path' => $path]);
        $override->fill($values);
        if ($override->isEmpty()) {
            $override->exists && $override->delete();

            return;
        }
        $override->save();
    }

    private function modelFor(string $path): ?Model
    {
        if (preg_match('~^/projects/([a-z0-9-]+)$~', $path, $match)) {
            return Project::query()->where('slug', $match[1])->first();
        }
        if (preg_match('~^/blog/([a-z0-9-]+)$~', $path, $match)) {
            return Post::query()->where('slug', $match[1])->first();
        }
        if (! in_array($path, ['/', '/blog', '/privacy'], true) && preg_match('~^/([a-z0-9-]+)$~', $path, $match)) {
            return Page::query()->where('slug', $match[1])->first();
        }

        return null;
    }

    private function knownPath(mixed $path): string
    {
        abort_unless(is_string($path) && in_array($path, array_column($this->audit->pages(), 'path'), true), 404);

        return $path;
    }

    private function canonicalError(string $value): ?string
    {
        $base = app(PortfolioSeo::class)->baseUrl(PortfolioSetting::query()->findOrFail(1));
        if (! str_starts_with($value, $base.'/') || preg_match('~[\s<>"\'`\x00-\x1f\x7f]~', $value) || str_contains($value, '#')) {
            return 'The canonical address must be a page on this site, starting with '.$base.'/.';
        }

        return null;
    }

    private function textRules(int $max): array
    {
        return ['nullable', 'string', 'max:'.$max, 'not_regex:/[<>\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u'];
    }

    private function clean(?string $value): ?string
    {
        $value = trim(preg_replace('/\s+/u', ' ', (string) $value));

        return $value === '' ? null : $value;
    }

    private function log(Request $request, string $action, array $details): void
    {
        AuditLog::create(['user_id' => $request->user()->id, 'action' => $action, 'subject_type' => 'seo',
            'subject_id' => null, 'ip_address' => $request->ip(), 'details' => $details]);
    }
}
