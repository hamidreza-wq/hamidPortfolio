# Google Search Console — setup and checks

Status on 13 December 2026 (from project notes, not re-verified in this phase):

- The domain property `sc-domain:hamidbayat.co.uk` is verified with a DNS TXT
  record (`google-site-verification=…`) on `@` in Hostinger DNS, next to the
  SPF record. **Don't delete that TXT record**: on 7 December it went missing
  and access was lost until it was re-added.
- The site's own dashboard is connected to that property (Analytics page).
- The sitemap was submitted on 1 December 2026.
- Search Console was **not** connected to the external research tool used for
  keyword research, so no indexing or performance data appears in this
  phase's reports. Nothing in them claims a page is indexed.

## 1. Check verification (2 minutes)

1. Open <https://search.google.com/search-console> signed in with the Google
   account that owns the property.
2. The property picker should list **hamidbayat.co.uk** (domain property).
   If it says "no access", go to step 2.
3. Settings → Ownership verification should show "Verified owner" with
   "DNS record".

## 2. If verification is lost

1. In Search Console, Add property → **Domain** → `hamidbayat.co.uk`.
2. Copy the TXT value Google shows.
3. hPanel → Domains → hamidbayat.co.uk → DNS / Nameservers → Add record:
   type **TXT**, name **@**, value = the copied text, TTL default. Keep the
   existing SPF TXT record.
4. Wait a few minutes (up to an hour), then press **Verify**.

Backup method (if DNS can't be changed): set
`GOOGLE_SITE_VERIFICATION=<content value>` in the server `.env`; the site then
prints `<meta name="google-site-verification">` on every page. Use the
**URL-prefix** property `https://hamidbayat.co.uk/` with the "HTML tag" method.
Bing: `BING_SITE_VERIFICATION` does the same for Bing Webmaster Tools.

## 3. Submit the sitemap (after deploying this release)

1. Search Console → Indexing → **Sitemaps**.
2. Enter `sitemap.xml` (full URL `https://hamidbayat.co.uk/sitemap.xml`) →
   Submit. Resubmitting is fine; it just asks Google to re-read it.
3. Expected: status "Success" and "Discovered pages" equal to the number of
   URLs in the dashboard (SEO → Sitemap, robots & Google). This release adds
   `/privacy`, so the count goes up by one.

## 4. Inspect important URLs

Use the search bar at the top ("Inspect any URL") for:

- `https://hamidbayat.co.uk/`
- `https://hamidbayat.co.uk/software-developer-glasgow`
- `https://hamidbayat.co.uk/blog`
- one project page and the newest blog post.

For each, check:

| Field | Expected |
|---|---|
| URL is on Google / not on Google | Record what it says. Only this counts as evidence of indexing. |
| Crawl allowed? | Yes |
| Indexing allowed? | Yes |
| User-declared canonical | the same URL |
| Google-selected canonical | the same URL (if different, note it in the remediation log) |
| Page fetch | Successful |

Press **Test live URL** to confirm the live page after deployment, then
**Request indexing** for pages that changed (limit: a handful a day).

## 5. Reports to check monthly

- **Indexing → Pages**: "Not indexed" reasons. Expected and fine:
  "Excluded by 'noindex' tag" for `/blog?tag=…` pages and `/testimonials/new`;
  "Blocked by robots.txt" for `/admin…`. Anything else: investigate.
- **Experience → Core Web Vitals**: needs enough Chrome visitors; a small site
  may show "Not enough usage data". Then use PageSpeed Insights lab data.
- **Enhancements → Breadcrumbs / Profile page**: structured-data errors.
- **Performance**: queries and pages. Track "software developer glasgow" and
  the Laravel terms from `KEYWORD_RESEARCH.md`.

## 6. Optional: connect Search Console to other tools

- The site dashboard: Analytics → "Connect Google Search Console" (read-only
  scope; already done).
- OpenSEO (used for keyword research): project "hamidbayat.co.uk" → Search
  performance → connect the same Google account. This lets future audits
  pull real queries and run URL inspection without manual steps.

## What not to expect

Verification, sitemaps and valid markup make the site *eligible* to be
indexed. They don't guarantee indexing, a ranking position or traffic.
