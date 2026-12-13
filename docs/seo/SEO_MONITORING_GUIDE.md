# SEO monitoring guide

What to check, where, and how often. Every number in a report must come from
one of these sources; if a source wasn't checked, say "not checked" rather than
estimating.

## Sources and what each can prove

| Source | Proves | Can't prove | Access |
|---|---|---|---|
| Dashboard → **SEO → Pages & audit** | Titles, descriptions, canonicals, robots, h1, sharing tags, JSON-LD validity, alt text, broken internal links, sitemap coverage — as the site renders them now | Indexing, rankings, traffic, real-user speed | Built in; no external calls. Export .md/.csv. |
| Dashboard → **SEO monitoring** (live-site scan) | The same tags on the public URL through the CDN, plus server response time | Same as above | Nightly (scheduler) or "Scan public website". Needs `SEO_MONITOR_ORIGIN` set. |
| `php artisan test --filter=SeoRegressionTest` | No regression in the guarantees (unique metadata, sitemap correctness, noindex on private areas, safe dashboard input) | Production content | Local / CI |
| **Google Search Console** | Indexed pages, coverage reasons, Google-selected canonical, queries, clicks, impressions, CWV field data, structured-data errors | — | <https://search.google.com/search-console> (domain property). Also read-only in Dashboard → Analytics. |
| **PageSpeed Insights** | Lab Lighthouse scores + CrUX field data (LCP/INP/CLS) when Chrome has enough visits | Anything about other pages | <https://pagespeed.web.dev/> — manual. |
| **Lighthouse** (local) | Lab performance of the code on a local server | Production network/CDN | `npx lighthouse <url>`; see below. |
| **Google Analytics 4** | Visits (only from people who accepted analytics cookies) | Visitors who declined consent | Only loads after consent (privacy notice). |
| Rich Results Test / Schema validator | Google's reading of structured data | Rankings | Links in Dashboard → SEO → Sitemap, robots & Google. |

## Schedule

**After every deployment**
1. Dashboard → SEO → **Run the audit again**: errors must be 0.
2. Open `https://hamidbayat.co.uk/sitemap.xml` and `/robots.txt`.
3. Run PageSpeed Insights for `/` (mobile and desktop) and record the scores.
4. If templates changed: Rich Results Test on `/`, one project, one post.

**Monthly**
1. Search Console → Pages: record indexed / not-indexed counts and reasons.
2. Search Console → Performance (last 28 days): record clicks, impressions,
   average position for "software developer glasgow" and the Laravel terms.
3. Search Console → Core Web Vitals (if data exists), else PSI field data.
4. Export the dashboard audit (.md) and keep it with the month's notes.
5. Fix any title > 60 / description > 160 warnings worth fixing.

**Quarterly**
1. Re-pull keyword metrics for `KEYWORD_RESEARCH.md` (same tool and market,
   so numbers are comparable).
2. Bing Webmaster Tools: index coverage.
3. Review redirects (Dashboard → SEO → Redirects): remove rules with 0 uses
   for 12 months if the old URL was never public.

## Running Lighthouse yourself

Hostinger's CDN answers **403** to automated (headless or DevTools-driven)
Chrome, so Lighthouse CLI can't test the live site from this computer. Options:

- **PageSpeed Insights** (pagespeed.web.dev) runs from Google and is the
  reference for production. If it also reports a 403 or "unable to load",
  check hPanel → Security / CDN settings (bot protection) and allow it.
- Lighthouse in **your own Edge/Chrome**: open the site normally, F12 →
  Lighthouse tab → Analyze. This uses your real browser session.
- Local lab test of the code: start the QA server (`seo-qa` in
  `.claude/launch.json`, port 8148) and run
  `npx lighthouse http://127.0.0.1:8148/ --preset=desktop`.

Targets (Google's "good" thresholds, 75th percentile of real visits):
LCP ≤ 2.5 s, INP ≤ 200 ms, CLS ≤ 0.1. Lab tests can't measure INP; use TBT as
a proxy (≤ 200 ms).

## Google Analytics 4 and consent

GA4 (`GOOGLE_ANALYTICS_MEASUREMENT_ID`) loads only after a visitor accepts
analytics in the consent banner, as described on `/privacy`. Don't add other
trackers without updating the privacy notice and the consent banner. The
first-party page-view counter in Analytics stores no personal data and isn't
affected by consent.

## Report template

```
SEO report — <month year>
Audit (dashboard): <pages> pages, <errors> errors, <warnings> warnings, <broken> broken links
Sitemap: <n> URLs, Search Console status: <Success / errors>
Indexed (Search Console → Pages): <n> indexed, <n> not indexed (reasons…)   [or: not checked]
Performance (GSC, 28 days): <clicks> clicks, <impressions> impressions        [or: not checked]
Core Web Vitals (PSI field / GSC): LCP <s>, INP <ms>, CLS <n>                 [or: not enough data]
Lighthouse (PSI lab, mobile/desktop): Perf <n>/<n>, SEO <n>/<n>
Structured data errors (GSC Enhancements): <n>
Changes made this month: …
Next actions: …
```

Never fill a line with an estimate. "Not checked" is a valid answer.
