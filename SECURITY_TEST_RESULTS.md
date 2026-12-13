# Security test results (13 December 2026)

## Automated, local (branch `security/audit-2026-12-13`, Windows, PHP 8.5.13, Node 26.12.1)

| Command | Result |
|---|---|
| `composer audit` | No security vulnerability advisories found; no abandoned packages |
| `npm audit` | found 0 vulnerabilities |
| `php artisan test` (0.6.10 baseline) | 331 passed, 20 skipped, 8 failed |
| `php artisan test` (0.6.11) | **340 passed, 20 skipped, 8 failed** |
| `php artisan test --filter=SecurityAuditRegressionTest` on 0.6.11 | 9 passed |
| Same tests with the fixes stashed (0.6.10 code) | 9 failed, which shows each test catches the problem it covers |
| `php artisan test --filter='SecurityAuditRegressionTest\|RolesTest\|TwoFactorTest\|ContactEmailTest\|BackupTest'` | 40 passed (301 assertions) |
| `vendor/bin/pint --test` | passed |
| `npm run build` | built |

**Outstanding failures:** 8 tests in `tests/Feature/DeploymentTest.php` fail with an `ErrorException` from `openssl_pkey_export` on this Windows PC. They fail the same way on the unmodified 0.6.10 code and pass in CI on Linux. They are not caused by this change.

Coverage already in the suite: unauthenticated admin access (`RequestSecurityTest`, `SecurityReviewTest`), every admin route mapped to a role (`RolesTest`), per-role page and action access, CSRF, validation, uploads (`AssetManagementTest`, `MediaGalleryTest`, `GoogleFontsTest`), backups and restore (`BackupTest`), mailbox (`MailboxTest`), two-factor (`TwoFactorTest`), privacy export and erase (`PrivacyCentreTest`).

New regression tests (`tests/Feature/SecurityAuditRegressionTest.php`):

1. Live preview requires the content permission (Support 403, Editor 200, guest → login)
2. Dashboard shows other people's activity only with the security permission
3. Failed passwords are capped per account across 50 different IPs, and the cap lifts after an hour
4. Ten wrong two-factor codes in a row end the pending sign-in
5. Contact name and subject reject line breaks (nothing saved or mailed)
6. Contact form site-wide hourly cap (429 after the limit)
7. Backup names with a trailing newline are rejected
8. security.txt has a contact and a future Expires, and returns 404 without a contact
9. The default password rule refuses short passwords

## External, live site (non-destructive)

| Test | Command | Result |
|---|---|---|
| Headers | `curl -D - https://hamidbayat.co.uk/` | CSP (nonce), XFO, nosniff, Referrer-Policy, Permissions-Policy, COOP and HSTS present; cookies Secure, HttpOnly (session), SameSite=Lax |
| Redirects | `curl -I http://…`, `http://www…`, `https://www…` | 301 to `https://hamidbayat.co.uk` |
| Certificate | `openssl s_client … \| openssl x509 -dates` | Let's Encrypt YE2, 4 Nov 2026 to 2 Feb 2027, SAN apex and www, verify 0 |
| Protocols | `openssl s_client -tls1 / -tls1_1 / -tls1_2 / -tls1_3` | 1.0 and 1.1 refused (alert 70); 1.2 and 1.3 accepted |
| Weak ciphers | `-cipher AES128-SHA / ECDHE-RSA-AES128-SHA / DES-CBC3-SHA / RC4-SHA` | All refused; ECDHE-ECDSA-AES128-GCM-SHA256 accepted |
| Sensitive paths | `curl -w '%{http_code}'` over 40 paths (.env variants, .git, dumps, logs, composer files, debug tools) | All 403 or 404 |
| Error disclosure | POST /contact without a token, DELETE /, NUL byte in the path | 419, 405 and 400, with no stack trace |
| Direct storage | `/storage/portfolio-media/<file>` | 404 |
| DNS | `nslookup`, `dns.google/resolve` | SPF OK; DMARC `p=none`; no CAA; no DS or DNSKEY |
| robots and sitemap | `curl /robots.txt /sitemap.xml` | 200; `/admin` and `/preview` disallowed |
| security.txt | `curl /.well-known/security.txt` | 404 (fixed in 0.6.11, pending deploy) |

## Production configuration (read-only SSH)

| Check | Result |
|---|---|
| `php artisan about` | production, debug OFF, Laravel 13.46.0, PHP 8.3.37, config and views cached; routes and events not cached |
| `.env` flags (no secrets printed) | `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_ENCRYPT/SECURE/HTTP_ONLY=true`, `SAME_SITE=lax`, `LOG_LEVEL=warning` |
| Permissions | `.env` 600; shared, backups, storage and logs 700 |
| `SHOW GRANTS` | USAGE on `*.*`; ALL on `u504051894_portfolio.*` only |
| Logs | 0 password mentions; errors are intermittent MySQL connection failures on the host |
| Backups | 14 present; latest `backup-20261213-031502-202bb3.zip` verified true (schema 14, 28 tables, 2610 rows, 23 files); web request → 404 |
| Scheduler | `schedule:list` shows backups, health, audit, alerts and SEO jobs |

## Not performed

- OWASP ZAP passive or active scan.
- A staging restore of a production backup (needs approval, because it contains personal data).
- Re-checking the fixes on the live site, which needs 0.6.11 deployed first.
