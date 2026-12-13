<!doctype html>
<html lang="{{ $seo['language'] }}"{!! app(\App\Services\PortfolioRenderer::class)->themeAttributes($settings) !!}>
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  @include('portfolio.seo')
  <link rel="alternate" type="application/rss+xml" title="Blog — {{ $settings->name }}" href="{{ $feedUrl }}">
  <link rel="icon" href="/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="{{ \App\Support\PublicAsset::url('styles.css') }}">
  <style>{!! $fontCss !!}
    @include('portfolio.partials.blog-styles')
  </style>
</head>
<body class="project-detail-page">
  @include('portfolio.partials.site-header', ['current' => 'blog'])
  <main class="section project-detail">
    <h1>{{ $tag ? 'Posts tagged “'.$tag.'”' : 'Blog' }}</h1>
    <p class="dialog-description">
      @if($tag)<a href="{{ route('portfolio.blog.index') }}">All posts</a> · @endif<a href="{{ $feedUrl }}">Follow with RSS</a>
    </p>

    @if($posts->isEmpty())
      <p class="blog-footer">No posts yet. Check back soon.</p>
    @else
      <ol class="blog-list" reversed>
        @foreach($posts as $post)
          <li><article class="blog-card">
            @if($images[$post->id] ?? null)@include('portfolio.partials.picture', ['image' => $images[$post->id], 'eager' => $loop->first])@endif
            <h2><a href="{{ route('portfolio.blog.show', $post->slug) }}">{{ $post->title }}</a></h2>
            <p class="blog-meta"><time datetime="{{ $post->published_at->toAtomString() }}">{{ $post->published_at->format('j F Y') }}</time> · {{ $post->readingMinutes() }} min read</p>
            @if($post->summary)<p>{{ $post->summary }}</p>@endif
            @if($post->tagList())<ul class="blog-tags" aria-label="Tags">@foreach($post->tagList() as $postTag)<li><a href="{{ route('portfolio.blog.index', ['tag' => \App\Models\Post::tagSlug($postTag)]) }}">{{ $postTag }}</a></li>@endforeach</ul>@endif
          </article></li>
        @endforeach
      </ol>
      @if($posts->hasPages())
        <nav class="blog-pager" aria-label="More posts">
          <span>@if($posts->previousPageUrl())<a class="button button-quiet" href="{{ $posts->previousPageUrl() }}" rel="prev">← Newer posts</a>@endif</span>
          <span>@if($posts->nextPageUrl())<a class="button button-quiet" href="{{ $posts->nextPageUrl() }}" rel="next">Older posts →</a>@endif</span>
        </nav>
      @endif
    @endif
  </main>
  @include('portfolio.partials.site-footer')
  @include('portfolio.analytics-consent', ['measurementId' => config('services.google_analytics.measurement_id')])
</body>
</html>
