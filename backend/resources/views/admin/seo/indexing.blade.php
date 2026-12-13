@extends('admin.layout')
@section('title', 'SEO · Sitemap, robots & Google')
@section('breadcrumb', 'SEO / Sitemap, robots & Google')
@section('content')
@php($gsc = \App\Models\GoogleSearchConsoleConnection::query()->first())
@php($home = $base.'/')
<div class="page-head"><div><p class="eyebrow">SEARCH / INDEXING</p><h1>Sitemap, robots &amp; Google</h1><p>What search engines are told to crawl, and the checks only Google's own tools can do. Nothing here claims a page is indexed: Search Console is the only evidence of that.</p></div></div>
@include('admin.seo.tabs')

<div class="grid dashboard-columns">
  <section class="panel">
    <div class="panel-head"><h2>Sitemap</h2><a href="{{ $base }}/sitemap.xml" target="_blank" rel="noopener noreferrer">Open sitemap.xml ↗</a></div>
    <p class="card-help">Built automatically from published pages: drafts, private pages, no-index pages and the dashboard are never listed. {{ count($report['sitemap']) }} addresses.</p>
    <span class="status-pill {{ $report['siteIndexable'] ? '' : 'off' }}">{{ $report['siteIndexable'] ? 'Indexing on' : 'Indexing off (site setting or maintenance)' }}</span>
    <ul class="card-help" style="margin-top:12px;max-height:340px;overflow:auto">@foreach($report['sitemap'] as $url)<li style="word-break:break-all">{{ $url }}</li>@endforeach</ul>
  </section>
  <section class="panel">
    <div class="panel-head"><h2>robots.txt</h2><a href="{{ $base }}/robots.txt" target="_blank" rel="noopener noreferrer">Open ↗</a></div>
    <pre class="seo-json">{{ $report['robots'] }}</pre>
    <p class="card-help">The dashboard and preview are also sent with an "X-Robots-Tag: noindex" header, so they stay out of results even if linked from elsewhere. Turn indexing on or off for the whole site in the <a href="{{ route('admin.site-editor.edit') }}" style="color:#b69bff">site editor</a>.</p>
  </section>
</div>

<section class="panel" style="margin-top:14px">
  <div class="panel-head"><h2>Google Search Console</h2><span class="status-pill {{ $gsc ? '' : 'warn' }}">{{ $gsc ? 'Connected: '.$gsc->site_url : 'Not connected here' }}</span></div>
  <p class="card-help">Search Console reports clicks, impressions, queries and indexing. Connecting it here shows the numbers under Analytics (read-only).
    Site verification meta tags: Google {{ $verification['google'] ? 'set' : 'not set' }}, Bing {{ $verification['bing'] ? 'set' : 'not set' }} (server settings GOOGLE_SITE_VERIFICATION / BING_SITE_VERIFICATION; DNS verification works without them).</p>
  @if(auth()->user()->canOpenRoute('admin.analytics'))<a class="button" href="{{ route('admin.analytics') }}">Analytics and Search Console →</a>@endif
  <a class="button" href="https://search.google.com/search-console/sitemaps?resource_id={{ urlencode('sc-domain:'.parse_url($base, PHP_URL_HOST)) }}" target="_blank" rel="noopener noreferrer">Submit the sitemap in Search Console ↗</a>
  <a class="button" href="https://search.google.com/search-console/inspect?resource_id={{ urlencode('sc-domain:'.parse_url($base, PHP_URL_HOST)) }}&id={{ urlencode($home) }}" target="_blank" rel="noopener noreferrer">Inspect the home page ↗</a>
</section>

<section class="panel" style="margin-top:14px">
  <div class="panel-head"><h2>Manual checks (Google's own tools)</h2><span class="card-help" style="margin:0">Record the results in your SEO log; this site doesn't fetch them for you.</span></div>
  <table class="data-table">
    <thead><tr><th>CHECK</th><th>HOW OFTEN</th><th>OPEN</th></tr></thead>
    <tbody>
      <tr><td>Core Web Vitals from real visitors (LCP ≤ 2.5 s, INP ≤ 200 ms, CLS ≤ 0.1)</td><td>Monthly</td><td><a class="button" href="https://pagespeed.web.dev/analysis?url={{ urlencode($home) }}" target="_blank" rel="noopener noreferrer">PageSpeed Insights ↗</a></td></tr>
      <tr><td>Structured data on a page (Person, ProfilePage, BlogPosting, Breadcrumbs)</td><td>After template changes</td><td><a class="button" href="https://search.google.com/test/rich-results?url={{ urlencode($home) }}" target="_blank" rel="noopener noreferrer">Rich Results Test ↗</a></td></tr>
      <tr><td>Schema.org validity (all types)</td><td>After template changes</td><td><a class="button" href="https://validator.schema.org/#url={{ urlencode($home) }}" target="_blank" rel="noopener noreferrer">Schema validator ↗</a></td></tr>
      <tr><td>Pages indexed, and why others aren't</td><td>Monthly</td><td><a class="button" href="https://search.google.com/search-console/index?resource_id={{ urlencode('sc-domain:'.parse_url($base, PHP_URL_HOST)) }}" target="_blank" rel="noopener noreferrer">Page indexing report ↗</a></td></tr>
      <tr><td>Bing indexing</td><td>Quarterly</td><td><a class="button" href="https://www.bing.com/webmasters" target="_blank" rel="noopener noreferrer">Bing Webmaster Tools ↗</a></td></tr>
    </tbody>
  </table>
</section>
@endsection
