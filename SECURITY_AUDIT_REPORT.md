# Security audit report: hamidbayat.co.uk

**Date:** 13 December 2026
**Version audited:** 0.6.10 (live), fixes in 0.6.11 (branch `security/audit-2026-12-13`)
**Auditor:** AI assistant (Claude), working in the project repository with read-only SSH access to the live server
**Method:** code review of every route, middleware, controller, service and view (split into three parallel reviews: authentication and authorisation; file handling, uploads and outbound requests; public pages, rendering, forms and front-end JavaScript), Composer and npm audits, the full PHPUnit suite, non-destructive external checks of the live site (headers, TLS, redirects, DNS, sensitive paths), and read-only inspection of the production layout, `.env` flags (secrets never printed), permissions, logs, schedule, database grants and backups.

This is a code review and a non-destructive external assessment. No exploitation, brute forcing, denial-of-service or active scanning was run against the live site. OWASP ZAP was not used. Passing tests are not proof that no vulnerability exists.

## Summary

| Severity | Found | Fixed in code (0.6.11) | Blocked (needs DNS access or approval) | Accepted / informational |
|---|---|---|---|---|
| Critical | 0 | 0 | 0 | 0 |
| High | 0 | 0 | 0 | 0 |
| Medium | 1 | 1 | 0 | 0 |
| Low | 10 | 8 (+ DMARC in progress) | 1 (DNSSEC) | 0 |
| Informational | 14 | 1 | 0 | 13 |

**The 0.6.11 fixes are tested locally but not yet deployed.** They go live only once the release is deployed, after the owner approves it.

The application was already in good shape. Earlier reviews (`SECURITY-REVIEW.md`, `HARDENING-REPORT.md`) were re-checked against the code and not taken on trust. Production runs with `APP_ENV=production` and `APP_DEBUG=false`. Session cookies are encrypted, Secure, HttpOnly and SameSite=Lax. Every sensitive path tested returns 403 or 404. TLS is 1.2 and 1.3 only, with AEAD ciphers. Every admin route goes through a role map that denies by default. Uploads are re-encoded, mailbox HTML is sanitised and sandboxed, and releases are signature-checked.

## Baseline

| Item | Value |
|---|---|
| Backend | Laravel 13.46.0, PHP 8.3.37 on the server (CLI); `composer.json` requires `^8.3`, platform pinned to 8.3.0 |
| Frontend | Static `index.html`, `app.mjs` and `styles.css` for the public site (no framework). The admin assets are built with Vite 7 and Tailwind 4 |
| Local toolchain | PHP 8.5.13, Node 26.12.1, Composer 2.9 |
| Database | MariaDB/MySQL on Hostinger `localhost`, database user `u504051894_portfolio` |
| Hosting | Hostinger shared hosting behind Hostinger's CDN (`hcdn`). `public_html` is a symlink to `releases/<release>/backend/public`; `storage` is shared |
| Sessions, cache, queue | database driver |
| Authentication | Session login at `/admin/login`, optional TOTP two-factor, invite links to set a password, no self-service password reset (by design) |
| Authorisation | `auth`, `auth.session`, `admin`, `admin.idle`, `admin.permission` on `/admin/*`; roles in `app/Support/Roles.php` (owner, administrator, editor, seo, support). Unmapped routes are owner-only |
| Public inputs | Contact form, testimonial form, page views (path and referrer host only) |
| Uploads | Admin-only images (JPEG, PNG, WebP, re-encoded with GD) and fonts (TTF, OTF, WOFF, WOFF2, magic-byte checked); theme JSON import |
| Integrations | SMTP and IMAP (Hostinger mail), Google Search Console OAuth, Google Analytics (consent-based), Google Fonts import, GitHub API (discovery and signed releases) |
| Deploys | Manual over SSH (see `DEPLOYMENT.md` and project notes); a signed-release Update button exists but no signing key is on this PC |

## Findings

### M-1 (Medium): live preview ignored roles

- **Affected:** `backend/routes/web.php` (`/preview`), `backend/app/Support/Roles.php`
- **Evidence:** `/preview` used only `auth`, `auth.session` and `admin`, without `admin.permission` or `admin.idle`. `PublicPortfolioController::preview` returns `previewPayloadForAdmin()`, which includes unpublished content and every repository name, including private ones (hidden from the public page since 0.6.10).
- **Risk:** any dashboard role, for example Support (contact inbox only), could read drafts and private repository names. The preview also stayed reachable after the idle timeout.
- **Fix:** added `admin.idle` and `admin.permission` to the route, and mapped `portfolio.preview` to the `content` permission.
- **Test:** `test_live_preview_requires_the_content_permission`. Support gets 403, Editor gets 200, a guest is redirected to login. The test fails on 0.6.10 and passes on 0.6.11.
- **Status:** fixed in code; live after deploy.

### L-1 (Low): password guessing not capped per account

- **Affected:** `backend/app/Http/Controllers/Admin/AuthController.php`
- **Evidence:** both login limits were per IP (5 a minute per email and IP, plus `throttle:5,1`).
- **Risk:** a botnet rotating addresses could guess one account's password without limit.
- **Fix:** an extra per-account counter allows 50 failed passwords an hour from any address. It is high enough that a stranger cannot easily lock the owner out, and the block only lasts an hour. The password field now also has `max:1024`.
- **Test:** `test_failed_passwords_are_capped_per_account_across_addresses`. After 50 failures from 50 addresses the right password is refused, and an hour later it is accepted.
- **Status:** fixed in code.

### L-2 (Low): two-factor guessing continued across re-logins

- **Affected:** `AuthController::verifyChallenge`
- **Evidence:** 5 codes a minute per user, reset by every new password sign-in, so someone who already had the password could keep guessing.
- **Fix:** 10 wrong codes in a row end the pending sign-in and lock code entry for 15 minutes. The streak clears after a successful code.
- **Test:** `test_ten_wrong_two_factor_codes_in_a_row_end_the_pending_sign_in`.
- **Status:** fixed in code.

### L-3 (Low): weak admin password policy

- **Affected:** `AccountSetupController`, `CreatePortfolioAdmin`
- **Evidence:** only `min:12`, with no breach check.
- **Fix:** `Password::defaults()` is set in `AppServiceProvider`: at least 12 characters, and in production `uncompromised()`. That uses the Have I Been Pwned k-anonymity range API, which only receives the first five characters of the SHA-1 hash. Both the setup form and the CLI use it.
- **Test:** `test_account_setup_password_needs_twelve_characters`, plus the existing invite tests.
- **Status:** fixed in code.

### L-4 (Low): dashboard showed every user's activity to every role

- **Affected:** `backend/app/Http/Controllers/Admin/DashboardController.php`
- **Evidence:** "Recent changes" loaded the latest audit entries for all users and every role could see them, although the full log is reserved for the `security` permission. Note: the reviewer's claim that `/admin/security` leaks the log was checked and is **not** a finding. The view gates every log section with `@can('security')`, and `RolesTest` already covers that.
- **Fix:** roles without `security` see only their own actions.
- **Test:** `test_dashboard_shows_other_peoples_activity_only_with_the_security_permission`.
- **Status:** fixed in code.

### L-5 (Low): line breaks accepted in single-line public form fields

- **Affected:** `PublicContactController`, `PublicTestimonialController`, `Mail/ContactMessageReceived`
- **Evidence:** the contact `name` and `subject` go into the mail Subject and Reply-To display name, and only `string|max` was checked. Symfony Mime encodes header values, so no header injection was shown. This fix is defence in depth.
- **Fix:** `not_regex:/[\r\n]/` on contact name and subject, and on testimonial name, role and company.
- **Test:** `test_contact_name_and_subject_reject_line_breaks`. Nothing is saved and nothing is mailed.
- **Status:** fixed in code.

### L-6 (Low): no site-wide cap on the public forms

- **Affected:** `backend/routes/web.php`, `AppServiceProvider`
- **Evidence:** the limits were per IP and per email only, so spam spread over many addresses was unbounded.
- **Fix:** named limiters `contact-global` (30 an hour) and `testimonial-global` (20 an hour), configurable with `CONTACT_GLOBAL_PER_HOUR` and `TESTIMONIAL_GLOBAL_PER_HOUR`.
- **Test:** `test_contact_form_has_a_site_wide_hourly_cap`.
- **Status:** fixed in code.

### L-7 (Low): no security.txt

- **Evidence:** `/.well-known/security.txt` and `/security.txt` returned 404 on the live site.
- **Fix:** new route `/.well-known/security.txt` (RFC 9116) with Contact (`SECURITY_CONTACT`, else `CONTACT_RECIPIENT`, which is set in production), a rolling one-year Expires, Preferred-Languages and Canonical. It returns 404 if no contact is configured.
- **Test:** `test_security_txt_lists_a_contact_and_a_future_expiry`.
- **Status:** fixed in code. After deploy, check that Hostinger serves `/.well-known/` through Laravel.

### L-8 (Low): DMARC policy is `p=none`

- **Evidence:** `_dmarc.hamidbayat.co.uk TXT "v=DMARC1; p=none"`. SPF (`include:_spf.mail.hostinger.com ~all`) is present.
- **Risk:** receivers are not asked to reject mail that spoofs `@hamidbayat.co.uk`.
- **Status:** **in progress.** On 13 Dec 2026 the record was changed to `v=DMARC1; p=none; rua=mailto:hamid@hamidbayat.co.uk; fo=1` (Hostinger API, confirmed on both authoritative nameservers). Aggregate reports now go to the owner. DKIM (`hostingermail-a/b/c._domainkey`) and SPF are already set up through Hostinger. After 2–4 weeks of reports showing only Hostinger as a sender, change `p=none` to `p=quarantine`.

### L-9 (Low): no CAA record

- **Evidence:** no CAA answer for `hamidbayat.co.uk` (Google DNS over HTTPS).
- **Risk:** any public CA may issue a certificate for the domain.
- **Status:** **fixed 13 Dec 2026.** Added `0 issue "letsencrypt.org"` and `0 iodef "mailto:hamid@hamidbayat.co.uk"` on `@` (Hostinger API; visible on public DNS). Cert Spotter shows Let's Encrypt as the only issuer for the domain, and Hostinger's DNS docs use the same value. The next renewal is due before 2 Feb 2027. If Hostinger's SSL ever fails to renew, check this record first (Hostinger's Lifetime SSL troubleshooting page says to remove CAA records if installation fails).

### L-10 (Low): DNSSEC not enabled

- **Evidence:** there is no DS record at `co.uk` and no DNSKEY; resolvers return `AD=false`.
- **Status:** **blocked: not available with Hostinger nameservers.** Checked 13 Dec 2026. hPanel's DNSSEC tab only accepts DS/DNSKEY values produced by an *external* DNS provider. Hostinger's guide says the records "must be generated by the provider where your domain is pointing via nameservers". `aurora` and `nebula.dns-parking.com` serve no DNSKEY, so adding a record there would make the domain fail validation. The only route is moving DNS hosting to a provider that signs zones (for example Cloudflare), then adding its DS record in this tab. That is a larger change, because the apex is an ALIAS to Hostinger's CDN and mail uses Hostinger DKIM, so it was not done. **Owner's decision (13 Dec 2026): leave DNSSEC off and accept the risk.** HTTPS and HSTS already stop visitors being sent to a fake copy of the site.

### Informational

| # | Item | Decision |
|---|---|---|
| I-1 | The backup name regex had no `D` modifier, so a trailing `\n` matched. It was not exploitable, because `is_file()` then fails | **Fixed** (`/D`), with a test |
| I-2 | HSTS is `max-age=31536000` without `includeSubDomains` or `preload` | Accepted. Turn on `HSTS_INCLUDE_SUBDOMAINS` only once every subdomain serves HTTPS |
| I-3 | `/up` sends `X-Portfolio-Version` | Accepted. The deploy script and health check use it to confirm the live version, and the changelog is in the repository anyway |
| I-4 | `SecurityHeaders` adds the CSP nonce to every `<script>` and `<style>` in HTML responses by regex, so the nonce would not stop a future HTML-injection bug | Accepted. All output is escaped today (verified). Moving the nonce into the templates is a larger refactor; recorded as future hardening |
| I-5 | Routes and events are not cached in production (config and views are) | Recommend `php artisan route:cache` and `event:cache` in the deploy script (performance only) |
| I-6 | The database user has ALL PRIVILEGES on its own database only (`USAGE` globally) | Accepted. Hostinger shared hosting creates users this way, and migrations need DDL. No access to other databases |
| I-7 | Mailbox HTML keeps inline `style` (overlay phishing inside the sandboxed frame) | Accepted. The frame is sandboxed with no scripts and no same-origin access |
| I-8 | Backup download needs the password but no two-factor step-up | Recommendation |
| I-9 | The reviewer noted that `public/storage` could serve deactivated fonts directly | **Not reproducible live:** `/storage/...` returns 404 on Hostinger (the symlink is not followed); files are served only through `/media/{id}` and `/fonts/{id}` |
| I-10 | The owner's email address is in the page source (`profile.email`) | Intentional ("Email me" button) |
| I-11 | `Server: hcdn`, `platform: hostinger` and `panel: hpanel` headers | Set by Hostinger's CDN and can't be changed from the app. No software versions are disclosed |
| I-12 | Intermittent `SQLSTATE[HY000] [2002]` database connection errors in the logs (about 28 over 3 weeks) | Hosting-side. The scheduler retries. No secrets in the logs (0 password mentions) |
| I-13 | No absolute session lifetime (only a 120-minute idle timeout) | Recommendation |
| I-14 | An admin with no role is treated as owner (legacy accounts) | Accepted. Every current code path sets a role |

## What was checked and found sound

- **Sensitive files on the live site:** `.env`, `.env.backup`, `.env.production`, `.env.example`, `.git/HEAD`, `.git/config`, `backend/.env`, `backup.sql`, `database.sql`, `dump.sql`, `phpinfo.php` and `.DS_Store` all return 403. `composer.json`, `composer.lock`, `package.json`, `storage/logs/laravel.log`, `artisan`, `README.md`, `CHANGELOG.md`, `VERSION`, `info.php`, `server-status`, `telescope`, `horizon`, `_ignition/health-check` and `build/manifest.json` all return 404. Directories (`storage/`, `vendor/`, `build/`) redirect to 404 pages. `Options -Indexes` is on. Only `backend/public` is web-reachable (it holds `index.php`, `.htaccess`, `favicon.ico` and the `storage` symlink).
- **TLS:** Let's Encrypt ECDSA certificate covering `hamidbayat.co.uk` and `www`, valid until 2 Feb 2027, chain verifies. TLS 1.0 and 1.1 are refused (protocol alert), TLS 1.2 and 1.3 accepted, with only ECDHE-ECDSA AEAD suites. RC4, 3DES and CBC suites are refused.
- **Redirects:** `http://` → `https://` (301), `www` → apex (301), and the trailing-slash and `/index.php` rules work.
- **Headers:** CSP with a nonce (`object-src 'none'`, `base-uri 'self'`, `form-action 'self'`, `frame-ancestors 'self'`), `X-Frame-Options: SAMEORIGIN`, `nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, COOP `same-origin`, HSTS one year, and `Cache-Control: no-store, private` on HTML.
- **Cookies:** the session cookie is `secure; httponly; samesite=lax`, 2 hours. `XSRF-TOKEN` is `secure; samesite=lax`, and readable by JavaScript by design.
- **Errors:** a wrong method gives a generic 405, a missing CSRF token gives 419, and a NUL in the path gives 400. None show a stack trace (`APP_DEBUG=false` confirmed).
- **Code:** SQL is bound everywhere; the raw fragments are constants or integers from the database. Blade escapes output; Markdown uses `html_input=escape` and safe links only. JSON in scripts uses `JSON_HEX_*`. Models use `$fillable`, and writes go through `forceFill` with explicit arrays. CSRF is on everywhere. Sessions are regenerated on login and two-factor, and logout is a POST. There are no open redirects. Setup tokens are 285 bits, hashed, expire after 48 hours and are single use. Login errors do not reveal whether an account exists. Two-factor has replay protection. Uploads are sniffed, re-encoded and stored under random names. Backups are private, checksum-verified and have no upload route. Releases are Ed25519-signed and checked for zip-slip. SSRF is controlled with fixed hosts, no redirects and pinned public IPs. No shell execution anywhere in `app/`. Mailbox attachments are sent as octet-stream with `sandbox`.
- **Dependencies:** `composer audit` and `npm audit` both report no vulnerabilities and no abandoned packages (13 Dec 2026). Laravel 13 and PHP 8.3 are in security support.
- **Production:** `.env` is 0600; `shared/`, `storage/` and `backups/` are 0700; `storage/logs` and `bootstrap/cache` are 0700. Backups are daily at 03:15, verified, 14 kept, 0600, and return 404 over the web. The latest is `backup-20261213-031502-202bb3.zip` (verified, schema 14).

## Remaining risks

1. The 0.6.11 fixes are not live until deployed.
2. DMARC, CAA and DNSSEC (L-8 to L-10) need the owner's decision or hPanel access.
3. Restoring from a real production backup has not been tested in a staging copy. The restore code is covered by automated tests (`BackupTest`: restore, tamper detection, schema mismatch, unsafe paths). A full staging restore would copy personal data off the server, so it needs the owner's approval.
4. No active scan (OWASP ZAP) was run against the live site.
5. Eight `DeploymentTest` tests fail on this Windows PC with an OpenSSL key-generation error. They failed the same way before any change, and they pass in CI on Linux.
