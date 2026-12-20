<?php

namespace Tests\Feature;

use App\Mail\DailyReportMail;
use App\Mail\PlatformAlert;
use App\Mail\WeeklyUpdatesMail;
use App\Models\AdminSetting;
use App\Models\AuditLog;
use App\Models\NotificationPreference;
use App\Models\PlatformNotice;
use App\Models\User;
use App\Services\Alerts;
use App\Services\Health\LogSummary;
use App\Services\PackageUpdates;
use App\Services\Platform\Notices;
use App\Services\VulnerabilityCheck;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/** 0.8.0: every update, error and piece of unusual activity is emailed to administrators. */
class AlertEmailsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::factory()->create(['is_admin' => true, 'email' => 'owner@example.test', 'password' => 'correct horse battery']);
    }

    private function notice(string $title): ?PlatformNotice
    {
        return PlatformNotice::where('title', $title)->latest('id')->first();
    }

    public function test_admins_get_high_and_medium_alerts_by_default_but_not_low(): void
    {
        Mail::fake();
        $notices = app(Notices::class);
        $notices->put('a', 'updates', 'medium', 'Medium thing', 'm', 'admin.platform.updates');
        $notices->put('b', 'messages', 'low', 'Low thing', 'l', 'admin.inbox.index');

        $this->artisan('platform:alerts')->assertSuccessful();

        Mail::assertSent(PlatformAlert::class, fn (PlatformAlert $mail) => $mail->hasTo('owner@example.test')
            && count($mail->items) === 1 && $mail->items[0]['title'] === 'Medium thing');
        $this->assertNull($this->notice('Low thing')->alerted_at);
    }

    public function test_turning_immediate_alerts_off_stops_them(): void
    {
        Mail::fake();
        NotificationPreference::create(['user_id' => $this->admin->id, 'instant_alerts' => false]);
        app(Notices::class)->put('a', 'security', 'high', 'High thing', 'h', 'admin.security');

        $this->artisan('platform:alerts')->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_a_crash_and_a_failed_scheduled_task_raise_grouped_website_error_alerts(): void
    {
        $alerts = app(Alerts::class);
        $crash = new RuntimeException('secret detail');
        $alerts->siteError($crash);
        $alerts->siteError($crash);

        $notice = $this->notice('Website error');
        $this->assertSame('health', $notice->category);
        $this->assertSame('high', $notice->priority);
        $this->assertStringContainsString('RuntimeException at AlertEmailsTest.php', $notice->message);
        $this->assertStringNotContainsString('secret detail', $notice->message);
        $this->assertSame(1, PlatformNotice::where('title', 'Website error')->count());

        $alerts->siteError(new RuntimeException("Scheduled command ['/usr/bin/php' 'artisan' portfolio:daily-report > '/dev/null' 2>&1] failed with exit code [1]."));
        $this->assertStringContainsString('“portfolio:daily-report” stopped with exit code 1', $this->notice('Scheduled task failed')->message);
    }

    public function test_an_error_written_to_the_log_raises_an_alert(): void
    {
        Log::error('Payment provider said no');

        $this->assertStringContainsString('Payment provider said no', $this->notice('Server error logged')->message);
    }

    public function test_a_sign_in_from_a_new_place_is_alerted_but_known_places_are_not(): void
    {
        $signIn = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/admin/login', ['email' => 'owner@example.test', 'password' => 'correct horse battery']);

        $signIn('203.0.113.5')->assertRedirect('/admin');
        $this->assertNull($this->notice('Sign-in from a new place'), 'The first sign-in on record has nothing to compare with.');

        $this->post('/admin/logout');
        $signIn('2001:db8:1:2::10');
        $this->assertStringContainsString('2001:db8:1:2::10', $this->notice('Sign-in from a new place')->message);

        $this->post('/admin/logout');
        PlatformNotice::query()->delete();
        $signIn('2001:db8:1:2::99'); // Same /64 network.
        $signIn('203.0.113.5');
        $this->assertNull($this->notice('Sign-in from a new place'));
    }

    public function test_sensitive_actions_in_the_activity_log_raise_security_alerts(): void
    {
        AuditLog::create(['user_id' => $this->admin->id, 'action' => 'backup.downloaded', 'ip_address' => '203.0.113.9']);
        AuditLog::create(['user_id' => $this->admin->id, 'action' => 'page.updated', 'ip_address' => '203.0.113.9']);

        $notice = $this->notice('A backup was downloaded');
        $this->assertSame('security', $notice->category);
        $this->assertStringContainsString($this->admin->name.' downloaded a backup', $notice->message);
        $this->assertStringContainsString('203.0.113.9', $notice->message);
        $this->assertSame(1, PlatformNotice::count());
    }

    public function test_ten_failed_sign_ins_within_fifteen_minutes_alert_once(): void
    {
        $this->travelTo(now()->setTime(10, 10));
        for ($i = 0; $i < 9; $i++) {
            AuditLog::create(['action' => 'authentication.failed', 'ip_address' => '198.51.100.'.$i]);
        }
        $this->travelTo(now()->setTime(10, 20)); // Crosses a quarter hour: still inside the rolling window.
        AuditLog::create(['action' => 'authentication.failed']);
        app(Alerts::class)->failedSignIn();
        app(Alerts::class)->failedSignIn();

        $this->assertSame(1, PlatformNotice::where('title', 'Many failed sign-in attempts')->count());

        $this->travelTo(now()->setTime(11, 0));
        PlatformNotice::query()->delete();
        AuditLog::create(['action' => 'authentication.failed']);
        app(Alerts::class)->failedSignIn();
        $this->assertNull($this->notice('Many failed sign-in attempts'), 'Failures spread over more than fifteen minutes do not count.');
    }

    public function test_a_new_version_going_live_is_announced_once_with_its_changelog(): void
    {
        $dir = sys_get_temp_dir().'/announce-'.uniqid();
        mkdir($dir);
        file_put_contents("$dir/VERSION", "1.0.0\n");
        file_put_contents("$dir/CHANGELOG.md", "# Changelog\n\n## 1.1.0 - 2026-12-19 - Alerts\n\n- **Daily report** email.\n\n## 1.0.0 - old\n\n- Old.\n");
        $run = fn () => $this->artisan('portfolio:announce-version', ['--version-file' => "$dir/VERSION", '--changelog' => "$dir/CHANGELOG.md"])->assertSuccessful();

        $run();
        $this->assertSame('1.0.0', AdminSetting::value('deployed_version'));
        $this->assertSame(0, PlatformNotice::count());

        file_put_contents("$dir/VERSION", "1.1.0\n");
        $run();
        $run();
        $notice = $this->notice('Website updated to version 1.1.0');
        $this->assertSame('updates', $notice->category);
        $this->assertStringContainsString('Previously 1.0.0. What changed: - Daily report email.', $notice->message);
        $this->assertSame(1, PlatformNotice::count());
    }

    public function test_the_daily_report_is_emailed_to_admins_who_want_it(): void
    {
        Mail::fake();
        $other = User::factory()->create(['is_admin' => true, 'email' => 'second@example.test']);
        NotificationPreference::create(['user_id' => $other->id, 'daily_report' => false]);
        AuditLog::create(['user_id' => $this->admin->id, 'action' => 'page.updated', 'ip_address' => '203.0.113.7']);

        $this->artisan('portfolio:daily-report')->assertSuccessful();

        Mail::assertSent(DailyReportMail::class, 1);
        Mail::assertSent(DailyReportMail::class, function (DailyReportMail $mail) {
            $titles = array_column($mail->report['sections'], 'title');
            $html = $mail->build()->render();
            $text = view($mail->textView, $mail->buildViewData())->render();

            return $mail->hasTo('owner@example.test') && in_array('Activity log', $titles, true)
                && str_contains($text, 'page.updated [203.0.113.7]') && str_contains($text, 'HEALTH CHECKS')
                && str_contains($html, 'page.updated [203.0.113.7]') && str_contains($html, 'Your daily report');
        });
    }

    public function test_the_server_log_summary_reads_daily_log_files(): void
    {
        $storage = sys_get_temp_dir().'/logs-'.uniqid();
        mkdir("$storage/logs", 0777, true);
        $this->app->useStoragePath($storage);
        $now = now();
        file_put_contents("$storage/logs/laravel-".$now->copy()->subDay()->format('Y-m-d').'.log',
            '['.$now->copy()->subHours(30)->format('Y-m-d H:i:s')."] production.ERROR: Too old\n"
            .'['.$now->copy()->subHours(20)->format('Y-m-d H:i:s')."] production.ERROR: Yesterday evening\n");
        file_put_contents("$storage/logs/laravel-".$now->format('Y-m-d').'.log',
            '['.$now->copy()->subHour()->format('Y-m-d H:i:s')."] production.WARNING: This morning\n"
            .'['.$now->copy()->subMinutes(5)->format('Y-m-d H:i:s')."] production.ERROR: Yesterday evening\n");

        $summary = app(LogSummary::class)->since($now->copy()->subDay());

        $this->assertFalse($summary['missing']);
        $this->assertSame(3, $summary['total']);
        $this->assertSame(['Yesterday evening', 'This morning'], array_column($summary['entries'], 'message'));
        $this->assertSame(2, $summary['entries'][0]['count']);
    }

    public function test_repeats_of_one_error_with_different_ids_are_grouped(): void
    {
        $storage = sys_get_temp_dir().'/logs-'.uniqid();
        mkdir("$storage/logs", 0777, true);
        $this->app->useStoragePath($storage);
        $time = now()->subHour()->format('Y-m-d H:i:s');
        $lines = '';
        foreach (['mvXagubqbQmITw2L43Nq3KY5ON5qAb1', 'd6LSW75HllJ6JmqutQn9SzIK6WpiCd2'] as $id) {
            $lines .= "[{$time}] production.ERROR: SQLSTATE[HY000] [2002] Operation not permitted (SQL: select * from `sessions` where `id` = {$id} limit 1)\n";
        }
        $lines .= "[{$time}] production.ERROR: No query results for model [App\\Models\\Post] (SQL: where `id` = 41)\n";
        $lines .= "[{$time}] production.ERROR: No query results for model [App\\Models\\Post] (SQL: where `id` = 42)\n";
        file_put_contents("$storage/logs/laravel.log", $lines);

        $entries = app(LogSummary::class)->since(now()->subDay())['entries'];

        $this->assertSame([2, 2], array_column($entries, 'count'));
        $this->assertStringContainsString('`id` = … limit 1', $entries[0]['message'].$entries[1]['message']);
        $this->assertStringContainsString('SQLSTATE[HY000] [2002]', $entries[0]['message'].$entries[1]['message']);
    }

    public function test_the_daily_report_preview_prints_without_sending(): void
    {
        Mail::fake();
        $this->artisan('portfolio:daily-report', ['--preview' => true])->expectsOutputToContain('Portfolio daily report')->assertSuccessful();
        Mail::assertNothingSent();
    }

    public function test_weekly_updates_list_newer_versions_biggest_first(): void
    {
        $dir = sys_get_temp_dir().'/updates-'.uniqid();
        mkdir($dir);
        file_put_contents("$dir/composer.json", json_encode(['require' => ['php' => '^8.3', 'acme/big' => '^1.0', 'acme/fix' => '^2.0']]));
        file_put_contents("$dir/composer.lock", json_encode(['packages' => [['name' => 'acme/big', 'version' => 'v1.4.0'], ['name' => 'acme/fix', 'version' => '2.0.1']]]));
        file_put_contents("$dir/package.json", json_encode(['devDependencies' => ['vite' => '^8.0.0']]));
        file_put_contents("$dir/package-lock.json", json_encode(['packages' => ['node_modules/vite' => ['version' => '8.4.4']]]));
        Http::fake([
            'repo.packagist.org/p2/acme/big.json' => Http::response(['packages' => ['acme/big' => [['version' => 'v2.0.0'], ['version' => '2.1.0-beta1']]]]),
            'repo.packagist.org/p2/acme/fix.json' => Http::response(['packages' => ['acme/fix' => [['version' => '2.0.3']]]]),
            'registry.npmjs.org/*' => Http::response(['version' => '8.4.4']),
        ]);

        $result = app(PackageUpdates::class)->check($dir, $dir);

        $this->assertSame(3, $result['checked']);
        $this->assertSame(['acme/big', 'acme/fix'], array_column($result['updates'], 'name'));
        $this->assertSame(['major', 'patch'], array_column($result['updates'], 'kind'));
        $mail = (new WeeklyUpdatesMail($result))->build();
        $this->assertStringContainsString('acme/big 1.4.0 → 2.0.0 (server)', view($mail->textView, $mail->buildViewData())->render());
        $html = $mail->render();
        $this->assertStringContainsString('acme/big', $html);
        $this->assertStringContainsString('Major', $html);
    }

    public function test_the_software_update_check_runs_every_day_at_two_am_uk_time(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains((string) $event->command, 'portfolio:weekly-updates'));

        $this->assertNotNull($event);
        $this->assertSame('0 2 * * *', $event->expression);
        $this->assertSame('Europe/London', $event->timezone);
        $this->assertStringContainsString('Portfolio daily software updates', (new WeeklyUpdatesMail(['checked' => 1, 'updates' => [], 'failed' => []]))->build()->subject);
    }

    public function test_the_vulnerability_check_alerts_on_new_advisories_and_resolves_fixed_ones(): void
    {
        $dir = sys_get_temp_dir().'/osv-'.uniqid();
        mkdir($dir);
        file_put_contents("$dir/composer.lock", json_encode(['packages' => [['name' => 'acme/lib', 'version' => 'v1.0.0']]]));
        Http::fakeSequence('api.osv.dev/v1/querybatch')
            ->push(['results' => [['vulns' => [['id' => 'GHSA-xxxx']]]]])
            ->push(['results' => [[]]]);
        Http::fake(['api.osv.dev/v1/vulns/*' => Http::response(['summary' => 'Remote code execution', 'database_specific' => ['severity' => 'HIGH']])]);

        $check = app(VulnerabilityCheck::class);
        $check->run($dir);
        $notice = $this->notice('Security advisory: acme/lib');
        $this->assertSame('security', $notice->category);
        $this->assertStringContainsString('GHSA-xxxx (high): Remote code execution', $notice->message);
        $this->assertCount(1, VulnerabilityCheck::last()['advisories']);

        $check->run($dir);
        $this->assertNotNull($notice->fresh()->resolved_at);
    }
}
