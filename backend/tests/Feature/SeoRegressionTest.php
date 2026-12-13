<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use App\Models\Page;
use App\Models\PortfolioSetting;
use App\Models\Post;
use App\Models\Project;
use App\Models\SeoOverride;
use App\Models\SeoRedirect;
use App\Models\User;
use App\Services\Seo\SeoAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Site-wide SEO guarantees (0.7.0): every public page renders with unique,
 * valid metadata and structured data, the sitemap lists exactly the public
 * indexable pages, private areas stay out of search, and the SEO dashboard
 * stores only safe values.
 */
class SeoRegressionTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://portfolio.example';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('public');
        PortfolioSetting::findOrFail(1)->update(['canonical_url' => self::BASE, 'indexing_enabled' => true, 'maintenance_mode' => false]);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $image = $this->image();
        Page::create(['title' => 'Software developer in Glasgow', 'slug' => 'software-developer-glasgow', 'status' => 'published',
            'summary' => 'Laravel and React web apps built in Glasgow for clients across the UK, with shipped work to look at.',
            'body' => "## What I build\n\nWeb apps. See [my work](/#work) and the [blog](/blog).", 'media_asset_id' => $image->id]);
        Post::create(['title' => 'Laravel security fixes this month', 'slug' => 'laravel-security-fixes', 'status' => 'published',
            'published_at' => now()->subDay(), 'summary' => 'Which Laravel security advisories landed this month and what to update first.',
            'body' => "## The fixes\n\nUpdate now. Read about [the Glasgow page](/software-developer-glasgow).", 'tags' => ['Laravel', 'Security'], 'media_asset_id' => $image->id]);
        Post::create(['title' => 'A second post about testing', 'slug' => 'second-post', 'status' => 'published',
            'published_at' => now()->subDays(2), 'summary' => 'Notes on writing tests that keep search metadata from breaking quietly.',
            'body' => 'Tests help.', 'tags' => ['Testing']]);
        Page::create(['title' => 'Draft page', 'slug' => 'draft-page', 'status' => 'draft', 'summary' => 'Not ready', 'body' => 'x']);
        Page::create(['title' => 'Hidden page', 'slug' => 'hidden-page', 'status' => 'published', 'noindex' => true, 'summary' => 'A page kept out of search on purpose for testing.', 'body' => 'x']);
    }

    public function test_every_public_page_passes_the_audit_with_unique_metadata(): void
    {
        $report = app(SeoAudit::class)->run();
        $pages = collect($report['pages']);
        $this->assertGreaterThanOrEqual(8, $pages->count());
        $errors = $pages->flatMap(fn ($page) => collect($page['issues'])->where('level', 'error')->map(fn ($issue) => $page['path'].': '.$issue['message']));
        $this->assertSame([], $errors->values()->all(), 'No public page may have an SEO error.');

        $indexed = $pages->where('indexIntended', true);
        foreach ($indexed as $page) {
            $this->assertSame(200, $page['status'], $page['path']);
            $this->assertNotSame('', $page['title'], $page['path'].' has a title');
            $this->assertNotSame('', $page['description'], $page['path'].' has a description');
            $this->assertCount(1, $page['h1'], $page['path'].' has exactly one h1');
            $this->assertSame($page['url'], $page['canonical'], $page['path'].' is its own canonical');
            $this->assertStringNotContainsString('noindex', $page['robots'], $page['path'].' is indexable');
            $this->assertTrue($page['inSitemap'], $page['path'].' is in the sitemap');
            $this->assertNotSame([], $page['schemaTypes'], $page['path'].' has structured data');
            $this->assertSame([], $page['brokenLinks'], $page['path'].' has no broken internal links');
            $this->assertSame(0, $page['imagesWithoutAlt'], $page['path'].' images have alt text');
            foreach ($page['schemaJson'] as $schema) {
                $this->assertSame([], app(SeoAudit::class)->schemaProblems($schema), $page['path'].' structured data is valid');
            }
        }
        $this->assertSame($indexed->count(), $indexed->pluck('title')->unique()->count(), 'Titles are unique.');
        $this->assertSame($indexed->count(), $indexed->pluck('description')->unique()->count(), 'Descriptions are unique.');
        $this->assertFalse($pages->firstWhere('path', '/hidden-page')['inSitemap']);
    }

    public function test_sitemap_lists_only_public_indexable_pages_that_answer_200(): void
    {
        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
        $document = new \DOMDocument;
        $this->assertTrue($document->loadXML($xml), 'The sitemap is well-formed XML.');
        $this->assertSame('http://www.sitemaps.org/schemas/sitemap/0.9', $document->documentElement->namespaceURI);
        $urls = array_map(fn ($node) => $node->textContent, iterator_to_array($document->getElementsByTagName('loc')));
        $this->assertSame(count($urls), count(array_unique($urls)), 'No duplicate URLs.');
        foreach ($urls as $url) {
            $this->assertStringStartsWith(self::BASE.'/', $url);
            $path = substr($url, strlen(self::BASE)) ?: '/';
            $this->assertDoesNotMatchRegularExpression('~^/(admin|preview|testimonials/new|login)~', $path);
            $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'index, follow');
        }
        foreach (['/', '/privacy', '/blog', '/blog/laravel-security-fixes', '/software-developer-glasgow', '/projects/'.Project::where('is_published', true)->value('slug')] as $path) {
            $this->assertContains(self::BASE.rtrim($path, '/').($path === '/' ? '/' : ''), $urls, $path.' is listed');
        }
        foreach (['draft-page', 'hidden-page'] as $slug) {
            $this->assertNotContains(self::BASE.'/'.$slug, $urls);
        }
    }

    public function test_private_areas_are_never_indexable(): void
    {
        $this->get('/admin/login')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/admin')->assertRedirect()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->actingAs($this->admin)->get('/admin/seo')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/testimonials/new')->assertHeader('X-Robots-Tag', 'noindex');
        $this->get('/robots.txt')->assertOk()
            ->assertSee("Disallow: /admin\n", false)->assertSee("Disallow: /preview\n", false)
            ->assertSee('Sitemap: '.self::BASE.'/sitemap.xml', false)
            ->assertDontSee("Disallow: /\n", false);
    }

    public function test_blog_tag_and_later_pages_are_followed_but_not_indexed(): void
    {
        $this->get('/blog?tag=laravel')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertSee('rel="canonical" href="'.self::BASE.'/blog?tag=laravel"', false);
        $this->get('/blog')->assertOk()->assertHeader('X-Robots-Tag', 'index, follow')
            ->assertSee('<title>Blog — Hamid Reza Bayat', false);
    }

    public function test_redirects_from_old_addresses_never_hide_live_pages_or_chain(): void
    {
        $this->actingAs($this->admin);
        $slug = Project::where('is_published', true)->value('slug');
        $this->post('/admin/seo/redirects', ['from_path' => '/Old-Work/', 'to_path' => '/projects/'.$slug, 'status_code' => 301])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('seo_redirects', ['from_path' => '/old-work']);
        auth()->logout();
        $this->get('/old-work?ref=x')->assertStatus(301)->assertRedirect('/projects/'.$slug.'?ref=x');
        $this->assertSame(1, SeoRedirect::sole()->hits);

        $this->actingAs($this->admin);
        $this->post('/admin/seo/redirects', ['from_path' => '/blog', 'to_path' => '/', 'status_code' => 301])->assertSessionHasErrors('from_path');
        $this->post('/admin/seo/redirects', ['from_path' => '/admin/users', 'to_path' => '/', 'status_code' => 301])->assertSessionHasErrors('from_path');
        $this->post('/admin/seo/redirects', ['from_path' => '/loop', 'to_path' => '/loop', 'status_code' => 301])->assertSessionHasErrors('to_path');
        $this->post('/admin/seo/redirects', ['from_path' => '/chain', 'to_path' => '/old-work', 'status_code' => 301])->assertSessionHasErrors('to_path');
        $this->post('/admin/seo/redirects', ['from_path' => '/x', 'to_path' => 'javascript:alert(1)', 'status_code' => 301])->assertSessionHasErrors('to_path');
        $this->post('/admin/seo/redirects', ['from_path' => '/x', 'to_path' => '//evil.example', 'status_code' => 301])->assertSessionHasErrors('to_path');
        $this->post('/admin/seo/redirects', ['from_path' => '/removed', 'status_code' => 410])->assertSessionHasNoErrors();
        $this->assertSame(1, SeoRedirect::where('status_code', 410)->count());
        auth()->logout();
        $this->get('/removed')->assertStatus(410);
        $this->post('/old-work')->assertStatus(405);
    }

    public function test_dashboard_overrides_are_plain_text_and_apply_to_the_page(): void
    {
        $this->actingAs($this->admin);
        $this->get('/admin/seo')->assertOk()->assertSee('Titles and descriptions')->assertSee('/software-developer-glasgow');
        $this->get('/admin/seo/page?path=/blog')->assertOk()->assertSee('Google search preview')->assertSee('Social card preview');
        $this->get('/admin/seo/page?path=/admin')->assertNotFound();

        $this->put('/admin/seo/page', ['path' => '/', 'title' => '<script>alert(1)</script>'])->assertSessionHasErrors('title');
        $this->put('/admin/seo/page', ['path' => '/', 'canonical_url' => 'https://evil.example/'])->assertSessionHasErrors('canonical_url');
        $this->put('/admin/seo/page', ['path' => '/', 'title' => 'Hamid — Glasgow software developer', 'description' => 'A   description "quoted" & kept as text.'])
            ->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/')->assertOk()
            ->assertSee('<title>Hamid — Glasgow software developer</title>', false)
            ->assertSee('content="A description &quot;quoted&quot; &amp; kept as text."', false);

        $this->actingAs($this->admin)->put('/admin/seo/page', ['path' => '/privacy', 'noindex' => '1'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/privacy')->assertHeader('X-Robots-Tag', 'noindex, follow');
        $this->get('/sitemap.xml')->assertDontSee(self::BASE.'/privacy<', false);

        // Clearing every field removes the override again.
        $this->actingAs($this->admin)->put('/admin/seo/page', ['path' => '/privacy', 'noindex' => '0'])->assertSessionHasNoErrors();
        $this->assertNull(SeoOverride::where('path', '/privacy')->first());
    }

    public function test_bulk_edit_writes_to_the_items_own_fields(): void
    {
        $project = Project::where('is_published', true)->firstOrFail();
        $this->actingAs($this->admin)->put('/admin/seo/bulk', ['pages' => [
            ['path' => '/projects/'.$project->slug, 'title' => 'Bulk project title', 'description' => 'Bulk project description that is long enough to be useful.'],
            ['path' => '/blog', 'title' => 'Bulk blog title', 'description' => ''],
            ['path' => '/not-a-page', 'title' => 'Ignored', 'description' => ''],
        ]])->assertSessionHas('status');
        $this->assertSame('Bulk project title', $project->fresh()->seo_title);
        $this->assertSame('Bulk blog title', SeoOverride::where('path', '/blog')->value('title'));
        $this->assertNull(SeoOverride::where('path', '/not-a-page')->first());
        auth()->logout();
        $this->get('/blog')->assertSee('<title>Bulk blog title</title>', false);
    }

    public function test_alt_text_report_export_and_permissions(): void
    {
        $image = MediaAsset::firstOrFail();
        $this->actingAs($this->admin)->get('/admin/seo/images')->assertOk()->assertSee($image->label);
        $this->put('/admin/seo/images', ['alt' => [$image->id => 'A <b>bold</b> claim']])->assertSessionHasErrors();
        $this->put('/admin/seo/images', ['alt' => [$image->id => 'Cover artwork for a project']])->assertSessionHasNoErrors();
        $this->assertSame('Cover artwork for a project', $image->fresh()->alt_text);

        $this->get('/admin/seo/export?format=md')->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')->assertSee('# SEO audit');
        $csv = $this->get('/admin/seo/export?format=csv')->assertOk()->getContent();
        $this->assertStringStartsWith('path,label,type,title', $csv);
        $this->get('/admin/seo/indexing')->assertOk()->assertSee('robots.txt')->assertSee('PageSpeed Insights');

        $support = User::factory()->create(['is_admin' => true, 'role' => 'support']);
        $this->actingAs($support)->get('/admin/seo')->assertForbidden();
        $seo = User::factory()->create(['is_admin' => true, 'role' => 'seo']);
        $this->actingAs($seo)->get('/admin/seo')->assertOk();
    }

    public function test_images_are_cacheable_sized_and_offered_as_webp(): void
    {
        $image = MediaAsset::firstOrFail();
        $this->get('/media/'.$image->id.'?v='.$image->version())->assertOk()->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
        $this->get('/media/'.$image->id)->assertOk()->assertHeader('Cache-Control', 'max-age=300, public');
        $html = $this->get('/blog/laravel-security-fixes')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~<img class="project-featured-image" src="[^"]+\?v=[a-f0-9]{12}" alt="Verified screenshot" width="40" height="21"[^>]*fetchpriority="high"~', $html);
        $this->assertStringContainsString('/styles.css?v=', $html, 'the stylesheet address is fingerprinted');
        if (function_exists('imagewebp')) {
            $this->assertStringContainsString('type="image/webp"', $html);
            $this->get('/media/'.$image->id.'?v='.$image->version().'&format=webp')->assertOk()->assertHeader('Content-Type', 'image/webp');
        }
    }

    private function image(): MediaAsset
    {
        // A real (noisy, so WebP is smaller) 40x21 PNG.
        $canvas = imagecreatetruecolor(40, 21);
        for ($x = 0; $x < 40; $x++) {
            for ($y = 0; $y < 21; $y++) {
                imagesetpixel($canvas, $x, $y, imagecolorallocate($canvas, ($x * 7) % 256, ($y * 11) % 256, ($x * $y) % 256));
            }
        }
        ob_start();
        imagepng($canvas, null, 0);
        $png = ob_get_clean();
        Storage::disk('public')->put('media/cover.png', $png);

        return MediaAsset::create(['label' => 'Project cover – Test', 'original_name' => 'cover.png', 'disk' => 'public', 'path' => 'media/cover.png',
            'mime_type' => 'image/png', 'size_bytes' => strlen($png), 'width' => 40, 'height' => 21, 'alt_text' => 'Verified screenshot']);
    }
}
