{{-- Shared header for the standalone public pages (blog, posts, projects, pages, privacy), so every page links back into the site. --}}
<header class="site-bar">
  <a class="site-bar-brand" href="{{ route('portfolio.home') }}">{{ $settings->name ?? 'Home' }}</a>
  <nav class="site-bar-links" aria-label="Site">
    <a href="{{ route('portfolio.home') }}#work" @if(($current ?? null) === 'work') aria-current="page" @endif>Work</a>
    <a href="{{ route('portfolio.blog.index') }}" @if(($current ?? null) === 'blog') aria-current="page" @endif>Blog</a>
    <a href="{{ route('portfolio.home') }}#contact">Contact</a>
  </nav>
</header>
