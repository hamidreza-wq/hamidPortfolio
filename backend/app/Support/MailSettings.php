<?php

namespace App\Support;

use App\Models\AdminSetting;
use App\Services\Mailbox\MailboxClient;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * The site's email account settings, changed by the mailbox owner on Email settings in the dashboard: the outgoing
 * (SMTP) server the site sends through, and the incoming (IMAP) server the Mailbox reads. They are stored in
 * admin_settings, passwords encrypted with APP_KEY. Every empty field falls back to the server's .env value, so
 * the site keeps working exactly as before until something is saved, and emptying a field undoes it.
 */
final class MailSettings
{
    /** The connection encryption choices, as shown on the page. */
    public const ENCRYPTIONS = [
        'ssl' => 'SSL (usually port 465 for sending, 993 for the Mailbox)',
        'tls' => 'TLS / STARTTLS (usually port 587 for sending, 143 for the Mailbox)',
        'none' => 'None (not recommended)',
    ];

    /** Keys in admin_settings, which nothing on the public site reads. */
    public const KEYS = [
        'mail_host', 'mail_port', 'mail_encryption', 'mail_username', 'mail_password', 'mail_from_address', 'mail_from_name',
        'imap_host', 'imap_port', 'imap_encryption', 'imap_username', 'imap_password',
    ];

    public const PASSWORDS = ['mail_password', 'imap_password'];

    /** Container key holding the server's own (.env) values, remembered before anything saved here is applied. */
    private const SERVER_DEFAULTS = 'mail-settings.server-defaults';

    /**
     * The stored values with passwords decrypted. A password that cannot be decrypted (for example after a
     * restore made with another APP_KEY) counts as not set.
     *
     * @return array<string, string>
     */
    public static function stored(): array
    {
        // Read fresh each time (one small query), so a restore or another process's save is picked up at once.
        $raw = AdminSetting::query()->whereIn('key', self::KEYS)->pluck('value', 'key')->map(fn ($value) => (string) $value)->all();
        $values = [];
        foreach (self::KEYS as $key) {
            $values[$key] = (string) ($raw[$key] ?? '');
        }
        foreach (self::PASSWORDS as $key) {
            if ($values[$key] !== '') {
                try {
                    $values[$key] = Crypt::decryptString($values[$key]);
                } catch (DecryptException) {
                    $values[$key] = '';
                }
            }
        }

        return $values;
    }

    /** Saves the given values (passwords encrypted), then uses them straight away. */
    public static function save(array $values): void
    {
        foreach (self::KEYS as $key) {
            $value = (string) ($values[$key] ?? '');
            if (in_array($key, self::PASSWORDS, true) && $value !== '') {
                $value = Crypt::encryptString($value);
            }
            AdminSetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
        self::apply();
    }

    /**
     * The server's own (.env) mail and Mailbox settings, before anything saved here is applied.
     *
     * @return array{default: mixed, from_address: mixed, from_name: mixed, smtp: array<string, mixed>, imap: array<string, mixed>, mailbox_address: mixed, mailbox_name: mixed}
     */
    public static function serverDefaults(): array
    {
        if (app()->bound(self::SERVER_DEFAULTS)) {
            return app(self::SERVER_DEFAULTS);
        }
        $defaults = [
            'default' => config('mail.default'),
            'from_address' => config('mail.from.address'),
            'from_name' => config('mail.from.name'),
            'smtp' => (array) config('mail.mailers.smtp'),
            'imap' => (array) config('mailbox.imap'),
            'mailbox_address' => config('mailbox.address'),
            'mailbox_name' => config('mailbox.name'),
        ];
        app()->instance(self::SERVER_DEFAULTS, $defaults);

        return $defaults;
    }

    /**
     * Puts the saved values into the running configuration. Runs at every boot (AppServiceProvider). If the
     * database cannot be read, the server's own settings simply stay in use.
     */
    public static function apply(): void
    {
        $server = self::serverDefaults();
        try {
            $values = self::stored();
        } catch (Throwable) {
            return;
        }
        $smtp = $server['smtp'];
        $imap = $server['imap'];

        $smtpHost = $values['mail_host'] ?: (string) ($smtp['host'] ?? '');
        $smtpUser = $values['mail_username'] ?: (string) ($smtp['username'] ?? '');
        $smtpPassword = $values['mail_password'] ?: (string) ($smtp['password'] ?? '');

        $config = [
            'mail.mailers.smtp.host' => $smtpHost,
            'mail.mailers.smtp.port' => $values['mail_port'] !== '' ? (int) $values['mail_port'] : ($smtp['port'] ?? null),
            'mail.mailers.smtp.username' => $smtpUser,
            'mail.mailers.smtp.password' => $smtpPassword,
            'mail.mailers.smtp.scheme' => $smtp['scheme'] ?? null,
            'mail.from.address' => $values['mail_from_address'] ?: $server['from_address'],
            'mail.from.name' => $values['mail_from_name'] ?: $server['from_name'],
            // A mail server saved here means the site should really send email.
            'mail.default' => $values['mail_host'] !== '' ? 'smtp' : $server['default'],
        ];
        if ($values['mail_encryption'] !== '') {
            $config['mail.mailers.smtp.scheme'] = $values['mail_encryption'] === 'ssl' ? 'smtps' : 'smtp';
            $config['mail.mailers.smtp.auto_tls'] = $values['mail_encryption'] !== 'none';
            $config['mail.mailers.smtp.require_tls'] = $values['mail_encryption'] === 'tls';
        }

        // The Mailbox: an empty IMAP login uses the outgoing login; an empty IMAP server follows a saved
        // outgoing server (smtp.example.com → imap.example.com), like the .env fallback does.
        $imapHost = $values['imap_host'];
        if ($imapHost === '' && $values['mail_host'] !== '') {
            $imapHost = str_starts_with($smtpHost, 'smtp.') ? 'imap.'.substr($smtpHost, 5) : $smtpHost;
        }
        $imapUser = $values['imap_username'] ?: ($values['mail_username'] ?: (string) ($imap['username'] ?? ''));
        $config += [
            'mailbox.imap.host' => $imapHost ?: ($imap['host'] ?? ''),
            'mailbox.imap.port' => $values['imap_port'] !== '' ? (int) $values['imap_port'] : ($imap['port'] ?? 993),
            'mailbox.imap.encryption' => match ($values['imap_encryption']) {
                '' => $imap['encryption'] ?? 'ssl',
                'none' => false,
                default => $values['imap_encryption'],
            },
            'mailbox.imap.username' => $imapUser,
            'mailbox.imap.password' => $values['imap_password'] ?: ($values['mail_password'] ?: (string) ($imap['password'] ?? '')),
            'mailbox.address' => ($values['imap_username'] !== '' || $values['mail_username'] !== '') ? $imapUser : $server['mailbox_address'],
            'mailbox.name' => $values['mail_from_name'] ?: $server['mailbox_name'],
        ];

        config($config);

        // Anything already built with the old settings must be rebuilt.
        if (app()->resolved('mail.manager')) {
            app('mail.manager')->forgetMailers();
        }
        app()->forgetInstance(MailboxClient::class);
    }
}
