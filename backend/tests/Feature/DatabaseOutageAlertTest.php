<?php

namespace Tests\Feature;

use App\Mail\PlatformAlert;
use App\Models\PlatformNotice;
use App\Models\User;
use App\Services\Platform\Notices;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use PDOException;
use RuntimeException;
use Tests\TestCase;

class DatabaseOutageAlertTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Cache::store('file')->forget(Notices::OUTAGE_KEY);
        PlatformNotice::flushEventListeners();
        parent::tearDown();
    }

    private function failSaving(\Throwable $exception): void
    {
        PlatformNotice::saving(function () use ($exception) {
            throw $exception;
        });
    }

    public function test_an_unreachable_database_is_tallied_quietly_and_reported_once_it_is_back(): void
    {
        User::factory()->create(['is_admin' => true, 'email' => 'owner@example.test']);
        Cache::store('file')->forget(Notices::OUTAGE_KEY);
        Log::spy();
        $this->failSaving(new QueryException('mysql', 'select 1', [], new PDOException('SQLSTATE[HY000] [2002] Operation not permitted')));

        app(Notices::class)->event('health:a', 'health', 'high', 'Website error', 'One', 'admin.health');
        app(Notices::class)->event('health:b', 'health', 'high', 'Website error', 'Two', 'admin.health');

        Log::shouldNotHaveReceived('warning');
        $this->assertSame(2, Cache::store('file')->get(Notices::OUTAGE_KEY)['count']);

        PlatformNotice::flushEventListeners();
        Mail::fake();
        $this->artisan('platform:alerts')->assertSuccessful();

        $notice = PlatformNotice::where('title', 'Database was briefly unreachable')->sole();
        $this->assertStringContainsString('2 request(s) failed', $notice->message);
        $this->assertNull(Cache::store('file')->get(Notices::OUTAGE_KEY));
        Mail::assertSent(PlatformAlert::class, fn (PlatformAlert $mail) => $mail->items[0]['title'] === 'Database was briefly unreachable');
    }

    public function test_other_failures_are_still_logged(): void
    {
        Log::spy();
        $this->failSaving(new RuntimeException('Something else'));

        app(Notices::class)->event('health:c', 'health', 'high', 'Website error', 'Three', 'admin.health');

        Log::shouldHaveReceived('warning')->with('Dashboard notification could not be recorded.', \Mockery::any())->once();
        $this->assertNull(Cache::store('file')->get(Notices::OUTAGE_KEY));
    }
}
