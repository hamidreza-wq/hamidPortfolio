<?php

/*
 * The dashboard Mailbox reads the site owner's mailbox over IMAP and sends
 * through the normal Laravel mailer. Mail is never stored in the database;
 * only the inbox unread count is cached, briefly.
 *
 * The IMAP login defaults to the SMTP login (MAIL_USERNAME / MAIL_PASSWORD),
 * since a hosted mailbox normally uses the same credentials for both.
 */

$smtpHost = (string) env('MAIL_HOST', '');

return [
    'imap' => [
        // smtp.hostinger.com -> imap.hostinger.com when no IMAP host is set.
        'host' => env('MAILBOX_IMAP_HOST', str_starts_with($smtpHost, 'smtp.') ? 'imap.'.substr($smtpHost, 5) : $smtpHost),
        'port' => (int) env('MAILBOX_IMAP_PORT', 993),
        'encryption' => env('MAILBOX_IMAP_ENCRYPTION', 'ssl'),
        'validate_cert' => (bool) env('MAILBOX_IMAP_VALIDATE_CERT', true),
        'username' => env('MAILBOX_IMAP_USERNAME', env('MAIL_USERNAME')),
        'password' => env('MAILBOX_IMAP_PASSWORD', env('MAIL_PASSWORD')),
        'timeout' => (int) env('MAILBOX_IMAP_TIMEOUT', 15),
    ],

    // The address mail is sent from. Defaults to the mailbox login.
    'address' => env('MAILBOX_ADDRESS', env('MAILBOX_IMAP_USERNAME', env('MAIL_USERNAME'))),
    'name' => env('MAILBOX_FROM_NAME', env('MAIL_FROM_NAME', 'Hamid Bayat')),

    // Laravel mailer used for sending. Tests switch this to "array".
    'mailer' => env('MAILBOX_MAILER', 'smtp'),

    'per_page' => 25,

    // Larger emails are not downloaded into the dashboard (use webmail).
    'max_open_mb' => 15,

    // Seconds the inbox unread count is cached; a failed login is cached
    // longer so the poller never hammers the server with bad credentials.
    'unread_cache_seconds' => 30,
    'failure_cache_seconds' => 300,

    // Sending limits.
    'sends_per_hour' => (int) env('MAILBOX_SENDS_PER_HOUR', 30),
    'sends_per_day' => (int) env('MAILBOX_SENDS_PER_DAY', 100),
    'max_recipients' => 50,
    'max_attachments' => 10,
    'max_attachment_kb' => 10 * 1024,
    'max_total_attachment_kb' => 25 * 1024,
];
