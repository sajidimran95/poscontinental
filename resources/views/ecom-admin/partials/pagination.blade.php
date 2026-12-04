@if ($paginator->hasPages())
    <nav class="ea-pager" aria-label="Pages">
        <span class="ea-pager-info">{{ number_format($paginator->firstItem()) }}–{{ number_format($paginator->lastItem()) }} of {{ number_format($paginator->total()) }}</span>
        <span class="ea-pager-btns">
            @if ($paginator->onFirstPage())
                <span class="ea-btn ea-btn-ghost is-off">Prev</span>
            @else
                <a class="ea-btn ea-btn-ghost" href="{{ $paginator->previousPageUrl() }}" rel="prev">Prev</a>
            @endif
            <span class="ea-pager-num">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
            @if ($paginator->hasMorePages())
                <a class="ea-btn ea-btn-ghost" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>
            @else
                <span class="ea-btn ea-btn-ghost is-off">Next</span>
            @endif
        </span>
    </nav>
@endif
