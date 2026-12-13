# Keyword research — hamidbayat.co.uk

Date: 13 December 2026. Market: United Kingdom, English.

## Where the numbers come from

- **Volumes, keyword difficulty (KD), intent, CPC and competition** come from the
  OpenSEO keyword tool (DataForSEO, using Google Ads data) for the UK, pulled on
  13 December 2026. Volume is the average monthly Google searches in the UK. KD
  is 0–100 (higher is harder). "Competition" is Google Ads advertiser
  competition, not organic difficulty.
- **No ranking positions, clicks or impressions** are given here. Those need
  Google Search Console, which was not connected to the research tool (see
  `GOOGLE_SEARCH_CONSOLE_SETUP.md`).
- Where the tool returned nothing, the cell says "no data". Nothing has been
  estimated or filled in.

## Results

| Keyword | UK monthly volume | KD | Intent | Ads competition |
|---|---:|---:|---|---|
| web developer glasgow | 720 | 85 | commercial | medium (0.38) |
| laravel developer | 90 | 29 | commercial | medium (0.56) |
| software developer glasgow | 90 | 0 | commercial | low (0.25) |
| developer portfolio | 50 | 7 | informational | low (0.24) |
| freelance web developer uk | 50 | 53 | commercial | medium (0.36) |
| freelance laravel developer | 40 | 1 | commercial | low (0.30) |
| custom web application development | 30 | 3 | commercial | no data |
| laravel developer uk | 30 | 3 | commercial | low (0.31) |
| website development glasgow | 30 | 71 | commercial | medium (0.45) |
| web developer scotland | 20 | 11 | commercial | high (0.86) |
| freelance php developer uk | 10 | no data | commercial | medium (0.52) |
| freelance web developer glasgow | 10 | 55 | commercial | high (0.77) |
| full stack developer glasgow | 10 | no data | navigational | high (0.71) |
| full stack developer uk | 10 | 43 | navigational | low (0.05) |
| php developer glasgow | 10 | no data | commercial | no data |
| software developer scotland | 10 | 11 | commercial | medium (0.50) |
| react developer glasgow | no data | no data | — | — |
| web application developer uk | no data | no data | — | — |
| windows desktop app developer | no data | no data | — | — |
| hire laravel developer uk | no data | no data | — | — |

## What it means

1. **"software developer glasgow"** (90/month, KD 0) is the best fit: real
   demand, almost no difficulty, and it is exactly what the site is. The site
   already targets it (home title, `/software-developer-glasgow`). Keep it as
   the primary target.
2. **"web developer glasgow"** has 8× the volume but KD 85: agencies with many
   backlinks dominate it. Use the phrase naturally on the Glasgow page; don't
   build a separate page for it (that would compete with your own page).
3. **Laravel terms** ("laravel developer", "freelance laravel developer",
   "laravel developer uk") have low difficulty and match shipped work (most
   projects are Laravel). This is the best second cluster.
4. **"custom web application development"** (KD 3) matches the projects'
   content; it belongs on the Glasgow/services page, not a new page.
5. Scotland-wide and full-stack phrases have very little volume. Mention them
   only where true.
6. React/desktop phrases returned no data: too rare to plan pages around.

## Keyword map

| Keyword (cluster) | Intent | Target page | Priority | Content recommendation |
|---|---|---|---|---|
| software developer glasgow; software developer scotland | commercial, local | `/software-developer-glasgow` (primary), `/` (support) | **High** | Already the H1 and title of the Glasgow page. Add one short paragraph naming the kinds of Glasgow/UK clients or problems you can help with, only from real work. Link to it from the home page About or Contact section (currently linked from the footer menu only). |
| web developer glasgow; website development glasgow; freelance web developer glasgow | commercial, local | `/software-developer-glasgow` | Medium | Use "web developer" once naturally in the page body (for example "I work as a web and software developer in Glasgow"). Don't create a second Glasgow page. |
| laravel developer; laravel developer uk; freelance laravel developer; freelance php developer uk | commercial | `/software-developer-glasgow` + Laravel project pages | **High** | Add a "Laravel" subsection to the Glasgow page listing the Laravel projects you shipped (Interpreters Hub, BetweenWords, Home Ledger, ShareSpace, Portfolio Studio, Smart Email Assistant) with links. Optional later: a dedicated `/laravel-developer` page **only** if it can hold genuinely different content (case-study detail, approach to upgrades/security), not a copy of the Glasgow page. |
| custom web application development; web application developer uk | commercial | `/software-developer-glasgow` | Medium | One sentence + bullet list of app types you've built (booking/enquiry workflows, dashboards, file sharing, finance tracking), each linked to its project. |
| developer portfolio | informational | `/` | Low | The site already is one; low commercial value. No change. |
| full stack developer uk/glasgow | navigational | `/` | Low | Only if accurate: "full-stack (Laravel + React)" in the About text. |
| Topic news (Laravel releases, Patch Tuesday, AI models) | informational | `/blog/*` | Medium | Keep the monthly sourced posts. Each post should link to one relevant project or the Glasgow page where natural, to pass relevance to commercial pages. |

## Content guidance (no invented facts)

- Only claim what the portfolio shows: shipped projects, stack, location
  (Glasgow, working locally and remotely across the UK).
- No fake reviews, client names, years of experience or certifications.
  Testimonials appear only when a real client submits one.
- Don't create near-duplicate location pages (Edinburgh, Paisley …) without a
  real local presence or clients there.
