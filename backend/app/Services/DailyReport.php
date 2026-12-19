<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ContactMessage;
use App\Models\PlatformNotice;
use App\Models\Testimonial;
use App\Services\Backups\BackupManager;
use App\Services\Health\HealthMonitor;
use App\Services\Health\LogSummary;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Builds the administrators' daily summary: everything from the last 24 hours that may need a look
 * later (health problems, vulnerabilities, server errors, failed tasks, backups, alerts, activity,
 * waiting work). Each part is collected separately, so one failing part is reported in the email
 * instead of stopping it.
 */
class DailyReport
{
    /** Times in the email are shown in UK time, where the site's owner works. */
    public const TIMEZONE = 'Europe/London';

    /** Most activity-log entries listed one by one; the rest are counted. */
    public const ACTIVITY_LIMIT = 25;

    /** Most distinct log messages listed; the rest are counted. */
    public const LOG_LIMIT = 15;

    public function __construct(
        private readonly HealthMonitor $health,
        private readonly BackupManager $backups,
        private readonly LogSummary $logs,
    ) {}

    /**
     * @return array{since: CarbonImmutable, until: CarbonImmutable, attention: int, sections: list<array{title: string, attention: int, lines: list<string>, link: ?string}>}
     */
    public function build(?CarbonImmutable $until = null): array
    {
        $until ??= CarbonImmutable::now();
        $since = $until->subDay();
        $sections = [];
        foreach ([
            'Health checks' => fn () => $this->healthChecks(),
            'Security advisories (vulnerabilities)' => fn () => $this->advisories(),
            'Server errors and warnings' => fn () => $this->serverLog($since),
            'Failed background tasks' => fn () => $this->failedJobs($since),
            'Backups' => fn () => $this->backupRuns($since),
            'Dashboard alerts' => fn () => $this->alerts($since),
            'Activity log' => fn () => $this->activity($since),
            'Waiting for you' => fn () => $this->waiting(),
        ] as $title => $collect) {
            try {
                $sections[] = ['title' => $title] + $collect();
            } catch (Throwable $exception) {
                report($exception);
                $sections[] = ['title' => $title, 'attention' => 1, 'lines' => ['This part could not be collected ('.class_basename($exception).'). See the server log.'], 'link' => null];
            }
        }

        return [
            'since' => $since,
            'until' => $until,
            'attention' => array_sum(array_column($sections, 'attention')),
            'sections' => $sections,
        ];
    }

    public static function time(mixed $value): string
    {
        return CarbonImmutable::parse($value)->setTimezone(self::TIMEZONE)->format('j M H:i');
    }

    /** @return array{attention: int, lines: list<string>, link: ?string} */
    private function healthChecks(): array
    {
        $groups = $this->health->local() + ($this->health->cachedSite()['groups'] ?? []);
        $problems = [];
        foreach ($groups as $group => $checks) {
            foreach ($checks as $check) {
                if (($check['state'] ?? 'ok') !== 'ok') {
                    $problems[] = strtoupper($check['state']).' · '.$group.' · '.$check['label'].': '.LogSummary::clean((string) $check['detail']);
                }
            }
        }

        return ['attention' => count($problems), 'lines' => $problems ?: ['All health checks passed.'], 'link' => route('admin.health')];
    }

    /** @return array{attention: int, lines: list<string>, link: ?string} */
    private function advisories(): array
    {
        $last = VulnerabilityCheck::last();
        if ($last === null) {
            return ['attention' => 0, 'lines' => ['The nightly vulnerability check has not run yet.'], 'link' => null];
        }
        $lines = array_map(fn (array $advisory): string => strtoupper($advisory['severity']).' · '.$advisory['package'].' '.$advisory['version']
            .': '.($advisory['summary'] ?: $advisory['id']), $last['advisories']);
        $lines[] = 'Last checked '.self::time($last['checked_at']).' ('.$last['packages'].' packages).';

        return ['attention' => count($last['advisories']), 'lines' => $lines, 'link' => route('admin.platform.updates')];
    }

    /** @return array{attention: int, lines: list<string>, link: ?string} */
    private function serverLog(CarbonImmutable $since): array
    {
        $summary = $this->logs->since($since);
        if ($summary['missing']) {
            return ['attention' => 0, 'lines' => ['No server log file yet.'], 'link' => null];
        }
        $entries = $summary['entries'];
        $lines = array_map(
            fn (array $entry): string => $entry['level'].' ×'.$entry['count'].' (last '.self::time($entry['last']).'): '.$entry['message'],
            array_slice($entries, 0, self::LOG_LIMIT),
        );
        if (count($entries) > self::LOG_LIMIT) {
            $lines[] = '…and '.(count($entries) - self::LOG_LIMIT).' other kind(s) of message.';
        }
        if ($summary['truncated']) {
            $lines[] = 'The log grew so much today that only its most recent part was read.';
        }
        $errors = count(array_filter($entries, fn (array $entry): bool => $entry['level'] !== 'WARNING'));

        return ['attention' => $errors, 'lines' => $lines ?: ['No errors or warnings were logged.'], 'link' => null];
    }

    /** @return array{attention: int, lines: list<string>, link: ?string} */
    private function failedJobs(CarbonImmutable $since): array
    {
        if (! Schema::hasTable('failed_jobs')) {
            return ['attention' => 0, 'lines' => ['No failed tasks.'], 'link' => null];
        }
        $failed = DB::table('failed_jobs')->where('failed_at', '>=', $since)->orderByDesc('failed_at')->limit(10)->get(['payload', 'exception', 'failed_at']);
        $lines = $failed->map(function (object $job): string {
            $name = (string) (json_decode((string) $job->payload, true)['displayName'] ?? 'Task');

            return self::time($job->failed_at).' · '.class_basename($name).': '.LogSummary::clean(strtok((string) $job->exception, "\n") ?: '');
        })->all();

        return ['attention' => $failed->count(), 'lines' => $lines ?: ['No background task failed.'], 'link' => null];
    }

    /** @return array{attention: int, lines: list<string>, link: ?string} */
    private function backupRuns(CarbonImmutable $since): array
    {
        $lines = [];
        $made = 0;
        foreach ($this->backups->list() as $backup) {
            if (! isset($backup['created_at']) || CarbonImmutable::parse($backup['created_at'])->lt($since)) {
                continue;
            }
            $made += ($backup['verified'] ?? false) ? 1 : 0;
            $lines[] = self::time($backup['created_at']).' · '.ucfirst((string) ($backup['trigger'] ?? 'manual')).' backup: '
                .(($backup['verified'] ?? false) ? 'created and verified' : 'not verified'.(! empty($backup['error']) ? ' – '.LogSummary::clean((string) $backup['error']) : ''));
        }
        $failed = AuditLog::where('action', 'backup.failed')->where('created_at', '>=', $since)->get();
        foreach ($failed as $entry) {
            $lines[] = self::time($entry->created_at).' · Backup failed: '.LogSummary::clean((string) ($entry->details['error'] ?? ''));
        }
        $attention = $failed->count();
        if ($made === 0) {
            $last = $this->backups->latestVerified();
            $lines[] = 'No verified backup in the last 24 hours. Last one: '.($last ? self::time($last['created_at']) : 'never').'.';
            $attention++;
        }

        return ['attention' => $attention, 'lines' => $lines, 'link' => route('admin.backups.index')];
    }

    /** @return array{attention: int, lines: list<string>, link: ?string} */
    private function alerts(CarbonImmutable $since): array
    {
        $alerts = PlatformNotice::where('last_seen_at', '>=', $since)->orderByDesc('last_seen_at')->limit(40)->get();
        $lines = $alerts->map(fn (PlatformNotice $notice): string => self::time($notice->last_seen_at).' · '.($notice->priority === 'high' ? 'HIGH · ' : '')
            .$notice->title.($notice->resolved_at ? ' (resolved)' : ($notice->read_at ? ' (read)' : '')).': '.LogSummary::clean((string) $notice->message))->all();
        $unread = PlatformNotice::visible()->whereNull('read_at')->count();
        if ($unread > 0) {
            $lines[] = "{$unread} notification(s) in total are still unread.";
        }

        return ['attention' => 0, 'lines' => $lines ?: ['No new alerts.'], 'link' => route('admin.platform.notifications')];
    }

    /** @return array{attention: int, lines: list<string>, link: ?string} */
    private function activity(CarbonImmutable $since): array
    {
        $query = AuditLog::with('user:id,name')->where('created_at', '>=', $since);
        $total = (clone $query)->count();
        $lines = $query->orderByDesc('created_at')->orderByDesc('id')->limit(self::ACTIVITY_LIMIT)->get()
            ->map(fn (AuditLog $entry): string => self::time($entry->created_at).' · '.($entry->user?->name ?: 'System').' · '.$entry->action
                .($entry->ip_address ? ' ['.$entry->ip_address.']' : ''))
            ->all();
        if ($total > self::ACTIVITY_LIMIT) {
            $lines[] = '…and '.($total - self::ACTIVITY_LIMIT).' earlier entr(ies).';
        }

        return ['attention' => 0, 'lines' => $lines ?: ['No dashboard activity.'], 'link' => route('admin.security')];
    }

    /** @return array{attention: int, lines: list<string>, link: ?string} */
    private function waiting(): array
    {
        $unread = ContactMessage::where('status', 'unread')->count();
        $testimonials = Testimonial::where('status', 'pending')->count();
        $lines = [];
        if ($unread > 0) {
            $lines[] = "{$unread} unread contact message(s).";
        }
        if ($testimonials > 0) {
            $lines[] = "{$testimonials} testimonial(s) waiting for review.";
        }

        return ['attention' => 0, 'lines' => $lines ?: ['Nothing waiting.'], 'link' => route('admin.inbox.index')];
    }
}
