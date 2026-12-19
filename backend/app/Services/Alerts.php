<?php

namespace App\Services;

use App\Mail\PlatformAlert;
use App\Models\AuditLog;
use App\Models\ContactMessage;
use App\Models\NotificationPreference;
use App\Models\PlatformNotice;
use App\Models\Testimonial;
use App\Models\User;
use App\Services\Platform\Notices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turns site events into notification-centre notices. Messages hold counts
 * only, never names or message text, because digests and alert emails must
 * not carry private inbox content.
 */
class Alerts
{
    public const FAILED_SIGN_IN_THRESHOLD = 10;

    /** Failed sign-ins are counted over this rolling window. */
    public const FAILED_SIGN_IN_MINUTES = 15;

    /** How far back a sign-in address counts as already known. */
    public const KNOWN_PLACE_DAYS = 90;

    /**
     * Activity-log actions that also email administrators, because they are rare and someone
     * else doing them would matter: action => [title, what it means].
     */
    public const SENSITIVE_ACTIONS = [
        'users.password_set' => ['A dashboard password was set', 'set the password for their dashboard account'],
        'security.sessions_revoked' => ['Other dashboard sessions were signed out', 'signed out every other dashboard session'],
        'security.two_factor_enabled' => ['Two-factor sign-in was turned on', 'turned on two-factor sign-in'],
        'security.recovery_codes_regenerated' => ['New two-factor recovery codes were made', 'made new two-factor recovery codes'],
        'security.two_factor_reset_cli' => ['Two-factor sign-in was reset from the server', 'had two-factor sign-in reset from the server command line'],
        'users.invited' => ['Someone was invited to the dashboard', 'invited a new dashboard user'],
        'users.role_changed' => ['A dashboard role was changed', 'changed a dashboard user\'s role'],
        'users.link_issued' => ['A new sign-up link was made', 'made a new sign-up link for a dashboard user'],
        'users.access_removed' => ['Dashboard access was removed', 'removed a user\'s dashboard access'],
        'backup.downloaded' => ['A backup was downloaded', 'downloaded a backup of the whole site'],
        'backup.deleted' => ['A backup was deleted', 'deleted a backup'],
        'backup.restored' => ['A backup was restored', 'restored the site from a backup'],
        'privacy.exported' => ['Personal data was exported', 'exported someone\'s personal data'],
        'privacy.erased' => ['Personal data was erased', 'erased someone\'s personal data'],
    ];

    public function __construct(private Notices $notices) {}

    public function inboxChanged(): void
    {
        $unread = ContactMessage::where('status', 'unread')->count();
        $unread
            ? $this->notices->put('messages:inbox', 'messages', 'low', 'New contact messages',
                "{$unread} unread message(s) in the contact inbox.", 'admin.inbox.index')
            : $this->notices->resolve('messages:inbox');
    }

    public function testimonialsChanged(): void
    {
        $pending = Testimonial::where('status', 'pending')->count();
        $pending
            ? $this->notices->put('messages:testimonials', 'messages', 'medium', 'Testimonials waiting for review',
                "{$pending} testimonial(s) are waiting for your review. Nothing is published until you approve it.", 'admin.testimonials.index')
            : $this->notices->resolve('messages:testimonials');
    }

    public function failedSignIn(): void
    {
        // A rolling window, so a burst that crosses :00, :15, :30 or :45 still counts in full.
        $recent = AuditLog::whereIn('action', ['authentication.failed', 'authentication.two_factor_failed'])
            ->where('created_at', '>=', now()->subMinutes(self::FAILED_SIGN_IN_MINUTES))->count();
        if ($recent >= self::FAILED_SIGN_IN_THRESHOLD) {
            // At most one alert per window.
            $this->notices->event('security:failed-sign-ins', 'security', 'high', 'Many failed sign-in attempts',
                'At least '.self::FAILED_SIGN_IN_THRESHOLD.' failed sign-in attempts in the last '.self::FAILED_SIGN_IN_MINUTES.' minutes. They are throttled, but check the sources on the Security page and make sure two-factor sign-in is on.',
                'admin.security', self::FAILED_SIGN_IN_MINUTES);
        }
    }

    public function twoFactorDisabled(string $how): void
    {
        $this->notices->put('security:two-factor-off', 'security', 'high', 'Two-factor sign-in was turned off',
            "Two-factor sign-in was turned off {$how}. Only a password protects the dashboard now. If you didn't do this, change your password and sign out other sessions.",
            'admin.security');
    }

    public function twoFactorEnabled(): void
    {
        $this->notices->resolve('security:two-factor-off');
    }

    public function recoveryCodeUsed(int $remaining): void
    {
        $this->notices->put('security:recovery-code', 'security', 'high', 'A recovery code was used to sign in',
            "Someone signed in with a two-factor recovery code. {$remaining} code(s) remain. If this wasn't you, change your password and sign out other sessions. Otherwise, generate new codes when you're running low.",
            'admin.security');
    }

    /**
     * Emails administrators when an account signs in from an address it has not used in the last
     * 90 days. IPv6 addresses count as the same place when they share a /64 network, because home
     * connections rotate the rest. The account's first sign-in on record is skipped.
     */
    public function signedIn(User $user, Request $request): void
    {
        $ip = (string) $request->ip();
        $signIns = AuditLog::where('action', 'authentication.login')->where('user_id', $user->id);
        if ($ip === '' || ! (clone $signIns)->exists()) {
            return;
        }
        $known = $signIns->where('created_at', '>=', now()->subDays(self::KNOWN_PLACE_DAYS))
            ->distinct()->pluck('ip_address')->filter();
        if ($known->contains(fn (string $seen): bool => self::samePlace($seen, $ip))) {
            return;
        }
        $browser = Str::limit((string) $request->userAgent(), 90);
        $this->notices->event('security:new-sign-in:'.$user->id.':'.$ip, 'security', 'high', 'Sign-in from a new place',
            "{$user->name} signed in to the dashboard from internet address {$ip}, which has not been used for this account in the last ".self::KNOWN_PLACE_DAYS." days. Browser: {$browser}. If this was not you, change your password, sign out other sessions and turn on two-factor sign-in.",
            'admin.security', 1440);
    }

    /** Called for every new activity-log entry; alerts on the rare, sensitive ones. */
    public function activityRecorded(AuditLog $entry): void
    {
        if (! isset(self::SENSITIVE_ACTIONS[$entry->action])) {
            return;
        }
        [$title, $what] = self::SENSITIVE_ACTIONS[$entry->action];
        $who = $entry->user_id ? (User::find($entry->user_id)?->name ?? 'A dashboard user') : 'Someone';
        $when = now()->timezone('Europe/London')->format('j M Y, H:i');
        $from = $entry->ip_address ? " from internet address {$entry->ip_address}" : '';
        $this->notices->event('security:action:'.$entry->action.':'.$entry->user_id, 'security', 'high', $title,
            "{$who} {$what}{$from} on {$when} UK time. If this was not you, change your password now, sign out other sessions and check the Security page.",
            'admin.security', 10);
    }

    /** An unexpected server error. Only the error type and place are shown; details stay in the server log. */
    public function siteError(Throwable $exception): void
    {
        if (preg_match('/^Scheduled command \[(.*)\] failed with exit code \[(-?\d+)\]/s', $exception->getMessage(), $match) === 1) {
            $task = preg_replace(["/^.*?'?artisan'?\\s+/", '/\\s*(\\d?>>?|2>&1).*$/', "/'/"], '', $match[1]) ?: 'a scheduled task';
            $this->notices->event('health:scheduled-task:'.sha1($task), 'health', 'high', 'Scheduled task failed',
                "The scheduled task \u{201C}{$task}\u{201D} stopped with exit code {$match[2]}. Full details are in the server log (storage/logs).",
                'admin.health', 60);

            return;
        }
        $type = class_basename($exception);
        $where = basename($exception->getFile()).':'.$exception->getLine();
        $this->notices->event('health:site-error:'.sha1($exception::class.'|'.$exception->getFile().'|'.$exception->getLine()), 'health', 'high', 'Website error',
            "The server hit an unexpected {$type} at {$where}. Full details are in the server log (storage/logs).",
            'admin.health', 60);
    }

    /** An error the code wrote to the log without crashing. Repeats of one message are grouped for an hour. */
    public function errorLogged(string $message): void
    {
        $short = Str::limit(preg_replace('/\s+/', ' ', $message) ?? '', 200);
        $this->notices->event('health:log-error:'.sha1($message), 'health', 'high', 'Server error logged',
            "The server logged an error: \u{201C}{$short}\u{201D}. Full details are in the server log (storage/logs).",
            'admin.health', 60);
    }

    public function siteUpdated(string $version, string $previous, string $changes): void
    {
        $this->notices->event('updates:site-updated:'.$version, 'updates', 'medium', "Website updated to version {$version}",
            "Previously {$previous}.".($changes === '' ? '' : " What changed: {$changes}"),
            'admin.platform.updates', 1440);
    }

    /**
     * The site's email account was changed. The alert is sent straight away, through the account
     * that is known to work, so a wrong or hostile new server cannot swallow the alert about itself.
     */
    public function mailSettingsChanged(User $by, string $summary): void
    {
        $title = 'Email settings were changed';
        $message = Str::limit("{$by->name} changed the site's email account: {$summary}. If this was not you, change your dashboard password and check Email settings.", 990);
        $key = 'security:mail-settings:'.Str::random(12);
        $this->notices->event($key, 'security', 'high', $title, $message, 'admin.mail-settings.show', 1);
        $sent = false;
        foreach (NotificationPreference::administrators() as ['user' => $admin, 'preference' => $preference]) {
            if (! $preference->instant_alerts || ! in_array('security', $preference->categories ?? [], true)) {
                continue;
            }
            try {
                Mail::to($admin->email)->send(new PlatformAlert([['title' => $title, 'message' => $message, 'category' => 'security']]));
                $sent = true;
            } catch (Throwable $exception) {
                Log::warning('Email settings alert could not be sent.', ['user_id' => $admin->id, 'exception' => $exception::class]);
            }
        }
        if ($sent) {
            PlatformNotice::where('fingerprint', hash('sha256', $key))->update(['alerted_at' => now()]);
        }
    }

    private static function samePlace(string $a, string $b): bool
    {
        $first = @inet_pton($a);
        $second = @inet_pton($b);
        if ($first === false || $second === false) {
            return $a === $b;
        }
        if (strlen($first) === 16 && strlen($second) === 16) {
            return substr($first, 0, 8) === substr($second, 0, 8);
        }

        return $first === $second;
    }
}
