<?php

namespace Tests\Feature;

use App\Models\ContentRevision;
use App\Models\MediaAsset;
use App\Models\MenuItem;
use App\Models\PortfolioSection;
use App\Models\PortfolioSetting;
use App\Models\Post;
use App\Models\User;
use App\Services\AssetUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BlogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    private function create(array $data = [])
    {
        return $this->actingAs($this->admin)->post('/admin/blog', $data + [
            'title' => 'Hello world', 'body' => "## First words\n\nWhy I started writing.", 'status' => 'published',
        ]);
    }

    public function test_publish_a_post_and_read_it_in_the_list_the_post_page_the_feed_and_the_sitemap(): void
    {
        $this->create(['summary' => 'A first post.', 'tags' => 'Laravel, PHP , laravel'])->assertRedirect();
        $post = Post::sole();
        $this->assertSame('hello-world', $post->slug);
        $this->assertSame(['Laravel', 'PHP'], $post->tags, 'tags are trimmed and de-duplicated');
        $this->assertNotNull($post->published_at, 'publishing without a date dates it now');

        $this->get('/blog')->assertOk()->assertSee('href="http://localhost/blog/hello-world"', false)->assertSee('A first post.')
            ->assertSee('application/rss+xml', false);
        $this->get('/blog/hello-world')->assertOk()
            ->assertSee('<h1>Hello world</h1>', false)->assertSee('<h2>First words</h2>', false)
            ->assertSee('<link rel="canonical" href="http://localhost/blog/hello-world">', false)
            ->assertSee('"@type":"BlogPosting"', false)->assertSee('1 min read');
        $this->get('/blog?tag=php')->assertOk()->assertSee('Posts tagged “PHP”', false)->assertSee('Hello world');
        $this->get('/blog?tag=rust')->assertNotFound();

        $feed = $this->get('/blog/feed.xml')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8')->getContent();
        $this->assertNotFalse(simplexml_load_string($feed), 'the feed is valid XML');
        $this->assertStringContainsString('<link>http://localhost/blog/hello-world</link>', $feed);
        $this->assertStringContainsString('<category>Laravel</category>', $feed);

        $this->get('/sitemap.xml')->assertSee('http://localhost/blog/hello-world')->assertSee('http://localhost/blog</loc>', false);
    }

    public function test_drafts_and_scheduled_posts_are_hidden_but_previewable_and_keep_their_date(): void
    {
        $this->create(['title' => 'Draft one', 'status' => 'draft']);
        $this->create(['title' => 'Later', 'published_at' => now()->addDay()->format('Y-m-d H:i:s')]);
        $this->create(['title' => 'Old news', 'published_at' => '2024-03-01 09:00:00']);

        $this->get('/blog/draft-one')->assertNotFound();
        $this->get('/blog/later')->assertNotFound();
        $this->get('/blog')->assertDontSee('Later')->assertDontSee('Draft one')->assertSee('1 March 2024');
        $this->get('/blog/feed.xml')->assertDontSee('/blog/later');
        $this->get('/sitemap.xml')->assertDontSee('/blog/later');

        $later = Post::where('slug', 'later')->sole();
        $this->assertTrue($later->isScheduled());
        $this->actingAs($this->admin)->get("/admin/blog/{$later->id}/preview")->assertOk()
            ->assertSee('Preview: Scheduled for')->assertSee('noindex', false);
        auth()->logout();
        $this->get("/admin/blog/{$later->id}/preview")->assertRedirect('/admin/login');

        $old = Post::where('slug', 'old-news')->sole();
        $this->actingAs($this->admin)->put("/admin/blog/{$old->id}", ['title' => 'Old news', 'slug' => 'old-news', 'body' => 'Edited', 'status' => 'published'])
            ->assertSessionHas('status');
        $this->assertSame('2024-03-01 09:00', $old->fresh()->published_at->format('Y-m-d H:i'), 'editing keeps the original date');

        $this->travel(2)->days();
        $this->get('/blog/later')->assertOk();
    }

    public function test_addresses_tags_and_the_pages_route_do_not_collide(): void
    {
        $this->create(['title' => 'X', 'slug' => 'feed'])->assertSessionHasErrors('slug');
        $this->create();
        $this->create(['title' => 'Again', 'slug' => 'hello-world'])->assertSessionHasErrors('slug');
        $this->create(['title' => 'Tagged', 'tags' => implode(',', range(1, 9))])->assertSessionHasErrors('tags');

        $this->actingAs($this->admin)->post('/admin/pages', ['title' => 'Blog', 'slug' => 'blog', 'body' => 'x', 'status' => 'published'])
            ->assertSessionHasErrors('slug');
        $this->get('/blog')->assertOk();
    }

    public function test_content_is_safe_markdown_and_images_in_posts_count_as_in_use(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('portfolio-media/test.png', 'png');
        $media = MediaAsset::create(['label' => 'Test', 'original_name' => 'test.png', 'disk' => 'public', 'path' => 'portfolio-media/test.png',
            'mime_type' => 'image/png', 'size_bytes' => 3, 'width' => 1, 'height' => 1, 'alt_text' => 'Test', 'reencoded' => true]);
        $this->create(['title' => 'Safe', 'body' => "<script>alert(1)</script>\n\n[bad](javascript:alert(1))\n\n![remote](https://evil.example/x.png)\n\n![ours](/media/{$media->id})"]);

        $html = $this->get('/blog/safe')->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringNotContainsString('javascript:alert', $html);
        $this->assertStringNotContainsString('evil.example', $html);
        $this->assertStringContainsString('<img loading="lazy" src="/media/'.$media->id.'"', $html);
        $this->assertStringContainsString('src=&quot;http://localhost/media/'.$media->id, $this->get('/blog/feed.xml')->getContent(), 'feed images use full addresses');

        $this->assertContains('posts #'.Post::sole()->id, app(AssetUsage::class)->media($media));
    }

    public function test_edit_records_history_and_restore_brings_it_back_with_tags(): void
    {
        $this->create(['tags' => 'Laravel']);
        $post = Post::sole();
        $this->actingAs($this->admin)->put("/admin/blog/{$post->id}", ['title' => 'Hello v2', 'slug' => 'hello-world', 'body' => 'New text', 'tags' => 'Other', 'status' => 'published'])
            ->assertSessionHas('status');
        $this->get('/blog/hello-world')->assertSee('New text');

        $revision = ContentRevision::where('scope', 'post')->latest('id')->first();
        $this->assertSame('Hello world', $revision->snapshot['title']);
        $this->actingAs($this->admin)->post("/admin/revisions/{$revision->id}/restore", ['confirm' => '1'])->assertSessionHas('status');
        $this->get('/blog/hello-world')->assertSee('Why I started writing.');
        $this->assertSame(['Laravel'], $post->fresh()->tags);
    }

    public function test_trash_restore_duplicate_and_permanent_delete(): void
    {
        $this->create();
        $post = Post::sole();

        $this->actingAs($this->admin)->post("/admin/blog/{$post->id}/duplicate")->assertRedirect();
        $copy = Post::where('slug', 'hello-world-copy')->sole();
        $this->assertSame('draft', $copy->status);
        $this->assertNull($copy->published_at);

        $this->actingAs($this->admin)->delete("/admin/blog/{$post->id}")->assertRedirect('/admin/blog');
        $this->get('/blog/hello-world')->assertNotFound();

        $this->actingAs($this->admin)->post("/admin/blog/{$post->id}/restore")->assertRedirect();
        $this->get('/blog/hello-world')->assertOk();

        $this->actingAs($this->admin)->delete("/admin/blog/{$post->id}");
        $this->actingAs($this->admin)->delete("/admin/blog/{$post->id}/permanently")->assertSessionHasErrors('confirm');
        $this->actingAs($this->admin)->delete("/admin/blog/{$post->id}/permanently", ['confirm' => '1'])->assertSessionHas('status');
        $this->assertNull(Post::withTrashed()->find($post->id));
    }

    public function test_blog_menu_link_shows_only_once_a_post_is_live(): void
    {
        MenuItem::create(['menu' => 'footer', 'type' => 'page', 'target' => 'blog', 'is_enabled' => true, 'sort_order' => 10]);
        $this->assertStringNotContainsString('href="/blog"', $this->get('/')->getContent());

        $this->create();
        $this->assertStringContainsString('href="/blog"', $this->get('/')->getContent());
    }

    public function test_a_blog_section_shows_the_three_newest_live_posts_on_the_home_page(): void
    {
        PortfolioSection::create(['key' => 'section-latest-posts', 'type' => 'blog', 'label' => 'Blog', 'title' => 'Latest posts',
            'is_visible' => true, 'show_in_navigation' => true, 'sort_order' => 60, 'items' => [['title' => 'Typed item']],
            'background_effect' => 'none', 'spacing_top' => 100, 'spacing_bottom' => 100]);
        $this->assertStringNotContainsString('id="section-latest-posts"', $this->get('/')->getContent(), 'hidden until a post is live');

        foreach (['First', 'Second', 'Third', 'Fourth'] as $day => $title) {
            $this->create(['title' => $title, 'summary' => "Summary of {$title}.", 'published_at' => '2026-11-0'.($day + 1).' 09:00:00']);
        }
        $this->create(['title' => 'Draft post', 'status' => 'draft']);
        $this->create(['title' => 'Future post', 'published_at' => now()->addWeek()->format('Y-m-d H:i:s')]);

        // The home page renderer writes non-ASCII characters as HTML entities.
        $html = html_entity_decode($this->get('/')->assertOk()->getContent(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('id="section-latest-posts"', $html);
        $this->assertMatchesRegularExpression('~<a href="/blog/fourth">Fourth</a>.*<a href="/blog/third">Third</a>.*<a href="/blog/second">Second</a>~s', $html, 'newest first');
        $this->assertStringContainsString('4 November 2026 · 1 min read', $html);
        $this->assertStringContainsString('Summary of Fourth.', $html);
        $this->assertStringContainsString('href="/blog">All posts →</a>', $html);
        foreach (['/blog/first"', 'Draft post', 'Future post', 'Typed item'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }
        $this->assertSame('blog', collect($this->getJsonPayload($html)['sections'])->firstWhere('key', 'section-latest-posts')['type']);
    }

    private function getJsonPayload(string $html): array
    {
        preg_match('~window\.portfolioPayload = (\{.*?\});~s', $html, $match);

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_posts_are_articles_with_breadcrumbs_short_titles_related_posts_and_site_links(): void
    {
        $this->create(['title' => 'A rather long title about everything that happened in AI last month', 'tags' => 'AI, Models']);
        $this->create(['title' => 'Short one', 'tags' => 'AI']);
        $this->create(['title' => 'Unrelated', 'tags' => 'Cooking']);

        $html = $this->get('/blog/a-rather-long-title-about-everything-that-happened-in-ai-last-month')->assertOk()->getContent();
        $this->assertStringContainsString('<title>A rather long title about everything that happened in AI last month</title>', $html, 'no name suffix past 60 characters');
        $this->assertStringContainsString('<meta property="og:type" content="article">', $html);
        $this->assertStringContainsString('<meta property="article:published_time"', $html);
        $this->assertStringContainsString('<meta property="article:tag" content="Models">', $html);
        $this->assertStringContainsString('"@type":"BreadcrumbList"', $html);
        $this->assertMatchesRegularExpression('~More posts.*/blog/short-one.*/blog/unrelated~s', $html, 'posts sharing tags come first');
        $this->assertStringContainsString('<header class="site-bar">', $html);
        $this->assertStringContainsString('<title>Short one — '.PortfolioSetting::find(1)->name.'</title>', $this->get('/blog/short-one')->getContent());

        // The posts share a publish second, so the topic order isn't fixed; each topic must be named.
        preg_match('~<meta name="description" content="([^"]*)">~', html_entity_decode($this->get('/blog')->getContent(), ENT_QUOTES), $description);
        foreach (['AI', 'Models', 'Cooking'] as $topic) {
            $this->assertMatchesRegularExpression('~\b'.$topic.'\b~', $description[1], 'the blog description names its topics');
        }
        $this->assertStringContainsString(' on ', $description[1]);
    }

    public function test_site_verification_tags_are_added_only_when_configured(): void
    {
        $this->assertStringNotContainsString('google-site-verification', $this->get('/')->getContent());
        config(['services.site_verification.google' => 'abc123', 'services.site_verification.bing' => 'def456']);
        $this->create();
        foreach (['/', '/blog', '/blog/hello-world'] as $path) {
            $this->get($path)->assertSee('<meta name="google-site-verification" content="abc123">', false)
                ->assertSee('<meta name="msvalidate.01" content="def456">', false);
        }
    }

    public function test_admin_list_search_and_access(): void
    {
        $this->get('/admin/blog')->assertRedirect('/admin/login');
        $this->create(['title' => 'Speaking notes', 'status' => 'draft']);

        $this->actingAs($this->admin)->get('/admin/blog')->assertOk()->assertSee('Speaking notes')->assertSee('Drafts · 1');
        $this->actingAs($this->admin)->get('/admin/blog?view=published')->assertOk()->assertDontSee('/blog/speaking-notes');
        $this->actingAs($this->admin)->get('/admin/blog/create')->assertOk()->assertSee('New post');
        $this->actingAs($this->admin)->get('/admin')->assertSee('href="http://localhost/admin/blog"', false);
        $groups = $this->actingAs($this->admin)->getJson('/admin/search?q=Speaking')->json('groups');
        $this->assertSame('Speaking notes', collect($groups)->firstWhere('type', 'posts')['items'][0]['title']);
    }
}
