<style>
  .seo-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:-8px 0 18px}.seo-tabs a{padding:7px 11px;border:1px solid var(--line);border-radius:6px;color:#a6a2b3;font-size:10px}.seo-tabs a.active,.seo-tabs a:hover{border-color:rgba(193,174,255,.3);color:#e8e2f5;background:rgba(184,158,255,.07)}
  .seo-issue{display:block;margin:2px 0;font-size:9px;line-height:1.5}.seo-issue.error{color:#f0b5b8}.seo-issue.warning{color:#e8cf9b}.seo-issue.notice{color:#9fb6c9}
  .seo-count{font-family:var(--mono);font-size:8px;color:#777487}.seo-count.over{color:#e8cf9b}
  .serp{max-width:600px;padding:14px 16px;border-radius:8px;background:#fff;color:#202124;font-family:Arial,sans-serif}.serp-site{display:flex;align-items:center;gap:8px;font-size:12px;color:#202124}.serp-site small{display:block;color:#4d5156;font-size:11px}.serp-favicon{display:grid;width:26px;height:26px;place-items:center;border-radius:50%;background:#f1f3f4;font-size:11px;font-weight:700}.serp-title{margin:6px 0 3px;color:#1a0dab;font-size:19px;line-height:1.3;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.serp-desc{color:#4d5156;font-size:13px;line-height:1.55;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
  .card-preview{max-width:500px;overflow:hidden;border:1px solid #2f3336;border-radius:14px;background:#000;color:#e7e9ea;font-family:system-ui,sans-serif}.card-preview img{display:block;width:100%;aspect-ratio:1.91/1;object-fit:cover;background:#16181c}.card-preview .card-noimg{display:grid;aspect-ratio:1.91/1;place-items:center;color:#71767b;font-size:12px;background:#16181c}.card-preview div.card-copy{padding:10px 12px}.card-preview small{color:#71767b;font-size:12px}.card-preview strong{display:block;margin:2px 0;font-size:14px;font-weight:500}.card-preview p{margin:0;color:#71767b;font-size:13px;line-height:1.4}
  .seo-json{max-height:420px;overflow:auto;padding:12px;border:1px solid var(--line);border-radius:6px;background:#0d0e18;color:#cfc9de;font-family:var(--mono);font-size:9px;line-height:1.6;white-space:pre-wrap;word-break:break-word}
</style>
<nav class="seo-tabs" aria-label="SEO sections">
  <a href="{{ route('admin.seo.index') }}" class="{{ request()->routeIs('admin.seo.index', 'admin.seo.edit') ? 'active' : '' }}">Pages &amp; audit</a>
  <a href="{{ route('admin.seo.images') }}" class="{{ request()->routeIs('admin.seo.images') ? 'active' : '' }}">Image alt text</a>
  <a href="{{ route('admin.seo.redirects') }}" class="{{ request()->routeIs('admin.seo.redirects') ? 'active' : '' }}">Redirects</a>
  <a href="{{ route('admin.seo.indexing') }}" class="{{ request()->routeIs('admin.seo.indexing') ? 'active' : '' }}">Sitemap, robots &amp; Google</a>
  @if(auth()->user()->canOpenRoute('admin.platform.seo'))<a href="{{ route('admin.platform.seo') }}">Live-site scan</a>@endif
</nav>
