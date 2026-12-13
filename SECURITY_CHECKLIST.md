# Security checklist: hamidbayat.co.uk (13 December 2026)

Status: **PASS**, **FAIL**, **BLOCKED** (needs access or approval), **N/A**, or **PASS (0.6.11)** (fixed and tested in 0.6.11, not live yet).

## Transport and headers
| Check | Status |
|---|---|
| HTTPS enforced, HTTP → HTTPS 301 | PASS |
| www → apex 301 | PASS |
| Certificate valid, chain OK (Let's Encrypt, until 2 Feb 2027) | PASS |
| TLS 1.0 and 1.1 refused; 1.2 and 1.3 with AEAD only | PASS |
| HSTS | PASS (one year; `includeSubDomains` and preload not set, by choice) |
| Content-Security-Policy with nonce | PASS |
| X-Frame-Options and frame-ancestors | PASS |
| X-Content-Type-Options | PASS |
| Referrer-Policy | PASS |
| Permissions-Policy | PASS |
| Session cookie Secure, HttpOnly, SameSite=Lax, encrypted | PASS |
| No software version disclosure | PASS (`/up` version header kept on purpose for deploy checks) |

## DNS and email
| Check | Status |
|---|---|
| SPF | PASS |
| DMARC enforcing (`quarantine` or `reject`) | IN PROGRESS (`p=none` with reports since 13 Dec 2026; tighten after 2–4 weeks) |
| CAA | PASS (`letsencrypt.org` + iodef, 13 Dec 2026) |
| DNSSEC | ACCEPTED RISK (owner's decision 13 Dec 2026: Hostinger nameservers don't sign zones; not worth a DNS provider move) |
| security.txt | PASS (live in 0.6.11) |
| robots.txt and sitemap.xml (no admin or drafts) | PASS |

## Exposure
| Check | Status |
|---|---|
| .env and variants, .git, SQL dumps, logs, composer files not served | PASS |
| Directory listing off | PASS |
| Only `backend/public` is the document root | PASS |
| No debug pages (Ignition, Telescope, Horizon) | PASS |
| APP_ENV=production, APP_DEBUG=false | PASS |

## Application
| Check | Status |
|---|---|
| SQL injection | PASS |
| XSS (Blade, Markdown, JSON-LD, front-end JS) | PASS |
| CSRF | PASS |
| Login rate limiting per IP | PASS |
| Login rate limiting per account | PASS (0.6.11) |
| Two-factor brute-force lock | PASS (0.6.11) |
| Session fixation and logout | PASS |
| Password hashing (bcrypt) | PASS |
| Password policy with breach check | PASS (0.6.11) |
| Password reset | N/A (no self-service reset; invite links and CLI only) |
| Role enforcement on every admin route, deny by default | PASS |
| Live preview role check | PASS (0.6.11) |
| Dashboard activity scoped by role | PASS (0.6.11) |
| IDOR | PASS |
| Mass assignment | PASS |
| Open redirects | PASS |
| File uploads (sniffed, re-encoded, random names, no SVG or PHP) | PASS |
| Path traversal (backups, mailbox, media) | PASS |
| SSRF | PASS |
| Command execution | PASS (none in `app/`) |
| Mail header injection | PASS (Symfony Mime), plus PASS (0.6.11) input rule |
| Public form spam (honeypot, timing token, per-IP and per-email limits) | PASS |
| Public form site-wide cap | PASS (0.6.11) |
| Sensitive data in logs | PASS |

## Dependencies
| Check | Status |
|---|---|
| composer audit | PASS (0 advisories, 0 abandoned) |
| npm audit | PASS (0 vulnerabilities) |
| Laravel and PHP in security support | PASS (Laravel 13.46, PHP 8.3) |

## Hosting and operations
| Check | Status |
|---|---|
| .env 0600; storage, backups and shared 0700 | PASS |
| Database user limited to its own database | PASS (Hostinger grants ALL on that database only) |
| Backups daily, verified, private | PASS |
| Restore tested in a staging copy | BLOCKED (needs approval: copies personal data) |
| Scheduler running | PASS |
| Route and event cache | FAIL (performance only; recommended) |

## Outstanding actions
1. Done 13 Dec 2026: 0.6.11 deployed and re-checked live (PR #40 merged).
2. Around 10 Jan 2027, read the DMARC reports and change `p=none` to `p=quarantine`.
3. Optional: a staging restore drill; a two-factor step-up for backup download; add `route:cache` and `event:cache` to the deploy script.
