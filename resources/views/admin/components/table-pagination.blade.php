@php
    $pageCount = max(1, (int) $paginator->lastPage());
    $footerClass = trim('footer table-pagination ' . ($wrapperClass ?? ''));
@endphp

<footer class="{{ $footerClass }}" aria-label="{{ ucfirst($label ?? 'Results') }} pagination">
    <span class="result-info">
        Showing {{ $paginator->firstItem() ?? 0 }} to {{ $paginator->lastItem() ?? 0 }}
        of {{ number_format((int) $paginator->total()) }} {{ $label ?? 'results' }}
    </span>

    <nav class="pagination-modern" aria-label="Pagination">
        @if($paginator->onFirstPage())
            <span class="arrow disabled" aria-disabled="true" aria-label="Previous page">
                <i class="ph-light ph-caret-left" aria-hidden="true"></i>
            </span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" class="arrow" rel="prev" aria-label="Previous page">
                <i class="ph-light ph-caret-left" aria-hidden="true"></i>
            </a>
        @endif

        <span class="page-indicator" aria-current="page">Page {{ $paginator->currentPage() }} of {{ $pageCount }}</span>

        @if($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" class="arrow" rel="next" aria-label="Next page">
                <i class="ph-light ph-caret-right" aria-hidden="true"></i>
            </a>
        @else
            <span class="arrow disabled" aria-disabled="true" aria-label="Next page">
                <i class="ph-light ph-caret-right" aria-hidden="true"></i>
            </span>
        @endif
    </nav>
</footer>
