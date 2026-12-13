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
  @if($preview)<div class="page-preview-banner" role="status">Preview: {{ $post->stateLabel() }}. Visitors {{ $post->isLive() ? 'see this post' : 'cannot see this post yet' }}.</div>@endif
  @include('portfolio.partials.site-header', ['current' => 'blog'])
  <main class="section project-detail">
    <nav class="blog-crumbs" aria-label="Breadcrumb"><a class="button button-quiet" href="{{ route('portfolio.blog.index') }}">← All posts</a></nav>
    <article>
      <h1>{{ $post->title }}</h1>
      <p class="blog-meta">
        @if($post->published_at)<time datetime="{{ $post->published_at->toAtomString() }}">{{ $post->published_at->format('j F Y') }}</time> · @endif{{ $post->readingMinutes() }} min read
      </p>
      @if($post->tagList())<ul class="blog-tags" aria-label="Tags">@foreach($post->tagList() as $tag)<li><a href="{{ route('portfolio.blog.index', ['tag' => \App\Models\Post::tagSlug($tag)]) }}">{{ $tag }}</a></li>@endforeach</ul>@endif
      @if($post->summary)<p class="dialog-description">{{ $post->summary }}</p>@endif
      @if($image)@include('portfolio.partials.picture', ['image' => $image, 'class' => 'project-featured-image', 'eager' => true])@endif
      <div class="custom-page-body">{!! $html !!}</div>
    </article>
    @if($related->isNotEmpty())
      <section class="blog-footer" aria-labelledby="related-heading">
        <h2 id="related-heading">More posts</h2>
        <ul class="related-links">@foreach($related as $other)<li><a href="{{ route('portfolio.blog.show', $other->slug) }}">{{ $other->title }}</a></li>@endforeach</ul>
      </section>
    @endif
    <p class="blog-footer"><a href="{{ route('portfolio.blog.index') }}">← More posts</a> · <a href="{{ $feedUrl }}">RSS feed</a></p>
  </main>
  @include('portfolio.partials.site-footer')
  @include('portfolio.analytics-consent', ['measurementId' => config('services.google_analytics.measurement_id')])
</body>
</html>
