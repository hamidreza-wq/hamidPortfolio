<?php

namespace App\Services\Platform;

use App\Models\PlatformNotice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class Notices
{
    /** Guards against an error inside the notice pipeline raising another notice about itself. */
    private static bool $raising = false;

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
            Log::warning('Dashboard notification could not be recorded.', ['key' => $key, 'exception' => $exception::class]);
        } finally {
            self::$raising = false;
        }
    }

    public function resolve(string $key): void
    {
        PlatformNotice::where('fingerprint', hash('sha256', $key))
            ->whereNull('resolved_at')->update(['resolved_at' => now()]);
    }
}
