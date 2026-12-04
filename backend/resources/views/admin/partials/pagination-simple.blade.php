{{-- Admin simple pagination (no page count): same look as admin.partials.pagination. --}}
@if ($paginator->hasPages())
<nav class="pager" role="navigation" aria-label="Pagination">
  <ul class="pager-list">
    <li>
      @if ($paginator->onFirstPage())
        <span class="pager-step is-disabled" aria-disabled="true"><svg class="pager-icon" width="12" height="12" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M10 3 5 8l5 5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Prev</span></span>
      @else
        <a class="pager-step" href="{{ $paginator->previousPageUrl() }}" rel="prev"><svg class="pager-icon" width="12" height="12" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M10 3 5 8l5 5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Prev</span></a>
      @endif
    </li>
    <li>
      @if ($paginator->hasMorePages())
        <a class="pager-step" href="{{ $paginator->nextPageUrl() }}" rel="next"><span>Next</span><svg class="pager-icon" width="12" height="12" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="m6 3 5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
      @else
        <span class="pager-step is-disabled" aria-disabled="true"><span>Next</span><svg class="pager-icon" width="12" height="12" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="m6 3 5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
      @endif
    </li>
  </ul>
</nav>
@endif
