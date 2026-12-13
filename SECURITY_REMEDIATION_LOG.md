# Security remediation log: 0.6.11

Branch `security/audit-2026-12-13`, based on `origin/main` (0.6.10). Finding IDs refer to `SECURITY_AUDIT_REPORT.md`.

| File | Change | Why | Finding |
|---|---|---|---|
| `backend/routes/web.php` | `/preview` gains `admin.idle` and `admin.permission` | Any role could read drafts and private repository names | M-1 |
| `backend/app/Support/Roles.php` | `portfolio.preview` → `content` | Needed by the permission check above (unmapped routes are owner-only) | M-1 |
| `backend/app/Http/Controllers/Admin/DashboardController.php` | "Recent changes" scoped to the user's own actions unless they have `security` | Cross-user activity was visible to every role | L-4 |
| `backend/app/Http/Controllers/Admin/AuthController.php` | Per-account failed-password counter (50 an hour); two-factor streak lock (10 wrong codes → pending sign-in dropped, 15-minute lock); `max:1024` on the password | Distributed brute force; unbounded code guessing across re-logins | L-1, L-2 |
| `backend/app/Providers/AppServiceProvider.php` | `Password::defaults()` (12+ characters, `uncompromised()` in production); `contact-global` and `testimonial-global` rate limiters | Weak password policy; spam spread across many IPs | L-3, L-6 |
| `backend/app/Http/Controllers/Admin/AccountSetupController.php` | Uses `Password::default()` | L-3 | L-3 |
| `backend/app/Console/Commands/CreatePortfolioAdmin.php` | Uses `Password::default()`, plus `max:200` | L-3 | L-3 |
| `backend/app/Http/Controllers/PublicContactController.php` | `not_regex:/[\r\n]/` on `name` and `subject` | Values reach the mail Subject and Reply-To | L-5 |
| `backend/app/Http/Controllers/PublicTestimonialController.php` | `not_regex:/[\r\n]/` on `name`, `role` and `company` | Single-line fields | L-5 |
| `backend/app/Http/Controllers/ProjectDetailController.php` | New `securityTxt()` action | RFC 9116 contact | L-7 |
| `backend/config/portfolio.php` | `contact_global_per_hour`, `testimonial_global_per_hour`, `security_contact` | Configuration for the above | L-6, L-7 |
| `backend/.env.example` | Documents `CONTACT_GLOBAL_PER_HOUR`, `TESTIMONIAL_GLOBAL_PER_HOUR`, `SECURITY_CONTACT` | Configuration for the above | |
| `backend/app/Services/Backups/BackupManager.php` | `NAME_PATTERN` gains the `D` modifier | Trailing newline matched `$` | I-1 |
| `backend/tests/Feature/SecurityAuditRegressionTest.php` | New: 9 regression tests | One or more per fix | all |
| `VERSION`, `CHANGELOG.md` | 0.6.11 | Release notes | |
| `SECURITY_*.md`, `DEPLOYMENT_SECURITY_GUIDE.md` | New reports | Phase 13 | |

No database migration (schema stays 14). `composer.lock` and `package-lock.json` are unchanged. No public design, content, SEO or features changed. The only new public surface is `/.well-known/security.txt`.

## Test results

- New regression tests: **9/9 pass** on 0.6.11. **9/9 fail** on 0.6.10 (checked by stashing the fixes), so each test catches the problem it covers.
- Affected classes (`RolesTest`, `TwoFactorTest`, `ContactEmailTest`, `BackupTest`, the regression tests): 40 passed.
- Full suite: **340 passed, 20 skipped, 8 failed.** The 8 failures are `DeploymentTest` cases that fail with an OpenSSL key-generation error on Windows. The 0.6.10 baseline had the same 8 failures, with 331 passed.
- `vendor/bin/pint --test`: pass. `npm run build`: pass.
