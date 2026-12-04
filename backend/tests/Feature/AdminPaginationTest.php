<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Tests\TestCase;

/**
 * The studio does not load Tailwind, so Laravel's default pagination view
 * rendered its chevron SVGs hundreds of pixels tall (Security, 0.6.3). Every
 * ->links() must render the studio's own compact pager instead.
 */
class AdminPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_studio_pager_is_the_default_pagination_view(): void
    {
        $paginator = new LengthAwarePaginator(range(1, 10), 500, 10, 25, ['path' => '/admin/security']);
        $html = $paginator->links()->toHtml();

        $this->assertStringContainsString('class="pager"', $html);
        $this->assertStringContainsString('aria-current="page">25<', $html);
        $this->assertStringContainsString('class="pager-gap"', $html, 'Long page runs collapse into ellipses.');
        $this->assertStringContainsString('>50</a>', $html);
        $this->assertStringNotContainsString('w-5 h-5', $html, 'Tailwind-only sizing must not reach the studio.');
        $this->assertSame(substr_count($html, '<svg'), substr_count($html, 'width="12" height="12"'), 'Every chevron carries its own size.');

        $simple = (new Paginator(range(1, 10), 10, 2, ['path' => '/admin/x']))->hasMorePagesWhen(true)->links()->toHtml();
        $this->assertStringContainsString('class="pager"', $simple);
        $this->assertStringContainsString('rel="prev"', $simple);
        $this->assertStringContainsString('rel="next"', $simple);
    }

    public function test_security_activity_log_renders_the_studio_pager(): void
    {
        $this->seed();
        $admin = User::factory()->create(['is_admin' => true]);
        foreach (range(1, 400) as $i) {
            AuditLog::create(['user_id' => $admin->id, 'action' => 'qa.paginated', 'details' => ['n' => $i]]);
        }

        $this->actingAs($admin)->get('/admin/security?page=7')
            ->assertOk()
            ->assertSee('class="pager"', false)
            ->assertSee('aria-current="page">7<', false)
            ->assertSee('class="pager-gap"', false)
            ->assertSee('rel="prev"', false)
            ->assertSee('rel="next"', false)
            ->assertDontSee('w-5 h-5', false)
            ->assertDontSee('<div class="pagination">', false);
    }

    public function test_one_page_of_results_renders_no_pager(): void
    {
        $this->seed();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get('/admin/testimonials')
            ->assertOk()
            ->assertDontSee('class="pager"', false);
    }
}
