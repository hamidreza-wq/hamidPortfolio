# Changelog

## 0.8.8 - 2026-12-25 - Laravel 13.49, tooling updates

Schema-preserving (16 → 16), `composer.lock` changed.

- `laravel/framework` 13.48.0 → 13.49.0 and `league/commonmark`
  2.11.1 → 2.11.4.
- Development only: `phpunit/phpunit` 13.5.4 → 13.5.5, `axios`
  1.22.0 → 1.23.0, `laravel-vite-plugin` 3.2.1 → 3.2.2 and `vite`
  8.4.5 → 8.4.6, as listed in the daily software updates email.

## 0.8.7 - 2026-12-22 - Security fix for Markdown, tooling updates

Schema-preserving (16 → 16), `composer.lock` changed.

- Security: `league/commonmark` 2.10.15 → 2.11.1. The advisory published on
  22 Dec (GHSA-3jp3-hwvj-8g9p, medium) showed that about 32 KB of crafted
  Markdown could get around the table and placeholder limits and use up a
  128 MB memory limit.
- Development only: `nunomaduro/collision` 8.9.6 → 8.10.0 and `vite`
  8.4.4 → 8.4.5, as listed in the daily software updates email.

## 0.8.6 - 2026-12-20 - One alert per database blip

Schema-preserving (16 → 16), `composer.lock` unchanged.

- When the database refuses connections, each failed request used to add a
  second line to the log ("Dashboard notification could not be recorded"), and
  no alert was emailed because alerts are stored in that same database. The
  failures are now counted in a small file instead, and once the database
  answers again one "Database was briefly unreachable" alert (with the times
  and the number of failed requests) is shown on the dashboard and emailed.

## 0.8.5 - 2026-12-20 - Branded emails, database connection retry

Schema-preserving (16 → 16), `composer.lock` unchanged.

- Fix: the daily report listed bursts of "SQLSTATE[HY000] [2002] Operation not
  permitted" errors. `127.0.0.1` is the right database address (the MySQL server
  on the hosting machine itself); the errors came from Hostinger briefly refusing
  new connections when many requests arrive in the same second. The site now
  waits and retries a refused connection for about a second (100, 250, 600 ms)
  before failing. Wrong settings (unknown database, bad password) still fail at once.
- Every email (daily report, software updates, alerts, digest, contact messages,
  test email) now uses a branded HTML design in the website's colours, with a
  plain-text copy for mail apps that prefer it. Report lines show their time and
  an Error/Warning badge in their own columns; sections that need a look come first.
- `portfolio:daily-report --preview` and `portfolio:weekly-updates --preview`
  print the plain-text email; add `--html=<file>` to save the designed version.

## 0.8.4 - 2026-12-19 - PHP 8.4

Schema-preserving (16 → 16), `composer.lock` changed (run `composer install`).
**Requires PHP 8.4.1 or newer** (the live site was switched from 8.3 to 8.4).

- symfony/html-sanitizer 7.4 → 8.2 (cleans email HTML in the Mailbox).
- phpunit/phpunit 12.5 → 13.5 (development only).
- Minimum PHP raised to 8.4.1 in composer.json, the release manifest and the
  health check; CI now tests PHP 8.4 and 8.5.

## 0.8.3 - 2026-12-19 - Daily software update check at 02:00

Schema-preserving (16 → 16), `composer.lock` changed (run `composer install`).

- The software updates check now runs every day at 02:00 UK time (was Mondays
  07:30) and emails the result to each administrator who has the "Daily
  software updates email" switched on, even when everything is up to date.
- Package updates: nesbot/carbon 3.16.0, league/commonmark 2.10.15,
  @playwright/test 1.66.1 and npm sub-dependency refreshes. `composer audit`
  and `npm audit` report no advisories.

## 0.8.2 - 2026-12-19 - Daily report groups repeated errors

Schema-preserving (16 → 16), `composer.lock` unchanged.

- The daily report hides session ids, tokens and record numbers in log
  messages, so repeats of one problem are grouped into a single "×N" line
  (a brief database outage listed every visitor's session separately).

## 0.8.1 - 2026-12-19 - Daily report reads daily log files

Schema-preserving (16 → 16), `composer.lock` unchanged.

- The daily report's "Server errors and warnings" section now reads the daily
  log files the live server writes (`laravel-YYYY-MM-DD.log`), not only
  `laravel.log`, so it no longer says "No server log file yet" on the live site.

## 0.8.0 - 2026-12-19 - Alert emails and Email settings

Schema-changing (15 → 16): new `admin_settings` table and two columns on
`notification_preferences`, so deploy with migrations (manual SSH release).
`composer.lock` is unchanged. Ported from the Meisania dashboard (1.0.6–1.0.10).

- Every update, error and piece of unusual activity is now emailed to
  administrators. Immediate alerts are on by default and cover high- and
  medium-priority notices (batched, at most one email per 15 minutes). The
  migration turns them on, with every category, for existing administrators.
- New alerts: website errors and failed scheduled tasks; errors written to the
  server log; the website being updated to a new version (with its changelog
  entry, checked every five minutes); a sign-in from an address not used in 90
  days; passwords set, two-factor turned on, recovery codes renewed, sessions
  signed out, users invited/changed/removed, backups downloaded, deleted or
  restored, personal data exported or erased; email settings changed.
- Failed sign-ins are counted over a rolling 15 minutes (was one hour), one
  alert per window.
- Nightly OSV vulnerability check (02:15) of every installed Composer and npm
  package; each advisory is a security alert, resolved when it goes away.
- Daily report email at 07:00 UK time: health, advisories, server errors and
  warnings, failed tasks, backups, alerts, activity and waiting work.
  `php artisan portfolio:daily-report --preview` prints it.
- Weekly software updates email, Mondays 07:30 UK time.
  `php artisan portfolio:weekly-updates --preview` prints it.
- New owner-only **Email settings** page: change the SMTP and Mailbox (IMAP)
  account from the dashboard, with test buttons. Empty fields fall back to
  `.env`; passwords are encrypted; saving needs the dashboard password and
  alerts every administrator through the old account first.
- The release zip now includes CHANGELOG.md (never served) for the update email.

## 0.7.1 - 2026-12-17 - Dependency updates

Schema-preserving (15 → 15). `composer.lock` changed, so the deploy runs
`composer install --no-dev` on the server (manual SSH release).

- Laravel 13.46.0 → 13.48.0, Symfony components 7.4.26 → 7.4.27 (fixes
  CVE-2026-149621 in symfony/routing), Guzzle 8.8.1, PSR-7 3.7.0, Monolog
  3.14.0, CommonMark 2.10.13. `composer audit` was reporting 31 advisories in
  8 packages; it now reports none.
- Dev tools: PHPUnit 12.5.50, Pint 1.33.0, Whoops 2.19.5.
- npm packages updated within their current majors; `npm audit` is clean.
  Vite 8, laravel-vite-plugin 3 and concurrently 10 are still left out.

## 0.7.0 - 2026-12-13 - SEO

Schema-changing (14 → 15): new `seo_overrides` and `seo_redirects` tables, so
deploy with migrations (manual SSH release). `composer.lock` is unchanged.
Details: `docs/seo/SEO_REMEDIATION_LOG.md`.

- New dashboard section **SEO**: every public page's title, description,
  sharing tags, canonical and indexing in one list with bulk editing; a
  built-in audit (titles, descriptions, duplicates, canonicals, noindex,
  sitemap coverage, h1, Open Graph, JSON-LD validity, alt text, broken internal
  links) with Markdown/CSV export; Google snippet and social card previews;
  image alt-text bulk editor; safe redirects (only for addresses that would be
  404; no loops or chains); sitemap, robots.txt and Search Console page.
- Dashboard, sign-in and preview responses send `X-Robots-Tag: noindex, nofollow`.
- `/privacy` gets full metadata, sharing tags and schema, follows the indexing
  switch, and is listed in the sitemap.
- Blog index: clearer title and description; tag and later pages are
  `noindex, follow`.
- Project pages: linked JSON-LD graph (WebSite, Person, WebPage, CreativeWork,
  BreadcrumbList).
- Images: fingerprinted `/media/{id}?v=` addresses cached for a year, WebP
  copies via `<picture>`, width/height and `fetchpriority` on main images.
- `/styles.css` and `/app.mjs` are fingerprinted and cached for a year.
- Regression tests: `tests/Feature/SeoRegressionTest.php`.

## 0.6.11 - 2026-12-13

Schema-preserving (14 → 14). `composer.lock` is unchanged, so the previous
release's `vendor` can be reused. Security audit fixes; see
`SECURITY_AUDIT_REPORT.md`.

- The admin live preview (`/preview`) now needs the `content` permission and
  follows the idle timeout. Before, any signed-in role (Support, for example)
  could open it and see drafts and private repository names.
- The dashboard's "Recent changes" shows other people's actions only to roles
  with the `security` permission; others see their own.
- Sign-in: failed passwords are also capped per account (50 an hour, from any
  address), and 10 wrong two-factor codes in a row end the pending sign-in for
  15 minutes. The login password field has a maximum length.
- Admin passwords use `Password::defaults()`: 12 characters, and in production
  passwords found in known breaches are refused (Have I Been Pwned range API).
- Contact and testimonial forms refuse line breaks in single-line fields
  (name, subject, role, company), and have a site-wide hourly cap
  (`CONTACT_GLOBAL_PER_HOUR`, default 30; `TESTIMONIAL_GLOBAL_PER_HOUR`, 20).
- New `/.well-known/security.txt` (RFC 9116), from `SECURITY_CONTACT` or
  `CONTACT_RECIPIENT`.
- Backup names with a trailing newline no longer match the name pattern.
- Regression tests: `tests/Feature/SecurityAuditRegressionTest.php`.

## 0.6.10 - 2026-12-13

Schema-preserving (14 → 14). `composer.lock` is unchanged, so the previous
release's `vendor` can be reused.

- Private projects no longer reveal their GitHub repository name. The home
  page's project data only includes the repository name when the source is
  marked public; the admin live preview still gets every name, since it
  matches projects by repository. The static fallback data
  (`portfolio-data.mjs`) now keys the four private sample projects by slug
  instead of repository name.

## 0.6.9 - 2026-12-12

Schema-preserving (14 → 14). Dependency update: `composer.lock` changes, so
deploy with a fresh `composer install`, not the previous release's `vendor`.

- Routine dependency refresh within existing version ranges. Production:
  laravel/tinker 3.0.2 → 3.2.0 and nikic/php-parser 5.9.0 → 5.10.0.
  Development and test tools: laravel/pail 1.3.0, laravel/pint 1.32.3,
  nunomaduro/collision 8.9.6, phpunit 12.5.48, filp/whoops 2.19.4,
  sebastian/version 6.0.2. Front-end build tools: vite 7.3.8, tailwindcss and
  @tailwindcss/vite 4.3.5, axios 1.22.0, @playwright/test 1.66.0,
  @axe-core/playwright 4.14.1.
- `composer audit` and `npm audit` report no known vulnerabilities before or
  after. Major upgrades (vite 8, laravel-vite-plugin 3, concurrently 10) are
  left for a separate change.

## 0.6.8 - 2026-12-11

Schema-preserving (14 → 14). Dependency update: `composer.lock` changes, so
deploy with a fresh `composer install`, not the previous release's `vendor`.

- New **Mailbox** page (owners only): read, search, answer, forward and send
  the site owner's own email (the Hostinger mailbox the site already sends
  from) without leaving the dashboard. Folders (Inbox, Sent, Drafts, Spam,
  Trash and your own) come from the mail server with unread counts. Replies
  keep the conversation together (In-Reply-To / References), forwards can
  carry the original attachments, and every sent message is also saved to
  the Sent folder so it shows in webmail. Move to Spam or Trash, mark as read
  or unread, and delete for good from Trash.
- New-mail alerts: every dashboard page checks once a minute while its tab is
  visible (paused in the background). The Mailbox menu link shows the unread
  count, the tab title starts with it, a notice appears in the corner when
  something new arrives, and the Overview page has an Unread email tile.
  Desktop notifications are optional and only requested after a click.
- Security: email HTML is cleaned with an allowlist (symfony/html-sanitizer)
  and shown in a sandboxed frame with no scripts under its own strict
  Content-Security-Policy; pictures from the internet stay hidden until you
  choose to load them. Attachments always download (never open in the
  browser) with safe file names. Sending is limited to 30 messages an hour,
  addresses and subjects are checked so no extra mail headers can be
  added, and folder names and message numbers are checked against what the
  mail server lists. Mail is never stored in the database and message
  contents are never logged.
- Security: the dashboard now signs you out after the session lifetime
  without activity even while a tab is open in the background; the new-mail
  check does not count as activity.
- Configuration: the mailbox signs in to IMAP with the SMTP login by default
  (`MAIL_USERNAME` / `MAIL_PASSWORD`, host `imap.` + the SMTP domain, port
  993). Override with `MAILBOX_IMAP_HOST`, `MAILBOX_IMAP_PORT`,
  `MAILBOX_IMAP_USERNAME` and `MAILBOX_IMAP_PASSWORD`.
- Dependencies: adds webklex/php-imap 6.2 (pure-PHP IMAP) and
  symfony/html-sanitizer 7.4. Security updates: laravel/framework 13.46.0,
  guzzlehttp/guzzle 8.7.0, guzzlehttp/psr7 3.6.1, league/commonmark 2.10.12
  and nesbot/carbon 3.15.2, which clear 16 advisories published since 0.6.5;
  `composer audit` is clean again.
- Help Centre: new "Mailbox" article.

## 0.6.7 - 2026-12-07

Schema-preserving (14 → 14).

- Project pages, the blog, blog posts, custom pages and the privacy notice now
  end with the same footer menu as the homepage (set on the Menus page), so
  links such as "Software developer in Glasgow" appear on every page instead
  of only on the homepage. Homepage section links in it point back to the
  homepage.
- Custom pages' structured data now includes the site owner (name, job title,
  town, region, country and skills) and marks the page as being about them,
  with a breadcrumb, so search engines connect a page like "Software developer
  in Glasgow" to the person and place.

## 0.6.6 - 2026-12-07

Schema-preserving (14 → 14).

- Search Console errors on the Analytics page now say what went wrong. When
  Google refuses the search report, the message names the property, gives the
  likely fix (a property that is no longer verified, a rate limit or a Google
  outage) and ends with Google's own reason. The failure is also logged.
- Connecting Search Console now refuses a property that Google lists but has
  not verified for the account, since its data can never be read.

## 0.6.5 - 2026-12-04

Schema-preserving (14 → 14). Dependency update: `composer.lock` changes, so
deploy with a fresh `composer install`, not the previous release's `vendor`.

- Security: laravel/framework 13.40.0 → 13.45.0, with the minimum constraint
  raised to ^13.43. This fixes CVE-2026-142611 (empty array key validation
  bypass), CVE-2026-142626 (Markdown encoding bypass with cached Blade
  views), CVE-2026-142634 (mass-assignment guard bypass) and CVE-2026-142645 /
  CVE-2026-142647 (temporary signed URL expiry bypasses). `composer audit`,
  which CI runs, is clean again.

## 0.6.4 - 2026-12-04

Schema-preserving (14 → 14).

- Page numbers in the studio no longer break the layout. Lists with more than
  one page (Security activity, Pages, Blog, Projects, Testimonials, Media,
  Fonts, Inbox, Content history, Notifications, SEO monitor, GitHub projects,
  Updates) used Laravel's Tailwind pager, which the studio doesn't style: its
  arrows grew to fill the page and the page numbers had doubled outlines. They
  now use a compact pager in the studio's own style, with "Showing x–y of z",
  Prev/Next and ellipses for long runs of pages.

## 0.6.3 - 2026-12-02

Schema-preserving (14 → 14).

- Analytics now counts visits to the blog, each blog post and standalone
  pages such as /software-developer-glasgow. The routes were tagged for
  counting, but only the home and project pages were ever recorded, so blog
  and page traffic was missing from Analytics and the dashboard. Visits before
  this release can't be recovered.
- The Backups page shows free disk space in GB or TB instead of millions of MB.
- The Backups and GitHub projects pages say whether the scheduler is actually
  running, instead of always saying "once the scheduler is installed".

## 0.6.2 - 2026-12-02

Schema-preserving (14 → 14).

- The self-test no longer reports working pages as broken. It checks pages by
  calling the site from inside the admin request, and on shared hosting that
  inner request sometimes can't reach MySQL for a moment and answers HTTP 500.
  A server error or no answer is now retried up to three times; a page that is
  really broken still fails and is reported.

## 0.6.1 - 2026-12-01

Schema-preserving (14 → 14).

- The privacy notice now covers what UK GDPR expects: who the data
  controller is and how to reach them (from the site settings), the purpose
  and lawful basis for each use (consent for analytics and testimonials,
  legitimate interests for contact replies, pageview counts and security),
  who else handles data (the host, the email provider, and Google when
  analytics is allowed, including transfers outside the UK), the rights to
  object and restrict, and the right to complain to the ICO. The page's
  language follows the site setting.

## 0.6.0 - 2026-12-01

**Database schema 13 → 14** (three nullable columns on `portfolio_settings`,
additive only), so this is not installed with the dashboard's Update button:
back up the database, deploy the code, then run `php artisan migrate --force`.

- Local search: the live editor's **Search & sharing** card gains a town or
  city, region and country code. When set, the home page's `Person` schema
  gets a `PostalAddress` (town, region and country only, never a street) and
  a `homeLocation`. Country codes are stored in capitals.

## 0.5.2 - 2026-12-01

Schema-preserving (13 → 13). An SEO pass.

- `www.` now redirects (301) to the bare domain, and `/index.php` to `/`, so
  each page has one address.
- Blog posts are marked up as articles: `og:type=article` with published and
  modified times and tags, `BlogPosting` linked to the site's `Person`, a
  `BreadcrumbList`, and a word count. The " — name" suffix is dropped from
  titles that would run past 60 characters.
- Every standalone page (blog, posts, projects, pages, privacy) has a shared
  header linking to Work, Blog and Contact. Posts list up to three related
  posts (shared tags first). Project pages link to three more projects.
- The blog index description names the author and the topics. The privacy
  page has a description and canonical link.
- The `Person` schema adds a description, LinkedIn, and the skills shown on
  the site (`knowsAbout`). The sitemap's home page date follows the newest
  change to settings, sections, projects or posts.
- Project images declare their size. Optional `GOOGLE_SITE_VERIFICATION` and
  `BING_SITE_VERIFICATION` environment values add the search engines'
  ownership meta tags to every public page.

## 0.5.1 - 2026-12-01

Schema-preserving (13 → 13).

- Added a **Blog** section type on the Sections page. It shows the three
  newest published posts on the home page, each with its title linking to the
  post, date, reading time and summary, plus an **All posts** link to
  `/blog`. Typed items are ignored. The section stays off the public page
  until a post is live, and it renders the same with or without JavaScript.

## 0.5.0 - 2026-12-01

**Database schema 12 → 13** (adds the `posts` table, additive only), so this
is not installed with the dashboard's Update button: back up the database,
deploy the code, then run `php artisan migrate --force`.

- Added a blog. **Blog** in the dashboard (`/admin/blog`, the content
  permission) writes posts in the same safe Markdown as Pages, with a summary,
  tags, a featured and sharing image, search title and description, and
  noindex. Posts can be drafts, published now, back-dated, or scheduled for a
  future date. Editing a published post keeps its original date. Preview,
  duplicate, trash/restore and permanent delete work as they do for pages, and
  every save goes to Content history, which can restore posts.
- Public pages: `/blog` lists live posts newest first, ten per page, with
  dates, reading time and tags. `/blog?tag=…` filters by tag. Each post is at
  `/blog/{slug}` with `BlogPosting` structured data, and `/blog/feed.xml` is
  an RSS 2.0 feed of the 20 newest posts.
- Posts join the sitemap, dashboard search, the Self-test crawl and the
  media "in use" checks. Menus gain a **Blog** site page, shown once a post is
  live. `blog` is now a reserved page address.
- Fix: SEO monitoring no longer reports a sitemap mismatch when standalone
  pages (or posts) are published.

## 0.4.2 - 2026-11-29

Schema-preserving (12 → 12): install with the dashboard's Update button.

- The nightly dependency audit no longer raises a high-priority "Dependency
  checks need review" notice when Composer and npm aren't installed on the
  server (every command exited 127, so nothing was audited). It now records
  the run as unavailable and resolves the notice. Real failures and advisories
  still raise it. CI runs `composer audit` and `npm audit` on every change.

## 0.4.1 - 2026-11-29

Schema-preserving (12 → 12): install with the dashboard's Update button.

- First-party pageviews no longer count the site's own health, SEO and
  self-test crawls (`HamidPortfolio-Monitor`), signed-in administrators, empty
  user agents, or known crawlers, link previews and scripted clients. The user
  agent is only inspected, never stored. Counts recorded before this release
  still include those requests.

## 0.4.0 - 2026-11-26

The admin dashboard release. **Database schema 3 → 12**, so this release is
not installed with the dashboard's Update button: back up the database, deploy
the code, then run `php artisan migrate --force`. After deploying, set
`SESSION_ENCRYPT=true` and `SEO_MONITOR_ORIGIN` in the server `.env`, add a cron
job running `php artisan schedule:run` every minute, turn on two-factor sign-in,
and run the Self-test. See `SECURITY-REVIEW.md` for remaining risks.

- Added a Self-test page (`/admin/self-test`, the operations permission),
  plus `php artisan portfolio:self-test`, run every Monday at 04:30.
  - **Public site crawl**: only `SEO_MONITOR_ORIGIN`, at a pinned IP,
    without following redirects, and at most 60 addresses. It checks the
    home page, every published project and page, links and images on the
    home page, `#section` links, the privacy notice, `/up`, and that
    `styles.css` and `app.mjs` are served with the right types.
  - **SEO**: the sitemap and robots.txt, published items missing from the
    sitemap, missing title, description, canonical or viewport, and images
    without alt text.
  - **Forms**: the contact form's address and tokens, and the open
    testimonial form.
  - **Uploads**: a generated image is re-encoded, a test font is checked,
    and a PHP file named `.png` is refused, all in memory and never saved.
  - **Database**: a test write and read, rolled back.
  - **Dashboard**: search runs, every admin route has a permission, an owner
    exists, and who has two-factor on. Plus the mail transport, and every
    Health check.
  - **Report**: each result shows where, what happened, severity and what to
    do, filterable by status. Failures raise a notification that clears when
    a run passes.
  - **Not tested, and labelled as such**: JavaScript errors and phone
    layouts need a browser (`npm run test:browser`), and email delivery isn't
    tested, to avoid sending real email.

- Admin roles and permissions.
  - Five roles: Owner, Administrator (everything except users), Editor
    (content, design, media), SEO manager (content, analytics, SEO) and
    Support (inbox, testimonials).
  - Permissions are enforced on every admin route through one map in
    `App\Support\Roles`. A route missing from the map is owner-only, and a
    test fails if any admin route is unmapped.
  - The sidebar, top bar, overview links and dashboard search only show what
    each role can open.
  - Everyone keeps the overview, search, help, notifications, and their own
    two-factor and sessions. The Security page's checks, failed sign-ins and
    activity log need the security permission.
  - A Users page (owners only):
    - add someone with a one-time set-password link (stored hashed, expires
      after 48 hours, so no password is ever sent)
    - change roles
    - issue a new link
    - remove access, which signs the person out everywhere and keeps their
      name in the activity log
    - every action needs the owner's password; nobody can change themselves,
      and there's always at least one owner
  - Existing administrators become owners, and `portfolio:admin:create`
    creates owners. A Users help article is added.
- **Database schema 11 → 12** (additive: `users.role`, `setup_token_hash`,
  `setup_expires_at`; existing admins set to owner).

- Google Fonts integration on the Fonts page.
  - Search, see the specimen on Google Fonts, tick weights (400 and 700 by
    default) and normal or italic, then add the font to the library.
  - Each weight becomes a library font, selectable in the live editor and
    themes, with a sample line on the Fonts page.
  - The file is copied onto the site, so visitors never contact Google. This
    keeps their IP addresses away from Google and fits the existing
    `font-src 'self'` CSP.
  - Only `fonts.googleapis.com` and `fonts.gstatic.com` are contacted. The
    family name and weights are validated first, redirects aren't followed,
    files are capped at 2 MB, and every file passes the same checks as an
    uploaded font.
  - The licence note and specimen link are recorded, and imports are logged.
  - Without `GOOGLE_FONTS_API_KEY`, about 40 popular families are offered and
    any family can be added by its exact name. With a key, the whole
    catalogue is searchable (cached for a day).

- Live site editor upgrades:
  - **Click to edit**: clicking text in the preview opens and highlights the
    field that changes it. Clicking a section opens its settings. This can
    be switched off.
  - **Device preview**: Desktop, Tablet (768 px) and Phone (390 px).
  - **Drag and drop** sections by a handle, or use the ↑/↓ buttons, which
    work by keyboard. Display order numbers renumber themselves.
  - **Undo and redo** for the whole draft (buttons, plus Ctrl Z or Ctrl
    Shift Z outside text boxes), an "Unpublished changes" indicator, and a
    warning before leaving with unpublished changes.
  - The preview reports clicks only inside the editor's preview frame,
    only to the same origin, and highlights with inline styles so the CSP
    is unchanged. Publishing works exactly as before.
  - A new test syntax-checks the editor's inline script and `app.mjs` with
    Node.

- Added a Pages manager (`/admin/pages`) for standalone pages at
  `/your-page`, such as Services, CV or Now.
  - Each page has a title, an address, a summary, Markdown content, a search
    title and description, a featured and sharing image, and a "don't list in
    search engines" option.
  - Drafts, publishing, and scheduled publishing (a page appears at its
    "publish at" time with no job needed).
  - Admin preview of any page, with a banner. Duplicate, trash with restore,
    and permanent delete with confirmation.
  - Every save is kept in Content history and can be restored there.
  - Content is safe Markdown: raw HTML is escaped, `javascript:` links are
    dropped, images only from the media library, and links to other sites
    open in a new tab.
  - Addresses already used by the site (`/admin`, `/privacy`, `/up` and so on)
    are reserved. The public route is registered last and excludes them.
  - Pages can be added to the footer menu, or the custom header menu, from
    the page itself. Menus gain a "One of your pages" link type, and links
    disappear while a page isn't live.
  - Published pages are added to the sitemap, and appear in dashboard search
    and the Help centre.
  - Fix: media used in Markdown (`![alt](/media/5)`) now counts as in use, so
    it can't be deleted.
- **Database schema 10 → 11** (additive: a `pages` table).

- Notification centre upgrade:
  - **Seven categories**: security, site health, backups, updates, messages,
    SEO and GitHub. Health and backup notices move out of "updates".
  - **New alerts**:
    - new contact messages and testimonials waiting for review (counts
      only; they clear themselves once read or reviewed)
    - 10 or more failed sign-ins in an hour
    - two-factor sign-in turned off, from the page or the command line
    - a recovery code being used
  - **Immediate email** for high-priority alerts (opt in). The
    every-minute scheduler sends it (`platform:alerts`), so no queue worker
    is needed. Alerts are batched to at most one email every 15 minutes,
    and only new or returning problems email you, not reworded ones.
  - **Page**: category and status filters with unread counts, "Mark all
    read", readable category names, and high priorities first.
  - The Notifications help article is updated.
- **Database schema 9 → 10** (additive): `notification_preferences.instant_alerts`
  and `platform_notices.alerted_at`. The migration adds the new categories to
  existing preferences, keeping existing choices.

- Added a Help centre (`/admin/help`) with 22 articles, one for every
  dashboard page plus "Getting started" and "Searching the dashboard".
  - Each article covers what the page is for, step-by-step instructions,
    warnings and things worth knowing.
  - Articles are Markdown files in `backend/resources/help`, so they ship with
    the release they describe. Raw HTML is escaped and unsafe links dropped.
  - The help index has search. Every page's top bar has a Help button that
    opens its article, and dashboard search (Ctrl K) includes help articles.
  - A test fails if a new admin page has no help article, or if an article
    links to a page that doesn't exist.
  - No screenshots yet: the new pages haven't been deployed to capture them.

- Security review of the dashboard stack, written up in `SECURITY-REVIEW.md`.
  Fixes:
  - Symfony 7.4.23 → 7.4.24 (http-kernel, routing and mailer advisories).
  - Switched off the private disk's unused signed-URL `/storage/{path}` routes.
  - Session data is encrypted by default (`SESSION_ENCRYPT=true`), and the
    Security page reports it.
  - `Cross-Origin-Opener-Policy: same-origin` on every response.
  - Opt-in `HSTS_INCLUDE_SUBDOMAINS`.
  - The report lists the open risks and the steps to take after deploying.

- Added a Privacy page (`/admin/privacy`).
  - **Inventory** of the personal data the site holds (contact messages,
    testimonials, activity-log IP addresses, admin sessions, pageview counts,
    backups), with record counts, the oldest record and how long each is kept.
    It also notes what lives outside the database (owner notification emails,
    Google Analytics).
  - **Retention**: optionally delete contact messages after 90 days, 6
    months, 1 year or 2 years, and clear IP addresses from the activity log
    after a chosen period (entries stay). Applied daily. Both default to
    "keep", so nothing is deleted until you choose.
  - **Data requests**: look up an email address (sent by POST, so it never
    appears in URLs or logs), download everything held for it as JSON, or
    erase it permanently (password and confirmation required). The audit log
    records a one-way reference, not the address.
  - A clear note that the tools don't make the site legally compliant on
    their own.
- The public privacy notice now states the chosen contact-message retention
  and how backups affect it, and adds a "Your rights" section.
- **Database schema 8 → 9** (additive: two nullable retention columns on
  `portfolio_settings`, defaulting to keep).
- Light themes are now possible. The public stylesheet derives every colour
  from a theme's five colours instead of hard-coding about 300 light-on-dark
  values, so a theme with a light background stays readable.
  - Text, surfaces, borders, glows, overlays and shadows are CSS custom
    properties computed with `color-mix()`. A light background (WCAG
    luminance above 0.4) sets `data-scheme="light"`, which darkens the text
    ramp, lifts cards towards white and softens shadows.
  - Three light ready-made themes: Daylight, Paper and Arctic. Every
    built-in theme passes WCAG AA for body text, muted text, links and
    buttons, and a test keeps it that way.
  - The server now writes the theme on `<html>` for the home, project,
    privacy and testimonial pages, so they are themed before JavaScript
    runs. Before, the privacy and testimonial pages were always Cosmic.
  - Cosmic looks the same as before (checked by screenshot at 1440 and
    390 px). The hero planet, project thumbnails and contact orb keep their
    fixed illustration colours in every theme.
  - The testimonial form's error message and the particle field follow the
    theme too.
  - No schema change.

- Added a Themes page (`/admin/themes`). A theme is the whole look: five
  colours, body and heading fonts, content width, section spacing, card
  corners, interface motion and the particle field.
  - Eight ready-made themes: Cosmic (the original, used as "restore
    default"), Midnight blue, Emerald, Ember, Graphite, Editorial, Terminal
    and Rose.
  - Each theme can be previewed live (nothing is published), applied,
    duplicated to edit, exported as a JSON file, or imported.
  - "Save as a theme" captures the live look.
  - Applying a theme changes only the look, never content, and saves the
    previous look to Content history first, so it can be restored there.
  - Imported files are strict: only known keys are read, every value is
    validated, and uploaded fonts must exist on this site.
  - The first eight ready-made themes are dark; light ones follow in the
    colour-token change below.
  - Existing colour-only presets still work, keeping the current fonts and
    layout when applied.
- **Database schema 7 → 8** (additive: a nullable `theme_presets.settings`
  column).

- Added a Menus page (`/admin/menus`) for the header and footer.
  - The header menu stays automatic (sections marked "Show in navigation")
    until you choose "Customise", which starts from what it currently shows.
    "Go back to automatic" returns to the old behaviour.
  - Items can link to a home-page section, a project page, a site page (top
    of the page, privacy notice, testimonial form) or another website (https
    or mailto only). They can be relabelled, reordered, disabled, opened in a
    new tab, and one header item can show as a button.
  - Items pointing at a hidden section, an unpublished project or a closed
    testimonial form are left out automatically, and the admin page says why.
  - The footer menu sits beside the privacy link, which always stays.
  - Both menus render in the server HTML and in the browser. Dropdowns are
    not offered on purpose.
- **Database schema 6 → 7** (additive: a `menu_items` table). With no rows,
  menus behave exactly as before.

- Media library upgrades:
  - Drag-and-drop or choose up to 10 images at once. The page uploads them
    one per request, so a big batch never exceeds the server's request size
    limit, and shows each file's result. Labels default to the file name.
    Without JavaScript, the same form uploads them together.
  - Filters for usage (used or unused), missing alt text and type, plus
    sorting (newest, oldest, largest, label). Search treats `%` and `_`
    literally.
  - Each card has Copy URL, Download (the stored file under its original
    name), the uploader and date, and a "Missing alt text" marker.
  - Not added on purpose: video, PDF and SVG uploads (nothing on the site
    shows them, and SVG can carry scripts), captions and tags (no public use),
    and thumbnails (images are already re-encoded, typically 20–30 KB).

- Added a Social links page (`/admin/social`) for up to 20 profiles: GitHub,
  LinkedIn, X, Bluesky, Mastodon, Instagram, Facebook, YouTube, TikTok,
  Dribbble, Behance, Stack Overflow, Medium, DEV, a website, or other. Each
  link can be added, edited, relabelled, reordered, enabled or disabled, and
  shown in the header menu, the footer and/or the contact section. Addresses
  must be HTTPS without credentials and must match the platform's own domain
  (for example `linkedin.com`), apart from Mastodon, website and other.
- Links render in the server HTML (header and footer) and in the browser
  (header, footer and contact buttons) with `rel="me noopener noreferrer"`.
  Disabled links are never sent to the browser. Enabled links feed the
  Person `sameAs` list for search engines.
- The live editor's LinkedIn field is replaced by a link to Social links. The
  GitHub profile URL stays there for project repository links.
- **Database schema 5 → 6** (additive: a `social_links` table). The migration
  seeds it from the existing GitHub and LinkedIn URLs, so the site keeps
  showing the same links after the upgrade.

- Added a Health page (`/admin/health`) showing healthy, warning or critical
  for each check.
  - Server checks run on every page view: database connection and speed,
    unapplied migrations, PHP version and extensions, errors logged in the last
    24 hours, writable storage, disk space, cache, scheduler (a once-a-minute
    heartbeat shows whether the cron job is installed), queue backlog and failed
    jobs, and the age of the newest verified backup.
  - Public-site checks run hourly or on demand: HTTP status and response time
    for the home page, privacy notice, sitemap, robots.txt, `/up` and up to five
    project pages; HTTPS certificate validity and days to expiry; security
    headers; and whether the live site serves this installation's version.
    They only request `SEO_MONITOR_ORIGIN`, at a pinned public IP, without
    following redirects.
  - Critical results raise a notification that clears when the check passes.
    `php artisan portfolio:health:check` runs everything from the shell.
- Fixed a search test that wrote real backup files into local storage.

- Added a Testimonials manager (`/admin/testimonials`): a review queue
  (waiting, approved, rejected) with approve, reject, edit, feature, order and
  delete, plus adding testimonials received elsewhere. Only approved
  testimonials are published. They appear automatically, featured first, in
  any visible section of type Testimonials, before that section's hand-written
  items. The sidebar shows how many are waiting, and search finds them.
- Added a shareable client form at `/testimonials/new`, closed by default
  and opened from the Testimonials page. It asks for consent and keeps the
  email private (stored only to confirm the testimonial is genuine). It is
  protected like the contact form: a timed single-use token, a honeypot, a
  limit of 3 posts per 10 minutes per IP and 2 per day per email. The page is
  `noindex`. Rejected submissions are deleted after 90 days, and the privacy
  notice now covers testimonials.
- **Database schema 4 → 5** (additive: a `testimonials` table and a
  `portfolio_settings.testimonial_submissions_open` flag defaulting to off).
  Deploy it as a reviewed migration, like schema 4.

- Added dashboard-wide search. Press Ctrl K (⌘ K) on any admin page, or use
  the new search button, for instant results grouped by type: dashboard pages
  (matched on everyday words such as "2fa" or "colours"), projects, sections,
  site settings, skills, media, fonts and contact messages. Each result opens
  the place where that item is edited. `/admin/search` shows full results with
  a type filter. Wildcards are matched literally, results are rendered as text
  only, and search has its own rate limit (120 a minute) so typing never uses
  up the limit shared by other admin actions.

- Added a Backups page (`/admin/backups`). Each backup is one ZIP in private
  storage with every database table's rows (except sessions, cache and jobs)
  and every uploaded image and font, plus a manifest of row counts and SHA-256
  checksums. Every backup is verified by reading it back, and can be checked
  again later. Backups run daily (`BACKUP_SCHEDULE`, default 03:15 UTC) and on
  demand. The newest `BACKUP_KEEP` (default 14) are kept, and the newest
  verified backup is never pruned or deleted. Downloading or deleting needs the
  password. Failures raise a notification and are written to the activity log.
- Restore runs from the server shell only:
  `php artisan portfolio:backup:restore <file>`. It writes and verifies a
  safety backup first, enables maintenance mode, restores the database in one
  transaction that rolls back on error, then swaps in the uploaded files. It
  refuses a backup from a different schema version or one with unsafe paths.
  `php artisan portfolio:backup:create` creates one from the shell.
  Backups do not include `.env`. Keep `APP_KEY`, which encrypted columns need.

- Added a Security page (`/admin/security`): read-only protection checks
  (debug mode, environment, HTTPS, session cookie flags, lifetime, throttling,
  headers, two-factor status, admin count), failed sign-in counts and sources,
  your signed-in sessions with password-confirmed "sign out other sessions",
  and a filterable, paginated activity log.
- Added optional two-factor sign-in (TOTP, works with any authenticator app):
  QR or manual-key setup confirmed with a code, 8 single-use recovery codes,
  replay protection, a 5-minute challenge window, throttled attempts, and
  disabling requires the password plus a current code. The secret and recovery
  codes are encrypted at rest. Lockout recovery from the server shell:
  `php artisan portfolio:two-factor:reset <email>`.
- Overview: "Review SEO" now opens SEO monitoring, and repeated actions in
  Recent changes are grouped (for example "Media Updated × 8").
- New dependency: `bacon/bacon-qr-code` (server-side QR rendering, so the
  secret is never sent to a third party).
- **Database schema 3 → 4** (additive, nullable `users` columns). The one-click
  updater refuses schema-changing releases by design, so this release must be
  deployed as a reviewed migration: back up the database, deploy the code, then
  `php artisan migrate:status` and `php artisan migrate --force`. Package it
  with `python scripts/package-release.py <dir> mysql <min> <max> 3`.
- Release scripts no longer hard-code the schema: `package-release.py` and
  `verify-release.mjs` read `platform.schema_version` from
  `backend/config/platform.php`, and packaging takes an optional previous schema
  for migration releases.

## 0.3.2 - 2026-11-23

- Project cards on the home page now link straight to each project page, with
  a "View project" button and a secondary "Quick look" dialog; card numbers past
  nine read 10, 11 instead of 010.
- Search Console token refresh failures now report Google's reason (expired or
  revoked authorization, or a rejected OAuth client), log the OAuth error code
  without token material, and offer a one-click Reconnect for the stored property.
- Database schema is unchanged.

## 0.2.0-dev (unreleased)

- Added explicit public-source/verified-demo publication controls and private
  source labels across cards, dialogs, detail pages and editor preview.
- Added reusable effective test-database verification, fresh/two-baseline
  upgrade preservation tests and reverified isolated SQL/upload restoration.
- Extended axe and public Chromium/Firefox/WebKit coverage; corrected visible
  accessible names and Firefox 200%-scaled body overflow.
- Corrected actual CI failures: PHP 8.3-compatible Composer resolution and
  strict GitHub metadata comparison independent of MySQL JSON object order.
- Corrected a cross-platform WebKit Tab-traversal test assumption while retaining
  first-focus-target and skip-link keyboard activation assertions.
- Increased queue visibility defaults above monitor runtime limits; added
  operational timing and optional OAuth failure/disconnect regressions.
- Final local source verification: 150 PHPUnit tests/934 assertions, one
  GD-absence-only skip; 11 browser cases passed; dependency audits/build pass.
  Actual matrix and remaining owner gates:
  [final release readiness](docs/qa/FINAL-RELEASE-READINESS.md).

### Earlier development-stage evidence

- Integrated CMS hardening, managed fonts/media, project SEO and live preview.
- Trusted release review, public GitHub draft discovery and technical SEO monitoring.
- Added an isolated MySQL CI workflow and regression checks for first-party analytics versus optional Search Console data.
- Fresh local verification passed 136 PHPUnit tests (798 assertions; one GD-absence-only skip), six Edge browser tests, Composer/npm audits, the production build and PHP formatting.

This development version is not a signed production release. Deployment remains
disabled pending required branch protections, hosting, production integrations
and intended-host restore/rollback procedures. Corrected-source CI has genuinely
passed PHP 8.3/8.5 on MySQL 8.4.13 and all 11 browser cases; this supports staging
preparation, not merge or production deployment.
