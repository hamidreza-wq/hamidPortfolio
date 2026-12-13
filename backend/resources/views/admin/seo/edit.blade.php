@extends('admin.layout')
@section('title', 'SEO · '.$page['label'])
@section('breadcrumb', 'SEO / '.$page['label'])
@section('content')
@php($automatic = $result ?? [])
<div class="page-head">
  <div><p class="eyebrow">SEARCH / {{ strtoupper($page['kind']) }}</p><h1>{{ $page['label'] }}</h1><p><a href="{{ $base }}{{ $path === '/' ? '/' : $path }}" target="_blank" rel="noopener noreferrer" style="color:#b69bff">{{ $base }}{{ $path === '/' ? '/' : $path }} ↗</a></p></div>
  <div class="top-actions">
    @if($page['model'] instanceof \App\Models\Project)<a class="button" href="{{ route('admin.projects.index') }}#project-{{ $page['model']->id }}">Edit project content</a>@endif
    @if($page['model'] instanceof \App\Models\Page)<a class="button" href="{{ route('admin.pages.edit', $page['model']) }}">Edit page content</a>@endif
    @if($page['model'] instanceof \App\Models\Post)<a class="button" href="{{ route('admin.posts.edit', $page['model']) }}">Edit post content</a>@endif
    @if($path === '/')<a class="button" href="{{ route('admin.site-editor.edit') }}">Site editor (site-wide settings)</a>@endif
  </div>
</div>
@include('admin.seo.tabs')
@if(session('status'))<div class="flash" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="error-box" role="alert"><strong>Not saved.</strong> @foreach($errors->all() as $error){{ $error }} @endforeach</div>@endif

<div class="editor-layout">
  <form method="post" action="{{ route('admin.seo.update') }}" class="editor-form" id="seo-form">
    @csrf @method('PUT')
    <input type="hidden" name="path" value="{{ $path }}">
    <section class="editor-card">
      <h2>Search result</h2>
      <p class="card-help">Empty boxes use the automatic text shown faintly inside them. Plain text only: angle brackets are not accepted.</p>
      <div class="field-grid">
        <div class="field full"><label for="title">Search title</label><input id="title" name="title" maxlength="120" value="{{ old('title', $values['title']) }}" placeholder="{{ $automatic['title'] ?? '' }}" data-count="{{ \App\Services\Seo\SeoAudit::TITLE_MAX }}"><span class="seo-count" data-counter></span></div>
        <div class="field full"><label for="description">Meta description</label><textarea id="description" name="description" maxlength="320" placeholder="{{ $automatic['description'] ?? '' }}" data-count="{{ \App\Services\Seo\SeoAudit::DESCRIPTION_MAX }}">{{ old('description', $values['description']) }}</textarea><span class="seo-count" data-counter></span></div>
      </div>
    </section>
    <section class="editor-card">
      <h2>Sharing (Open Graph and X/Twitter cards)</h2>
      <p class="card-help">How the link looks when shared. Empty boxes reuse the search title and description.</p>
      <div class="field-grid">
        <div class="field full"><label for="og_title">Sharing title</label><input id="og_title" name="og_title" maxlength="120" value="{{ old('og_title', $override?->og_title) }}" placeholder="{{ $automatic['ogTitle'] ?? '' }}"></div>
        <div class="field full"><label for="og_description">Sharing description</label><textarea id="og_description" name="og_description" maxlength="320" placeholder="{{ $automatic['ogDescription'] ?? '' }}">{{ old('og_description', $override?->og_description) }}</textarea></div>
        <div class="field full"><label for="og_image_media_id">Sharing image</label>
          <select id="og_image_media_id" name="og_image_media_id">
            <option value="">Automatic ({{ ($automatic['ogImage'] ?? '') ? 'the page\'s own image' : 'none' }})</option>
            @foreach($media as $asset)<option value="{{ $asset->id }}" data-url="{{ $asset->publicUrl() }}" @selected((string) old('og_image_media_id', $override?->og_image_media_id) === (string) $asset->id)>{{ $asset->label }} ({{ $asset->width }}×{{ $asset->height }})</option>@endforeach
          </select>
          <span class="field-hint">1200 × 630 pixels works best on every network.</span></div>
      </div>
    </section>
    <section class="editor-card">
      <h2>Indexing</h2>
      <div class="field-grid">
        <div class="field full"><label for="canonical_url">Canonical address</label><input id="canonical_url" name="canonical_url" maxlength="255" value="{{ old('canonical_url', $override?->canonical_url) }}" placeholder="{{ $base }}{{ $path === '/' ? '/' : $path }}"><span class="field-hint">Leave empty: the page's own address is right in almost every case. Only another page on {{ $base }} is accepted. A page whose canonical points elsewhere leaves the sitemap.</span></div>
        <div class="field full"><input type="hidden" name="noindex" value="0"><label class="checkbox-row"><input type="checkbox" name="noindex" value="1" @checked(old('noindex', $override?->noindex))> Keep this page out of search results (noindex). It also leaves the sitemap; links on it are still followed.</label></div>
      </div>
    </section>
    <div class="editor-actions"><a class="button" href="{{ route('admin.seo.index') }}">Back to all pages</a><button class="button button-primary" type="submit">Save search settings</button></div>
  </form>

  <div class="grid" style="gap:14px">
    <section class="panel">
      <div class="panel-head"><h2>Google search preview</h2><span class="card-help" style="margin:0">An approximation; Google may rewrite it.</span></div>
      <div class="serp" aria-live="polite">
        <div class="serp-site"><span class="serp-favicon" aria-hidden="true">H</span><span>{{ parse_url($base, PHP_URL_HOST) }}<small>{{ $base }}{{ $path === '/' ? '' : $path }}</small></span></div>
        <div class="serp-title" data-preview="title"></div>
        <div class="serp-desc" data-preview="description"></div>
      </div>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Social card preview</h2></div>
      <div class="card-preview">
        @if($automatic['ogImage'] ?? '')<img data-preview="image" src="{{ $automatic['ogImage'] }}" alt="">@else<img data-preview="image" alt="" hidden><div class="card-noimg" data-preview="noimage">No sharing image</div>@endif
        <div class="card-copy"><small>{{ parse_url($base, PHP_URL_HOST) }}</small><strong data-preview="og_title"></strong><p data-preview="og_description"></p></div>
      </div>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Findings</h2><a href="{{ route('admin.seo.index') }}">All pages</a></div>
      @if($result)
        @forelse($result['issues'] as $issue)<span class="seo-issue {{ $issue['level'] }}">{{ ucfirst($issue['level']) }}: {{ $issue['message'] }}</span>@empty<span class="seo-issue notice">No issues found on the last audit.</span>@endforelse
        <table class="data-table" style="margin-top:10px">
          <tr><td>Canonical</td><td style="word-break:break-all">{{ $result['canonical'] }}</td></tr>
          <tr><td>Robots</td><td>{{ $result['robots'] }}</td></tr>
          <tr><td>In sitemap</td><td>{{ $result['inSitemap'] ? 'Yes' : 'No' }}</td></tr>
          <tr><td>Main heading (h1)</td><td>{{ implode(' | ', $result['h1']) ?: 'none' }}</td></tr>
          <tr><td>Images</td><td>{{ $result['images'] }} ({{ $result['imagesWithoutAlt'] }} without alt text)</td></tr>
          <tr><td>Internal links</td><td>{{ count($result['internalLinks']) }} ({{ count($result['brokenLinks']) }} broken)</td></tr>
        </table>
      @else
        <p class="card-help">Run the audit to see findings for this page.</p>
      @endif
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Structured data (JSON-LD)</h2><span class="status-pill">{{ implode(', ', array_unique($result['schemaTypes'] ?? [])) ?: 'none' }}</span></div>
      <p class="card-help">Built automatically from the page's real content (name, location, skills, project, post dates), so it can't contradict what visitors see. To change it, edit the content. Check it with Google's Rich Results Test: <a href="https://search.google.com/test/rich-results?url={{ urlencode($base.($path === '/' ? '/' : $path)) }}" target="_blank" rel="noopener noreferrer" style="color:#b69bff">open the test ↗</a></p>
      @foreach($result['schemaJson'] ?? [] as $schema)<pre class="seo-json">{{ json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>@endforeach
    </section>
  </div>
</div>
@include('admin.seo.counter-script')
<script>
  (() => {
    const form = document.getElementById('seo-form');
    const value = (name) => { const field = form.elements[name]; return (field.value.trim() || field.placeholder || '').trim(); };
    const set = (key, text) => document.querySelectorAll('[data-preview="' + key + '"]').forEach((node) => { node.textContent = text; });
    const update = () => {
      set('title', value('title'));
      set('description', value('description'));
      set('og_title', form.elements.og_title.value.trim() || value('title'));
      set('og_description', form.elements.og_description.value.trim() || value('description'));
      const option = form.elements.og_image_media_id.selectedOptions[0];
      const image = document.querySelector('[data-preview="image"]');
      if (option && option.dataset.url && image) { image.src = option.dataset.url; image.hidden = false; document.querySelector('[data-preview="noimage"]')?.setAttribute('hidden', ''); }
    };
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    update();
  })();
</script>
@endsection
