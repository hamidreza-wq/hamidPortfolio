{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@if($settings->indexing_enabled && !$settings->maintenance_mode)
@if($includeHome ?? true)
<url><loc>{{ $baseUrl }}/</loc><lastmod>{{ ($homeModified ?? $settings->updated_at)->toAtomString() }}</lastmod></url>
@endif
@foreach($projects as $project)
<url><loc>{{ $baseUrl }}/projects/{{ $project->slug }}</loc><lastmod>{{ $project->updated_at->toAtomString() }}</lastmod></url>
@endforeach
@foreach($pages as $page)
<url><loc>{{ $baseUrl }}/{{ $page->slug }}</loc><lastmod>{{ $page->updated_at->toAtomString() }}</lastmod></url>
@endforeach
@if($includePrivacy ?? true)
<url><loc>{{ $baseUrl }}/privacy</loc><lastmod>{{ \Illuminate\Support\Carbon::createFromTimestamp(filemtime(resource_path('views/portfolio/privacy.blade.php')))->toAtomString() }}</lastmod></url>
@endif
@if($posts->isNotEmpty() && ($includeBlog ?? true))
<url><loc>{{ $baseUrl }}/blog</loc><lastmod>{{ $posts->max('updated_at')->toAtomString() }}</lastmod></url>
@endif
@foreach($posts as $post)
<url><loc>{{ $baseUrl }}/blog/{{ $post->slug }}</loc><lastmod>{{ $post->updated_at->toAtomString() }}</lastmod></url>
@endforeach
@endif
</urlset>
