@extends('admin.layout')
@section('title', 'SEO')
@section('breadcrumb', 'SEO')
@section('content')
<div class="page-head">
  <div><p class="eyebrow">SEARCH / PAGES</p><h1>SEO</h1><p>Every public page as a search engine reads it: title, description, canonical address, indexing, headings, sharing tags, structured data, image text and links. The audit renders the pages inside the site, so it needs no outside service and never counts as a visit. It shows what is on the pages, not rankings or traffic: those come from Google Search Console.</p></div>
  <div class="top-actions">
    <form method="post" action="{{ route('admin.seo.refresh') }}">@csrf<button class="button" type="submit">Run the audit again</button></form>
    <a class="button" href="{{ route('admin.seo.export', ['format' => 'md']) }}">Export report (.md)</a>
    <a class="button" href="{{ route('admin.seo.export', ['format' => 'csv']) }}">Export (.csv)</a>
  </div>
</div>
@include('admin.seo.tabs')
@if(session('status'))<div class="flash" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="error-box" role="alert">{{ $errors->first() }}</div>@endif

<div class="grid stats">
  <div class="stat-card"><div class="stat-top">Public pages</div><div class="stat-number">{{ $report['counts']['pages'] }}</div><div class="stat-caption">{{ count($report['sitemap']) }} in the sitemap · indexing {{ $report['siteIndexable'] ? 'on' : 'OFF' }}</div></div>
  <div class="stat-card"><div class="stat-top">Errors</div><div class="stat-number" style="{{ $report['counts']['errors'] ? 'color:#f0b5b8' : '' }}">{{ $report['counts']['errors'] }}</div><div class="stat-caption">Missing tags, wrong canonical, noindex, broken links, invalid schema</div></div>
  <div class="stat-card"><div class="stat-top">Warnings</div><div class="stat-number">{{ $report['counts']['warnings'] }}</div><div class="stat-caption">Length, headings, sharing tags, alt text</div></div>
  <div class="stat-card"><div class="stat-top">Broken internal links</div><div class="stat-number">{{ $report['counts']['brokenLinks'] }}</div><div class="stat-caption">Checked {{ \Illuminate\Support\Carbon::parse($report['generatedAt'])->diffForHumans() }}</div></div>
</div>

<section class="panel" style="margin-bottom:14px">
  <form method="get" action="{{ route('admin.seo.index') }}" class="form-inline" role="search" style="flex-wrap:wrap">
    <div class="field" style="flex:1;min-width:200px"><label for="seo-q">Search pages, titles and descriptions</label><input id="seo-q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120"></div>
    <div class="field"><label for="seo-kind">Type</label><select id="seo-kind" name="kind"><option value="">All</option>@foreach(['home' => 'Home', 'blog' => 'Blog index', 'privacy' => 'Privacy', 'project' => 'Projects', 'page' => 'Pages', 'post' => 'Blog posts'] as $value => $label)<option value="{{ $value }}" @selected(($filters['kind'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
    <div class="field"><label for="seo-show">Show</label><select id="seo-show" name="show">@foreach(['all' => 'All pages', 'issues' => 'With any issue', 'errors' => 'With errors'] as $value => $label)<option value="{{ $value }}" @selected(($filters['show'] ?? 'all') === $value)>{{ $label }}</option>@endforeach</select></div>
    <div class="field"><span class="field-label">&nbsp;</span><button class="button" type="submit">Filter</button></div>
  </form>
</section>

<form method="post" action="{{ route('admin.seo.bulk') }}">
  @csrf @method('PUT')
  <section class="panel">
    <div class="panel-head"><h2>Titles and descriptions ({{ $pages->count() }})</h2><span class="card-help" style="margin:0">Leave a box empty to use the automatic text shown faintly inside it. Aim for up to {{ \App\Services\Seo\SeoAudit::TITLE_MAX }} characters for titles and {{ \App\Services\Seo\SeoAudit::DESCRIPTION_MAX }} for descriptions.</span></div>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th style="width:22%">PAGE</th><th>SEARCH TITLE</th><th>DESCRIPTION</th><th style="width:24%">FINDINGS</th></tr></thead>
        <tbody>
        @forelse($pages as $i => $page)
          <tr>
            <td>
              <a href="{{ route('admin.seo.edit', ['path' => $page['path']]) }}" style="color:#d5c9f3">{{ $page['label'] }}</a>
              <small>{{ $page['path'] }} · {{ $page['kind'] }}</small>
              <small>@if($page['indexIntended'])<span class="status-pill">indexed</span>@else<span class="status-pill off">not indexed</span>@endif @if($page['inSitemap'])<span class="status-pill">sitemap</span>@endif</small>
            </td>
            <td>
              <input type="hidden" name="pages[{{ $i }}][path]" value="{{ $page['path'] }}">
              <div class="field"><input name="pages[{{ $i }}][title]" value="{{ old('pages.'.$i.'.title', $fields[$page['path']]['title'] ?? '') }}" placeholder="{{ $page['title'] }}" maxlength="120" data-count="{{ \App\Services\Seo\SeoAudit::TITLE_MAX }}" aria-label="Search title for {{ $page['label'] }}"></div>
              <span class="seo-count" data-counter></span>
            </td>
            <td>
              <div class="field"><textarea name="pages[{{ $i }}][description]" rows="2" maxlength="320" placeholder="{{ $page['description'] }}" data-count="{{ \App\Services\Seo\SeoAudit::DESCRIPTION_MAX }}" aria-label="Description for {{ $page['label'] }}" style="min-height:52px">{{ old('pages.'.$i.'.description', $fields[$page['path']]['description'] ?? '') }}</textarea></div>
              <span class="seo-count" data-counter></span>
            </td>
            <td>
              @forelse($page['issues'] as $issue)<span class="seo-issue {{ $issue['level'] }}">{{ ucfirst($issue['level']) }}: {{ $issue['message'] }}</span>@empty<span class="seo-issue notice">No issues found.</span>@endforelse
              <small><a href="{{ route('admin.seo.edit', ['path' => $page['path']]) }}" style="color:#b69bff">Previews, sharing &amp; schema →</a></small>
            </td>
          </tr>
        @empty
          <tr><td colspan="4">No pages match.</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </section>
  @if($pages->isNotEmpty())<div class="editor-actions" style="margin-top:12px"><button class="button button-primary" type="submit">Save all titles and descriptions</button></div>@endif
</form>
@include('admin.seo.counter-script')
@endsection
