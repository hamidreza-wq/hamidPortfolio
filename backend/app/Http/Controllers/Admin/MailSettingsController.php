<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\MailSettingsTest;
use App\Models\AuditLog;
use App\Services\Alerts;
use App\Services\Mailbox\Mailbox;
use App\Services\Mailbox\MailboxClient;
use App\Support\MailSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Email settings: the email account the site sends mail through (SMTP) and the Mailbox reads
 * (IMAP). Owner-only (the route is not in Roles::ROUTES), because whoever controls this account
 * can read every email the site sends.
 */
class MailSettingsController extends Controller
{
    /** Labels used on the page, in the activity log and in the change alert. */
    public const LABELS = [
        'mail_host' => 'Outgoing server', 'mail_port' => 'Outgoing port', 'mail_encryption' => 'Outgoing encryption',
        'mail_username' => 'Username', 'mail_password' => 'Password', 'mail_from_address' => 'Sender address', 'mail_from_name' => 'Sender name',
        'imap_host' => 'Mailbox server', 'imap_port' => 'Mailbox port', 'imap_encryption' => 'Mailbox encryption',
        'imap_username' => 'Mailbox username', 'imap_password' => 'Mailbox password',
    ];

    public function show()
    {
        $stored = MailSettings::stored();
        $server = MailSettings::serverDefaults();
        $values = $stored;
        foreach (MailSettings::PASSWORDS as $key) {
            $values[$key] = '';
        }

        return view('admin.mail-settings', [
            'values' => $values,
            'savedPasswords' => ['mail_password' => $stored['mail_password'] !== '', 'imap_password' => $stored['imap_password'] !== ''],
            'labels' => self::LABELS,
            'encryptions' => MailSettings::ENCRYPTIONS,
            'server' => [
                'mail_host' => (string) ($server['smtp']['host'] ?? ''),
                'mail_port' => (string) ($server['smtp']['port'] ?? ''),
                'mail_encryption' => self::encryptionOf($server['smtp']['scheme'] ?? null, $server['smtp']['port'] ?? null),
                'mail_username' => (string) ($server['smtp']['username'] ?? ''),
                'mail_from_address' => (string) ($server['from_address'] ?? ''),
                'mail_from_name' => (string) ($server['from_name'] ?? ''),
                'imap_host' => (string) ($server['imap']['host'] ?? ''),
                'imap_port' => (string) ($server['imap']['port'] ?? ''),
                'imap_encryption' => ($server['imap']['encryption'] ?? 'ssl') ?: 'none',
                'imap_username' => (string) ($server['imap']['username'] ?? ''),
                'has_mail_password' => filled($server['smtp']['password'] ?? null),
                'has_imap_password' => filled($server['imap']['password'] ?? null),
            ],
            'effective' => [
                'delivers' => self::mailerDelivers(),
                'mailer' => config('mail.default'),
                'host' => config('mail.mailers.smtp.host'),
                'port' => config('mail.mailers.smtp.port'),
                'username' => config('mail.mailers.smtp.username'),
                'from' => config('mail.from.address'),
                'from_name' => config('mail.from.name'),
                'imap_host' => config('mailbox.imap.host'),
                'imap_port' => config('mailbox.imap.port'),
                'imap_username' => config('mailbox.imap.username'),
            ],
        ]);
    }

    /** Checks and saves the settings after the owner confirms their password. Empty fields go back to the server's values. */
    public function update(Request $request, Alerts $alerts)
    {
        $host = ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$/'];
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:1024', 'current_password'],
            'mail_host' => $host,
            'mail_port' => ['nullable', 'integer', 'between:1,65535'],
            'mail_encryption' => ['nullable', Rule::in(array_keys(MailSettings::ENCRYPTIONS))],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_from_address' => ['nullable', 'string', 'email:rfc', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:100', 'regex:/^[^\r\n<>"]*$/'],
            'imap_host' => $host,
            'imap_port' => ['nullable', 'integer', 'between:1,65535'],
            'imap_encryption' => ['nullable', Rule::in(array_keys(MailSettings::ENCRYPTIONS))],
            'imap_username' => ['nullable', 'string', 'max:255'],
            'imap_password' => ['nullable', 'string', 'max:255'],
            'clear_passwords' => ['array'],
            'clear_passwords.*' => ['string', Rule::in(MailSettings::PASSWORDS)],
        ], [
            'current_password.current_password' => 'Your dashboard password was not correct.',
            'mail_host.regex' => 'Enter just the server name, such as smtp.hostinger.com, without https:// or a port.',
            'imap_host.regex' => 'Enter just the server name, such as imap.hostinger.com, without https:// or a port.',
            'mail_from_name.regex' => 'The sender name cannot contain line breaks, < > or quotes.',
        ], array_map('strtolower', self::LABELS));

        $before = MailSettings::stored();
        $after = [];
        foreach (MailSettings::KEYS as $key) {
            $after[$key] = trim((string) ($data[$key] ?? ''));
        }
        // An empty password box keeps the saved password; only "remove" clears it.
        $clear = $data['clear_passwords'] ?? [];
        foreach (MailSettings::PASSWORDS as $key) {
            if ($after[$key] === '' && ! in_array($key, $clear, true)) {
                $after[$key] = $before[$key];
            }
        }

        // Describe what changed, never showing a password.
        $changes = [];
        foreach (MailSettings::KEYS as $key) {
            if ($before[$key] === $after[$key]) {
                continue;
            }
            $changes[] = in_array($key, MailSettings::PASSWORDS, true)
                ? self::LABELS[$key].' '.($after[$key] === '' ? 'removed' : 'changed')
                : self::LABELS[$key].': '.self::shown($before[$key]).' → '.self::shown($after[$key]);
        }
        if ($changes === []) {
            return redirect()->route('admin.mail-settings.show')->with('status', 'Nothing changed.');
        }

        $summary = implode('; ', $changes);
        AuditLog::create(['user_id' => $request->user()->id, 'action' => 'mail.settings_updated', 'ip_address' => $request->ip(),
            'details' => ['changes' => mb_substr($summary, 0, 480)]]);
        // Alert first and send it now, through the account known to work, before switching.
        $alerts->mailSettingsChanged($request->user(), $summary);

        MailSettings::save($after);
        app(Mailbox::class)->forgetUnread();

        return redirect()->route('admin.mail-settings.show')
            ->with('status', 'Email settings saved and in use. Send a test email and test the Mailbox to check them.');
    }

    /** Sends a test email with the settings in use to the signed-in owner, and shows the mail server's answer if it fails. */
    public function testSend(Request $request)
    {
        $to = (string) $request->user()->email;
        config(['mail.mailers.smtp.timeout' => config('mail.mailers.smtp.timeout') ?: 15]);
        try {
            Mail::to($to)->send(new MailSettingsTest);
        } catch (Throwable $exception) {
            Log::warning('Email settings test failed.', ['exception' => $exception::class]);
            AuditLog::create(['user_id' => $request->user()->id, 'action' => 'mail.test_failed', 'ip_address' => $request->ip()]);

            return back()->withErrors(['mail' => 'The test email could not be sent. The mail server said: '.mb_substr($exception->getMessage(), 0, 300)]);
        }
        AuditLog::create(['user_id' => $request->user()->id, 'action' => 'mail.test_sent', 'ip_address' => $request->ip()]);

        return back()->with('status', self::mailerDelivers()
            ? "Test email sent to {$to} through ".config('mail.mailers.smtp.host').'. Check the inbox (and the spam folder).'
            : 'The site is set to the "'.config('mail.default').'" mailer, so the test was only written to the log. Fill in the outgoing server to send real email.');
    }

    /** Signs in to the Mailbox server with the settings in use and lists its folders. */
    public function testMailbox(Request $request)
    {
        app(Mailbox::class)->forgetUnread();
        if (blank(config('mailbox.imap.host')) || blank(config('mailbox.imap.username')) || blank(config('mailbox.imap.password'))) {
            return back()->withErrors(['mail' => 'The Mailbox server, username or password is missing.']);
        }
        try {
            app()->forgetInstance(MailboxClient::class);
            $folders = app(MailboxClient::class)->folders();
        } catch (Throwable $exception) {
            Log::warning('Mailbox settings test failed.', ['exception' => $exception::class]);
            AuditLog::create(['user_id' => $request->user()->id, 'action' => 'mail.mailbox_test_failed', 'ip_address' => $request->ip()]);

            return back()->withErrors(['mail' => 'Could not sign in to the Mailbox server: '.mb_substr($exception->getMessage(), 0, 300)]);
        }
        AuditLog::create(['user_id' => $request->user()->id, 'action' => 'mail.mailbox_tested', 'ip_address' => $request->ip()]);

        return back()->with('status', 'Signed in to '.config('mailbox.imap.host').' as '.config('mailbox.imap.username').' and found '.count($folders).' folder(s).');
    }

    /** Whether the configured mailer really delivers (not the log or array test drivers). */
    public static function mailerDelivers(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array'], true);
    }

    private static function encryptionOf(mixed $scheme, mixed $port): string
    {
        return $scheme === 'smtps' || (int) $port === 465 ? 'ssl' : 'tls';
    }

    private static function shown(string $value): string
    {
        return $value === '' ? '(server setting)' : '"'.$value.'"';
    }
}
