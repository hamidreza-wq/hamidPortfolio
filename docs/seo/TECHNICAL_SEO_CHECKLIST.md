# Technical SEO checklist — hamidbayat.co.uk

Legend: ✅ passes (with evidence) · 🔧 fixed in this phase (needs deploying) ·
⚠️ open / manual · ➖ not applicable.
"Live" = checked on https://hamidbayat.co.uk on 13 Dec 2026 before changes.
"Test" = covered by `backend/tests/Feature/SeoRegressionTest.php`.

## Crawling and indexing

| Check | State | Evidence |
|---|---|---|
| robots.txt valid, points to sitemap | ✅ | Live: `Allow: /`, `Disallow: /admin`, `/preview`, `Sitemap:` line. Test: `test_private_areas_are_never_indexable`. |
| robots.txt also disallows `/testimonials/new` | 🔧 | Form page, already `noindex`. |
| sitemap.xml valid XML, sitemaps.org namespace | ✅ | Live: 21 URLs. Test: `test_sitemap_lists_only_public_indexable_pages_that_answer_200`. |
| Sitemap contains every indexable page | 🔧 | `/privacy` was missing (linked from every footer). Now listed. |
| Sitemap excludes drafts, noindex, admin, preview | ✅ | Test (draft page, noindex page, override noindex). |
| Every sitemap URL answers 200 with `index, follow` | ✅ | Live: all 21 = 200. Test asserts the same. |
| HTTP → HTTPS | ✅ | Live: `http://hamidbayat.co.uk/` → 301 `https://hamidbayat.co.uk/`. |
| www → apex | ✅ | Live: `https://www.` → 301 apex. |
| `http://www.` redirect chain | ⚠️ | Live: 2 hops (`http://www` → `https://www` → apex). The first hop is Hostinger's edge, before the app. Harmless (Google follows up to 10), only reachable by typing it. Fix only possible in hPanel/CDN. |
| `/index.php` and trailing slashes → canonical | ✅ | Live: 301 to clean URL. |
| Unknown URLs → 404 | ✅ | Live: `/nope`, `/projects/nope` = 404. |
| Redirect loops/chains in app redirects | 🔧 | New redirect manager refuses self-redirects, chains and live-page sources. Test. |
| Admin, login, preview never indexed | 🔧 | Live: `/admin/login` had no robots meta or header. Now `X-Robots-Tag: noindex, nofollow` on all `/admin*` and `/preview`. Test. |
| Blog tag filter pages | 🔧 | Were indexable with their own canonical (thin near-duplicates). Now `noindex, follow`. Test. |
| JavaScript-rendered content | ✅ | Home page content is rendered server-side into the HTML (`PortfolioRenderer`); h1, sections and project links present without JS (live crawl). |
| Pagination | ✅ | `/blog?page=N` has own canonical; pages > 1 now `noindex, follow`. Only 6 posts exist (1 page). |
| Orphan pages | ✅ | All sitemap pages are linked from the home page, footer menu, blog index or "More projects/posts". |

## Canonicals and duplicates

| Check | State | Evidence |
|---|---|---|
| Every page has a self-referencing canonical | ✅ | Live crawl: all 21 + `/privacy`. Test. |
| Query strings (`?utm=`) don't create duplicates | ✅ | Live: `/?utm=1` canonical = `/`. |
| Unique titles | ✅ | Live: 22 unique. Test. |
| Unique descriptions | ✅ | Live: unique. Test. |

## On-page

| Check | State | Evidence |
|---|---|---|
| One h1 per page | ✅ | Live: all pages exactly one. Test. |
| Title length ≤ 60 | ⚠️ | Live: 4 over — Lumina (72), November AI models post (69), Laravel Rust/Go post (62), Interprēt (61). Content edit: SEO → Pages. |
| Description ≤ 160 | ⚠️ | Live: 10 descriptions 161–198 chars (8 projects, 2 posts) (Google truncates; not an error). Editable in bulk. |
| Blog index title/description | 🔧 | Was generic. Now "Blog — Hamid Reza Bayat, Software Developer" + description naming location and the top topics. |
| Home h1 keyword relevance | ⚠️ | "A universe of useful ideas." (brand line). Title already carries "Software Developer in Glasgow". Optional content decision — see audit report. |
| Open Graph + Twitter cards | 🔧 | Missing on `/privacy`; present elsewhere. |
| Image alt text | ✅ | Live: every `<img>` has descriptive alt. New bulk editor: SEO → Image alt text. |
| Breadcrumbs (visible + schema) | 🔧 | Posts/pages already; project pages now have BreadcrumbList linked from WebPage, and a labelled breadcrumb nav. |

## Structured data

| Check | State | Evidence |
|---|---|---|
| Home: WebSite + Person + ProfilePage graph | ✅ | Live. |
| Projects: CreativeWork connected to Person/WebSite | 🔧 | Was a standalone CreativeWork. Now `@graph` WebSite, Person, WebPage, CreativeWork, BreadcrumbList with `@id` links. |
| Blog index: Blog linked to Person | 🔧 | Now with author/publisher `@id`, BreadcrumbList. |
| Privacy: WebPage | 🔧 | New. |
| No invented data (reviews, ratings, address, awards) | ✅ | Person address = locality/region/country only (Glasgow, Scotland, GB). No Review/AggregateRating. ProfessionalService **not** used (no business entity, office or opening hours to describe truthfully). |
| JSON-LD valid, required properties | ✅ | Test parses every block; audit checks required properties per type. Manual: Rich Results Test after deploy (⚠️). |

## Performance (see `SEO_AUDIT_REPORT.md` for numbers)

| Check | State | Evidence |
|---|---|---|
| Image caching | 🔧 | Was `max-age=0, must-revalidate`. Now fingerprinted `?v=` URLs with `max-age=31536000, immutable`. CDN verified to treat different `?v=` as different objects. |
| Modern image formats | 🔧 | WebP copies (made on first request, kept only if smaller) served via `<picture>` on project, post, page and blog pages. Social previews keep PNG. |
| Image dimensions (CLS) | 🔧 | Post/page/blog/gallery images now carry width/height. |
| LCP image priority | 🔧 | Featured images `fetchpriority="high"`, others `loading="lazy"`, `decoding="async"`. |
| CSS/JS caching | 🔧 | `/styles.css?v=…`, `/app.mjs?v=…` cached a year when fingerprinted. |
| HTML caching | ➖ | `private, no-store` is required: pages carry a CSRF token for the contact form. Also blocks bfcache (Lighthouse note). |
| Third-party scripts | ✅ | Only Google Analytics, loaded after consent. |
| Core Web Vitals (field) | ⚠️ | Not measurable here: CDN refuses automated Chrome; PSI API quota exhausted. Manual PSI run required. |

## Mobile

| Check | State | Evidence |
|---|---|---|
| Viewport meta | ✅ | All templates. |
| Lighthouse mobile SEO/accessibility | ✅ | Local lab run: 100/100 (see audit report). |

## Monitoring

| Check | State | Evidence |
|---|---|---|
| Automated SEO regression tests | 🔧 | `SeoRegressionTest` (9 tests) + existing `ContentSeoTest`, `BlogTest`, `PlatformIntegrationTest`. |
| Dashboard audit + export | 🔧 | SEO → Pages & audit; Markdown/CSV export. |
| Nightly live scan | ✅ | Existing SEO monitoring (now also expects `/privacy` in the sitemap). |
| Search Console | ⚠️ | Verified (per notes); sitemap resubmission and URL inspection are manual after deploy. |
