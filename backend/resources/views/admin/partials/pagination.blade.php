{{--
  Admin pagination, styled by the .pager rules in admin/layout.blade.php.
  Set as the default paginator view in AppServiceProvider, so every
  $paginator->links() in the studio renders this instead of Laravel's
  Tailwind view (whose utilities the admin does not load).
--}}
@if ($paginator->hasPages())
<nav class="pager" role="navigation" aria-label="Pagination">
  <p class="pager-summary">
    @if ($paginator->firstItem())
      Showing {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ $paginator->total() }}
    @else
      Showing {{ $paginator->count() }} of {{ $paginator->total() }}
    @endif
  </p>
  <ul class="pager-list">
    <li>
      @if ($paginator->onFirstPage())
        <span class="pager-step is-disabled" aria-disabled="true" aria-label="Previous page"><svg class="pager-icon" width="12" height="12" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M10 3 5 8l5 5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Prev</span></span>
      @else
        <a class="pager-step" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page"><svg class="pager-icon" width="12" height="12" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M10 3 5 8l5 5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Prev</span></a>
      @endif
    </li>

    @foreach ($elements as $element)
      @if (is_string($element))
        <li><span class="pager-gap" aria-hidden="true">…</span></li>
      @endif

      @if (is_array($element))
        @foreach ($element as $page => $url)
          <li>
            @if ($page == $paginator->currentPage())
              <span class="pager-page is-current" aria-current="page">{{ $page }}</span>
            @else
              <a class="pager-page" href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a>
            @endif
          </li>
        @endforeach
      @endif
    @endforeach

    <li>
      @if ($paginator->hasMorePages())
        <a class="pager-step" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page"><span>Next</span><svg class="pager-icon" width="12" height="12" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="m6 3 5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
      @else
        <span class="pager-step is-disabled" aria-disabled="true" aria-label="Next page"><span>Next</span><svg class="pager-icon" width="12" height="12" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="m6 3 5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
      @endif
    </li>
  </ul>
</nav>
@endif
