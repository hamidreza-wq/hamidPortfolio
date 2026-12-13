# Deployment security guide: hamidbayat.co.uk on Hostinger

This complements `DEPLOYMENT.md`, which describes the release process. It covers the security settings a production deploy must keep. Never commit `.env`, passwords or keys, and never paste them into chat or tickets.

## Layout (Hostinger shared hosting)

```
~/domains/hamidbayat.co.uk/
  public_html -> releases/<release>/backend/public   (the ONLY web root)
  releases/<release>/backend/...                      (code, 0700 directories, 0600 files)
  releases/<release>/backend/.env                     (0600)
  releases/<release>/backend/storage -> shared/storage
  shared/storage/                                     (0700)
  backups/                                            (0700: pre-deploy backups)
```

- `backend/public` must contain only `index.php`, `.htaccess`, `favicon.ico`, the `storage` symlink and built assets.
- Uploaded media and fonts are served by Laravel (`/media/{id}` and `/fonts/{id}`), which adds `nosniff` and content-type checks. Hostinger does not follow the `public/storage` symlink (direct `/storage/...` returns 404). Keep it that way.
- `public/.htaccess` must keep `Options -Indexes -MultiViews` and the www → apex and front-controller rules.

## Required production environment

| Variable | Value |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | `https://hamidbayat.co.uk` |
| `APP_KEY` | set; keep it secret. Backups of encrypted columns need the same key |
| `LOG_LEVEL` | `warning` |
| `SESSION_DRIVER` | `database` |
| `SESSION_LIFETIME` | `120` (also the admin idle timeout) |
| `SESSION_ENCRYPT` | `true` |
| `SESSION_SECURE_COOKIE` | `true` |
| `SESSION_HTTP_ONLY` | `true` |
| `SESSION_SAME_SITE` | `lax` |
| `DB_HOST` | `localhost` (never the remote `srvNNNN.hstgr.io` host) |
| `CONTACT_RECIPIENT` | owner mailbox (also used by security.txt) |
| `SECURITY_CONTACT` | optional; `mailto:` or `https:` address for security.txt |
| `CONTACT_GLOBAL_PER_HOUR` / `TESTIMONIAL_GLOBAL_PER_HOUR` | optional; defaults 30 and 20 |
| `HSTS_INCLUDE_SUBDOMAINS` | leave unset until every subdomain serves HTTPS |

To check the flags without printing secrets:

```sh
grep -E '^(APP_ENV|APP_DEBUG|SESSION_[A-Z_]*|LOG_LEVEL)=' .env
php artisan about --only=environment
```

## Permissions

```sh
chmod 600 .env
find releases/<release>/backend -type d -exec chmod 700 {} +   # public/ stays 755
chmod 755 releases/<release>/backend/public
chmod 700 ~/domains/hamidbayat.co.uk/{shared,backups} shared/storage
```

## Caches after deploy

```sh
php artisan config:cache && php artisan view:cache
php artisan route:cache && php artisan event:cache   # recommended (not yet in the deploy script)
```

## Database

- The user `u504051894_portfolio` has privileges only on its own database. Migrations need DDL, which is why it has ALL on that database. Hostinger does not offer finer roles on shared plans.
- Remote MySQL access must stay off in hPanel (Databases → Remote MySQL) unless it is needed temporarily.

## SSL and DNS (hPanel → Domains → DNS / SSL)

Current state (13 Dec 2026): Let's Encrypt certificate (auto-renew); SPF and DKIM through Hostinger; CAA `0 issue "letsencrypt.org"` and `0 iodef "mailto:hamid@hamidbayat.co.uk"` added; DMARC `p=none; rua=mailto:hamid@hamidbayat.co.uk; fo=1` (reporting stage); no DNSSEC.

Steps 1 and the first half of 2 are done. Still to do: tighten DMARC after the reporting period. DNSSEC is not offered on Hostinger's nameservers (the hPanel DNSSEC tab is only for zones signed by an external DNS provider), so step 3 needs a DNS provider move first.

1. **CAA.** Add `CAA 0 issue "letsencrypt.org"` on `@`. Check with Hostinger first whether its SSL issuer for this plan is only Let's Encrypt. If it uses others (for example Sectigo or Google Trust Services), add a line for each, or renewals will fail. Optional: `CAA 0 iodef "mailto:<owner address>"`.
2. **DMARC.** Watch reports first: `v=DMARC1; p=none; rua=mailto:<owner address>`. After 2–4 weeks with only Hostinger senders passing, change it to `p=quarantine`, then `p=reject`. If another service sends mail as `@hamidbayat.co.uk`, add it to SPF first.
3. **DNSSEC.** hPanel → Domains → hamidbayat.co.uk → DNSSEC → Enable, with Hostinger nameservers (`aurora` and `nebula.dns-parking.com`). Check `dig +dnssec hamidbayat.co.uk` returns the `ad` flag.
4. **Keep** the `google-site-verification` TXT record (Search Console).

## Backups and recovery

- An automatic backup runs daily at 03:15 (`portfolio:backup:create`). Each one is verified (checksum and re-read) and 14 are kept, in `shared/storage/app/private/backups` (0600, not web-reachable). Each deploy also makes a copy in `~/domains/hamidbayat.co.uk/backups/`.
- **The backup does not include `.env` or `APP_KEY`.** Keep a copy of `.env` in a password manager or other offline store. Without the same `APP_KEY`, two-factor secrets and Search Console tokens can't be decrypted.
- **Restore:** use Dashboard → Backups, or `php artisan portfolio:backup:restore <name>`. The restore takes a safety backup first, refuses a different schema version, checks the checksum and only restores allow-listed tables.
- **Roll back code:** point `public_html` back to the previous `releases/<release>/backend/public` and run `php artisan config:cache`.
- **Restore drill (not yet done):** copy one backup to a staging database, restore it, and check the admin login and pages. It contains personal data (contact messages), so do it on a private machine and delete the copy afterwards.

## After deploying 0.6.11

```sh
curl -s https://hamidbayat.co.uk/.well-known/security.txt          # Contact + Expires
curl -sI https://hamidbayat.co.uk/up | grep -i x-portfolio-version  # 0.6.11
curl -s -o /dev/null -w '%{http_code}\n' https://hamidbayat.co.uk/preview   # 302 to login
```

Then sign in and confirm the dashboard, the live preview (owner and editor) and the contact form still work.
