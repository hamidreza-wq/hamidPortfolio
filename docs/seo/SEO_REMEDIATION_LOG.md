# SEO remediation log

Phase 14, 13 December 2026. Branch `security/audit-2026-12-13` (on top of the
uncommitted 0.6.11 security work). **Not committed or deployed yet.** Schema
14 → 15 (two new tables), so it must be deployed with migrations (manual SSH
release, like 0.6.0).

Each entry: what was found → what changed → how it's verified.

| # | Finding (before) | Change | Files | Verified by |
|---|---|---|---|---|
| 1 | `/admin/login` and other dashboard pages sent no `noindex` (only robots.txt `Disallow`, which doesn't stop indexing of linked URLs). | `X-Robots-Tag: noindex, nofollow` on every `/admin*` and `/preview` response. robots.txt also disallows `/testimonials/new`. | `app/Http/Middleware/SecurityHeaders.php`, `ProjectDetailController::robots` | `SeoRegressionTest::test_private_areas_are_never_indexable` |
| 2 | `/privacy` hard-coded `index,follow` (ignored the site-wide indexing switch and maintenance mode), had no Open Graph/Twitter tags or JSON-LD, and was missing from the sitemap. | Rendered by `PublicPageController::privacy()` with the shared SEO partial, WebPage + BreadcrumbList schema, listed in the sitemap, counted as a page view like other pages. | `PublicPageController.php`, `portfolio/privacy.blade.php`, `routes/web.php`, `sitemap.blade.php`, `RecordPageView.php` | Audit test (all pages), sitemap test |
| 3 | Blog index title "Blog — Hamid Reza Bayat"; description assembled from tags ("…on Security, Windows, Microsoft and Fortinet"). Blog schema not linked to the Person. | Title "Blog — Hamid Reza Bayat, Software Developer"; description names the location and the most-used tags of recent posts. `@graph` with WebSite, Person, Blog (author/publisher `@id`), BreadcrumbList. | `PublicBlogController::index` | `BlogTest`, audit test |
| 4 | Tag-filter pages (`/blog?tag=…`) and page 2+ were indexable with their own canonicals: thin near-duplicates of `/blog`. | `noindex, follow` (links still crawled). | `PublicBlogController::index` | `test_blog_tag_and_later_pages_are_followed_but_not_indexed` |
| 5 | Project pages: standalone `CreativeWork`, not connected to the site's Person/WebSite entities. | `@graph`: WebSite, Person, WebPage (mainEntity → project, breadcrumb), CreativeWork (author `@id` = Person when the author is the owner), BreadcrumbList. Visible "← All projects" link wrapped in a breadcrumb `nav`. | `PortfolioSeo::metadata`, `project.blade.php` | `ContentSeoTest` (updated), audit test validates schema |
| 6 | Library images served with `Cache-Control: max-age=0, must-revalidate`: every view revalidated or re-downloaded (cover PNGs ≈ 166 KB). | Image URLs carry a file fingerprint (`/media/30?v=…`); that URL is cached for a year (`immutable`). Bare `/media/{id}` (Markdown bodies) cached 5 minutes. Hostinger CDN checked: different `?v=` values are separate objects. | `MediaAsset::publicUrl/version`, `MediaController::show` | `test_images_are_cacheable_sized_and_offered_as_webp`, `AssetManagementTest` |
| 7 | No modern image format. | WebP copy made on first request (GD, quality 82), kept only if ≥ 5 % smaller, stored under `storage/app/public/derived/media-{id}/`, removed when the image is replaced or deleted. Served through `<picture><source type="image/webp">` on project, post, page and blog pages. og:image stays PNG/JPEG for social networks. | `MediaLibrary::webpPath`, `portfolio/partials/picture.blade.php` | Same test (WebP content type) |
| 8 | Post and page featured images and blog-card images had no width/height (layout shift risk); no LCP priority hints. | One `picture` partial: width/height, `fetchpriority="high"` on the main image, `loading="lazy"` + `decoding="async"` on the rest. | `picture.blade.php`, `project/post/page/blog.blade.php` | Same test |
| 9 | `/styles.css` and `/app.mjs` cached only 5 minutes. | Fingerprinted `?v=` addresses in every template; a matching fingerprint is cached for a year. | `App\Support\PublicAsset`, `PublicPortfolioController` | Same test (`/styles.css?v=` present) |
| 10 | No way to edit SEO for the home page, blog index or privacy page apart from the site-wide settings; no bulk editing; no alt-text overview; no redirects; no sitemap/robots view; no audit export. | New **SEO** section in the dashboard (see below). | `Admin/SeoController.php`, `views/admin/seo/*`, `routes/web.php`, `Roles.php`, `HelpCentre.php`, `resources/help/seo-manager.md` | `test_dashboard_overrides_*`, `test_bulk_edit_*`, `test_alt_text_report_export_and_permissions`, `test_redirects_*` |
| 11 | The nightly live-site scan's sitemap comparison didn't know about `/privacy` or SEO overrides. | Expects `/privacy` and leaves out overridden no-index/canonical paths. | `SeoMonitor.php` | `PlatformIntegrationTest` (fixture updated) |

## The SEO dashboard (Dashboard → SEO)

- **Pages & audit**: every public page with title, description, findings,
  index/sitemap state; search and filters; bulk edit of titles and
  descriptions; re-run; export Markdown/CSV.
- **Per-page settings**: search title/description, sharing title/description/
  image, canonical (same-origin only), noindex; live Google snippet and social
  card previews; findings; the page's JSON-LD (read-only, generated from
  content) with a Rich Results Test link.
- **Image alt text**: all library images, missing first, bulk save.
- **Redirects**: 301/302/410; applied only to addresses that would be 404, so
  they can never hide a live page; refuses loops, chains, dashboard/system
  paths, `javascript:` and protocol-relative targets; counts uses.
- **Sitemap, robots & Google**: sitemap URLs, robots.txt, Search Console
  connection state, verification-tag state, links to Google's tools.

Security of the fields: plain text only (angle brackets and control characters
refused, whitespace normalised), escaped on output, canonical restricted to the
site's own origin, CSV export neutralises formula-leading cells, every change
written to the audit log. Permission: `content` (Owner, Administrator, Editor,
SEO manager).

Storage: `seo_overrides` (per-path settings for pages without their own SEO
fields, plus sharing/canonical/noindex for any page) and `seo_redirects`.
Projects, posts and pages keep their title/description in their own
`seo_title`/`seo_description` columns, so their editors and the SEO page show
the same values.

## Not changed (on purpose)

- **Home page h1** ("A universe of useful ideas."): design/brand copy edited in
  the live editor. The page title and description already target "software
  developer in Glasgow". See recommendation R1 in the audit report.
- **Structured data editing**: generated from real content only, so it can't
  drift from what visitors see; no free-form JSON-LD field (that would allow
  invented claims and script injection).
- **ProfessionalService / LocalBusiness schema**: no business address, opening
  hours or registered business to describe; Person with locality is accurate.
- **HTML caching**: stays `private, no-store` (CSRF token in the contact form).
- **Content lengths** over the guideline (4 titles, 10 descriptions): content
  decisions for the owner; the dashboard flags them.

## Test evidence

```
php artisan test --filter=SeoRegressionTest      → 9 passed (292 assertions)
php artisan test --filter='SeoRegressionTest|ContentSeoTest|BlogTest|PageManagerTest' → 57 passed
php artisan test (full suite)                    → 349 passed, 20 skipped, 8 failed (the known Windows-only DeploymentTest cases)
```
