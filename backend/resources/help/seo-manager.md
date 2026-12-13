# SEO

The **SEO** page shows every public page the way a search engine reads it, and lets you change what search results and shared links say. It never promises rankings: for clicks, impressions and indexing, use Google Search Console (Analytics, or the links on *Sitemap, robots & Google*).

## Pages and audit

Each row is one public page: the home page, the blog, the privacy notice, every published project, page and post. The audit renders each page inside the site (it isn't a visit and needs no outside service) and checks:

- a title (up to about 60 characters) and a meta description (up to about 160);
- that no two pages share a title or description;
- the canonical address, indexing (no accidental "noindex") and whether the page is in the sitemap;
- exactly one main heading (h1);
- sharing tags (Open Graph and X cards) and a sharing image;
- valid structured data (JSON-LD);
- images without alternative text;
- links to pages that don't exist, or that only redirect.

Type in the title and description boxes and press **Save all titles and descriptions** to change many pages at once. Leave a box empty to use the automatic text shown faintly inside it. For projects, pages and posts these are the same "Search title" and "Search description" fields as in their own editors.

The results are kept for ten minutes. **Run the audit again** after a change, or download the report as Markdown or CSV.

## One page's settings

Open a page from the list to set its sharing title, description and image, a canonical address, or keep it out of search results. Previews show roughly how it will look in Google and when shared. Structured data is built from the page's real content, so it always matches what visitors see; check it with Google's Rich Results Test from the link on the page.

Only plain text is accepted. Angle brackets are refused and everything is escaped on the page, so nothing typed here can add code to the site. A canonical address must be another page on this site.

## Image alt text

Describe what each image shows in a short sentence. Images without text are listed first. This is the same alternative text as in the Media library.

## Redirects

Send an old address to a new one after renaming or removing a page. A redirect only applies when the old address no longer exists, so it can't hide a live page. Redirects can't point at another redirect (no chains) or at themselves. "Gone (410)" tells search engines a removed page won't come back. Renamed projects redirect automatically.

## Sitemap, robots and Google

Shows the sitemap and robots.txt exactly as search engines get them, whether Search Console is connected, and links to Google's own checks: PageSpeed Insights for Core Web Vitals, the Rich Results Test, and the page indexing report.
