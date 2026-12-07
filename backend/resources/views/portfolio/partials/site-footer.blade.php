{{-- Shared footer for the standalone public pages, showing the footer menu managed on the Menus page, so every page links to the same key pages as the homepage footer. --}}
<footer class="site-footer site-bar-footer">
  @if($footerMenu)
  <nav class="footer-menu" aria-label="Footer">
    @foreach($footerMenu as $item)
    {{-- Section links point at the homepage, since these pages have no sections of their own. --}}
    <a href="{{ str_starts_with($item['href'], '#') ? route('portfolio.home').$item['href'] : $item['href'] }}"@if($item['new_tab']) target="_blank" rel="noopener noreferrer"@endif>{{ $item['label'] }}</a>
    @endforeach
  </nav>
  @endif
  @if(filled($settings->footer_text ?? null))<p>{{ $settings->footer_text }}</p>@endif
  <a class="privacy-link" href="/privacy">Privacy</a>
</footer>
