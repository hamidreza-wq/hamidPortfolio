<?php

namespace App\Services\Platform;

use App\Database\RetryingMySqlConnector;
use App\Models\PlatformNotice;
use Carbon\CarbonImmutable;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class Notices
{
    /** Guards against an error inside the notice pipeline raising another notice about itself. */
    private static bool $raising = false;

    /** File-cache key counting failed notices while the database was unreachable. */
    public const OUTAGE_KEY = 'platform:database-outage';

    public function put(string $key, string $category, string $priority, string $title, string $message, string $route): void
    {
        $notice = PlatformNotice::firstOrNew(['fingerprint' => hash('sha256', $key)]);
        $reopened = $notice->exists && $notice->resolved_at !== null;
        $changed = $notice->exists && ($notice->message !== $message || $reopened);
        $notice->fill([
            'category' => $category, 'priority' => $priority, 'title' => $title,
            'message' => $message, 'route_name' => $route,
            'last_seen_at' => now(), 'resolved_at' => null,
        ]);
        if ($changed) {
            $notice->fill(['read_at' => null, 'dismissed_at' => null, 'snoozed_until' => null]);
        }
        // New problems, and problems that come back after being resolved, are queued for an
        // immediate email (high and medium priority). A changed wording alone doesn't email again.
        if (! $notice->exists || $reopened) {
            $notice->alerted_at = null;
        }
        $notice->save();
    }

    /**
     * Records something that happened (a sign-in, a crash, a deploy) rather than an ongoing
     * problem. Each occurrence becomes a fresh unread notice and is emailed, except that repeats
     * of the same key within $windowMinutes only refresh the existing notice. Never throws: a
     * broken notice pipeline must not break the action that triggered it.
     */
    public function event(string $key, string $category, string $priority, string $title, string $message, string $route, int $windowMinutes = 60): void
    {
        if (self::$raising) {
            return;
        }
        self::$raising = true;
        try {
            $fingerprint = hash('sha256', $key);
            if (! Cache::add('notice-event:'.$fingerprint, true, now()->addMinutes(max(1, $windowMinutes)))) {
                PlatformNotice::where('fingerprint', $fingerprint)->update(['last_seen_at' => now()]);

                return;
            }
            $notice = PlatformNotice::firstOrNew(['fingerprint' => $fingerprint]);
            $notice->fill([
                'category' => $category, 'priority' => $priority, 'title' => mb_substr($title, 0, 190),
                'message' => mb_substr($message, 0, 1000), 'route_name' => $route,
                'last_seen_at' => now(), 'resolved_at' => null,
                'read_at' => null, 'dismissed_at' => null, 'snoozed_until' => null,
            ]);
            $notice->alerted_at = null;
            $notice->save();
        } catch (Throwable $exception) {
            // While the database refuses connections every notice fails the same way. The error
            // itself is already in the log, so keep a tally on disk instead and report it once
            // the database answers again (see reportDatabaseOutage).
            if (self::databaseUnavailable($exception)) {
                self::noteOutage();
            } else {
                Log::warning('Dashboard notification could not be recorded.', ['key' => $key, 'exception' => $exception::class]);
            }
        } finally {
            self::$raising = false;
        }
    }

    /**
     * Turns the tally kept during a database outage into one dashboard alert (emailed like any
     * other high-priority notice). Called every minute by platform:alerts, which only gets this
     * far when the database works again.
     */
    public function reportDatabaseOutage(): void
    {
        $store = Cache::store('file');
        $outage = $store->get(self::OUTAGE_KEY);
        if (! is_array($outage)) {
            return;
        }
        $store->forget(self::OUTAGE_KEY);
        $time = fn (string $at): string => CarbonImmutable::parse($at)->setTimezone('Europe/London')->format('j M H:i:s');
        $span = $outage['first'] === $outage['last'] ? 'At '.$time($outage['first']) : 'Between '.$time($outage['first']).' and '.$time($outage['last']);
        $this->event('health:database-unreachable:'.$outage['first'], 'health', 'high', 'Database was briefly unreachable',
            "{$span} (UK time) the database refused new connections, even after the site retried for about a second. "
            ."{$outage['count']} request(s) failed and those visitors saw an error page. It works again now. "
            .'Short blips like this come from the hosting server; if they keep happening, contact Hostinger support.',
            'admin.health', 1);
    }

    private static function databaseUnavailable(Throwable $exception): bool
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof Exception && RetryingMySqlConnector::isTransient($current)) {
                return true;
            }
        }

        return false;
    }

    private static function noteOutage(): void
    {
        try {
            $store = Cache::store('file');
            $outage = $store->get(self::OUTAGE_KEY);
            $now = now()->toIso8601String();
            $outage = is_array($outage) ? $outage : ['first' => $now, 'count' => 0];
            $outage['count']++;
            $outage['last'] = $now;
            $store->put(self::OUTAGE_KEY, $outage, now()->addDays(2));
        } catch (Throwable) {
            // Nothing else can be done: the original error is in the log.
        }
    }

    public function resolve(string $key): void
    {
        PlatformNotice::where('fingerprint', hash('sha256', $key))
            ->whereNull('resolved_at')->update(['resolved_at' => now()]);
    }
}
