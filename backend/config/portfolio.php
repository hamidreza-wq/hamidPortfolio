<?php

return [
    'contact_recipient' => env('CONTACT_RECIPIENT'),
    'contact_min_seconds' => (int) env('CONTACT_MIN_SECONDS', 2),
    'contact_max_seconds' => (int) env('CONTACT_MAX_SECONDS', 7200),
    'contact_global_per_hour' => (int) env('CONTACT_GLOBAL_PER_HOUR', 30),
    'testimonial_global_per_hour' => (int) env('TESTIMONIAL_GLOBAL_PER_HOUR', 20),
    // security.txt (RFC 9116) contact; falls back to CONTACT_RECIPIENT.
    'security_contact' => env('SECURITY_CONTACT'),
    'hsts_include_subdomains' => (bool) env('HSTS_INCLUDE_SUBDOMAINS', false),
    'analytics_retention_days' => (int) env('ANALYTICS_RETENTION_DAYS', 90),
    'backups' => [
        // Newest backups kept; older ones are removed after a successful backup.
        'keep' => max(2, (int) env('BACKUP_KEEP', 14)),
        'schedule' => env('BACKUP_SCHEDULE', '15 3 * * *'),
        'min_free_bytes' => 200 * 1024 * 1024,
    ],
];
