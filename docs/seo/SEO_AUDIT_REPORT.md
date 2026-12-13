# SEO audit report — hamidbayat.co.uk

Phase 14 · 13 December 2026 · Status: **CONDITIONALLY READY** (see the end).

Companion documents: `SEO_REMEDIATION_LOG.md` (every change),
`TECHNICAL_SEO_CHECKLIST.md`, `KEYWORD_RESEARCH.md`,
`GOOGLE_SEARCH_CONSOLE_SETUP.md`, `SEO_MONITORING_GUIDE.md`.

## How this audit was done

1. **Live crawl** of https://hamidbayat.co.uk (before any change): robots.txt,
   sitemap.xml, all 21 sitemap URLs plus `/privacy`, `/testimonials/new` and
   `/admin/login`; titles, descriptions, canonicals, robots, headings, Open
   Graph/Twitter, JSON-LD, images, and every internal link (38 unique, all
   checked for status). Redirect behaviour for http/https/www/index.php/
   trailing slashes; response headers.
2. **Code review** of the Laravel app's SEO paths (`PortfolioSeo`, public
   controllers, templates, sitemap/robots, media serving, live-site monitor).
3. **Keyword data** from OpenSEO (DataForSEO/Google Ads, UK) — real numbers,
   see `KEYWORD_RESEARCH.md`.
4. **Lighthouse 13.8** in Microsoft Edge, local copy of the app, before and
   after the changes. Production could not be tested (see "Performance").
5. **Automated tests**: new `SeoRegressionTest` plus the existing suite.

Not done, and not claimed: Google indexing status, rankings, clicks,
impressions or real-user Core Web Vitals. Search Console wasn't reachable
from the tools available in this phase.

## Original findings (live site, before changes)

What was already good (and stays good):

- Every page had a unique title and description, a self-referencing
  canonical, exactly one h1, `index, follow`, Open Graph and Twitter tags (except
  `/privacy`), descriptive image alt text, and valid JSON-LD.
- robots.txt and sitemap valid; sitemap listed only published pages (21).
- HTTP→HTTPS, www→apex, `/index.php` and trailing-slash redirects all 301 to
  one canonical URL; unknown URLs 404.
- Home page content is server-rendered (not JavaScript-only).
- All 38 internal links answered 200. No broken links.

Problems found, by priority:

| # | Priority | Finding |
|---|---|---|
| F1 | High | Dashboard and sign-in pages had no `noindex` (robots.txt `Disallow` alone can still let a linked URL appear in results). |
| F2 | Medium | Library images served with `max-age=0, must-revalidate`, PNG only. Covers are 160–256 KB; WebP is 85–88 % smaller (measured: media 30 162 KB → 24 KB; media 18 256 KB → 28 KB; portrait JPEG 103 KB → 34 KB). The home page loads 13 covers. |
| F3 | Medium | `/privacy`: hard-coded `index,follow` (ignored the indexing switch/maintenance mode), no Open Graph/Twitter/JSON-LD, not in the sitemap. |
| F4 | Medium | Blog tag pages (`/blog?tag=…`) indexable with their own canonicals: thin near-duplicates. |
| F5 | Medium | No SEO management for home/blog/privacy metadata, no bulk editing, no alt-text overview, no redirects, no audit export. |
| F6 | Low | Blog index title/description generic ("…on Security, Windows, Microsoft and Fortinet"). |
| F7 | Low | Project JSON-LD was a standalone CreativeWork, not linked to the Person/WebSite. |
| F8 | Low | Post/page/blog-card images had no width/height; no LCP priority hints. |
| F9 | Low | CSS/JS cached 5 minutes only. |
| F10 | Low | 4 titles over 60 characters, 10 descriptions over 160 (truncation only). |
| F11 | Info | `http://www.` takes 2 redirect hops (Hostinger edge, before the app). |
| F12 | Info | Home h1 "A universe of useful ideas." has no role/location words (the title does). |
| F13 | Info | Hostinger's CDN answers 403 to automated Chrome, so Lighthouse CLI can't test production; PSI's free API quota was exhausted. |

## Fixed in this phase (code; not yet deployed)

F1, F2, F3, F4, F5, F6, F7, F8, F9 — details and files in
`SEO_REMEDIATION_LOG.md`. In short: noindex header on private areas; full
metadata/schema for `/privacy` and in the sitemap; tag pages noindex,follow;
better blog index metadata; linked project schema graph; fingerprinted images,
CSS and JS cached for a year; WebP copies via `<picture>` (project, post, page,
blog and home project cards); width/height and `fetchpriority` on images; a
new **SEO** dashboard section with audit, bulk editing, previews, alt text,
redirects, sitemap/robots view and export.

## Remaining issues

| # | Owner action | Why it's not done in code |
|---|---|---|
| R1 | Optional: make the home h1 carry the role, e.g. keep the brand line as a visual heading and add the name/role as h1 ("Hamid Reza Bayat — software developer in Glasgow"), in the live editor. | Brand/design copy; your call. The title already targets the phrase. |
| R2 | Shorten 4 titles / 10 descriptions in Dashboard → SEO (they're flagged). | Content wording. |
| R3 | Deploy (schema 14 → 15, manual SSH release with migrations). | Needs your go-ahead. |
| R4 | After deploy: run PageSpeed Insights (mobile + desktop) and record real numbers; Rich Results Test on `/`, a project, a post. | External tools; CDN blocks automated testing from here. |
| R5 | Search Console: resubmit sitemap, inspect key URLs (steps in `GOOGLE_SEARCH_CONSOLE_SETUP.md`). | Needs your Google account. |
| R6 | If PSI also gets 403: allow it in hPanel CDN/security settings. | Hosting panel. |
| R7 | `http://www.` 2-hop redirect: optional hPanel setting. | Before the app. |
| R8 | Content (from keyword research): a Laravel subsection on the Glasgow page linking the Laravel projects; link the Glasgow page from the home page body. | Content, must stay factual. |
| R9 | Google Business Profile: only if you want to appear in Maps. It needs a real address or a service-area business set-up with the address hidden; no address is invented here. | Requires your decision and Google verification. |

## Performance and Core Web Vitals

**Production (hamidbayat.co.uk): not measured.** Lighthouse CLI got HTTP 403
from Hostinger's CDN (headless and visible Edge alike; plain HTTP clients get
200, so it's browser-automation detection, not a user-agent rule). It wasn't
bypassed. The PageSpeed Insights API returned "quota exceeded". Real-user Core
Web Vitals need PSI or Search Console (R4).

**Local lab runs** (same code, local PHP dev server without compression or CDN,
seeded demo content; Lighthouse 13.8, Edge). Useful for comparing before and
after the code changes, not as production numbers:

| Page | Form | Perf before → after | Accessibility | Best practices | SEO | FCP | LCP | TBT | CLS |
|---|---|---|---|---|---|---|---|---|---|
| Home | Desktop | 93 → **96** | 100 | 100 | 100 | 1.0 → 0.8 s | 1.4 → **1.2 s** | 0 ms | 0 |
| Home | Mobile | — (run failed: NO_NAVSTART) → **95** | 100 | 100 | 100 | 1.7 s | **2.5 s** | 100 ms | 0 |
| Project | Desktop | 99 → 98 | 100 | 100 | 100 | 0.8 s | 0.8 s | 0 ms | 0 |
| Project | Mobile | 99 → 99 | 100 | 100 | 100 | 1.7 → 1.6 s | 1.7 → 1.6 s | 0 ms | 0 |
| Privacy | Desktop / Mobile | (after only) 99 / 99 | 100 | 100 | 100 | 0.8 / 1.6 s | 0.8 / 1.6 s | 0 ms | 0 |

Against Google's thresholds: LCP ≤ 2.5 s (home mobile is exactly at the line
in the lab, everything else well under), CLS ≤ 0.1 (0 everywhere), TBT ≤ 200
ms as the lab proxy for INP (0–100 ms). INP itself can only come from real
visitors.

Remaining lab suggestions (small): render-blocking stylesheet (~0.3 s),
unminified CSS/JS (≈ 14 KiB), unused CSS on inner pages, and bfcache blocked by
`Cache-Control: no-store` (needed for the CSRF token in the contact form).

## Sitemap and indexing readiness

- Sitemap: valid, only public indexable pages, each answers 200 with
  `index, follow` (tested). After deploy it gains `/privacy` (22 URLs today).
- robots.txt: allows the site, blocks `/admin`, `/preview`,
  `/testimonials/new`, points to the sitemap.
- Private areas: `noindex, nofollow` header (tested).
- Canonicals: self-referencing on every page; query strings don't duplicate.
- Status: **ready**, pending deploy and resubmission (R3, R5).

## Structured data validation

- Types used: WebSite, Person (name, job title, Glasgow/Scotland/GB locality
  only, sameAs profiles, skills), ProfilePage (home), WebPage (pages, privacy,
  projects), CreativeWork (projects), Blog, BlogPosting, BreadcrumbList.
- Not used on purpose: ProfessionalService/LocalBusiness (no business address
  or hours to state truthfully), Review/AggregateRating (none exist).
- Validation: every JSON-LD block parsed and checked for required properties
  and consistent `@id`s by the test suite and the dashboard audit; 0 problems.
  Google's Rich Results Test has **not** been run on the new markup yet (R4).

## Search Console connection status

Per project notes: domain property `sc-domain:hamidbayat.co.uk` verified by DNS
TXT (re-verified 7 Dec 2026), connected read-only in the dashboard, sitemap
submitted 1 Dec 2026. Not re-checked in this phase; no indexing or performance
figures are reported here.

## Test evidence

- `SeoRegressionTest`: 9 tests, 292 assertions, all pass — unique titles and
  descriptions, one h1, self canonicals, no accidental noindex, sitemap
  validity and contents, 200 for every sitemap URL, valid JSON-LD, no broken
  internal links, alt text, private-area noindex, tag-page noindex, redirect
  safety (no loops, chains, live-page or dashboard sources, no
  `javascript:`/`//` targets), dashboard input safety (script tags and foreign
  canonicals refused, output escaped), bulk edit, alt-text edit, export,
  permissions, image caching, WebP and image dimensions.
- Full suite: 349 passed, 20 skipped (environment-dependent, e.g. PHP sodium), 8
  failed — the 8 `DeploymentTest` cases that always fail on this Windows PC
  with `ErrorException` and pass on Linux CI (known, unrelated).
- Manual check in the local dashboard: SEO pages render, live Google preview
  updates as you type, no console errors; home project cards render with the
  WebP copy and unchanged layout.

## Final status: CONDITIONALLY READY

The technical foundations are fixed and tested in code: unique metadata,
valid sitemap and robots.txt, correct canonicals, no accidental noindex,
valid structured data, internal links intact, alt text present, and a working
SEO dashboard. It is **not** "SEO READY" because:

1. the changes aren't deployed yet (R3);
2. production performance and Core Web Vitals haven't been measured (R4/R6);
3. Rich Results Test and Search Console steps are manual (R4/R5).

No ranking or traffic improvement is promised or implied.
