@if ($paginator->hasPages())
    <nav class="pos-pagination" role="navigation" aria-label="Phân trang">
        <p class="pos-pagination__summary">
            Trang <strong>{{ $paginator->currentPage() }}</strong>
        </p>

        <ul class="pos-pagination__list">
            <li>
                @if ($paginator->onFirstPage())
                    <span class="pos-page-btn pos-page-btn--nav is-disabled" aria-disabled="true">
                        <i class="bi bi-chevron-left" aria-hidden="true"></i>
                        <span class="d-none d-sm-inline">Trước</span>
                    </span>
                @else
                    <a class="pos-page-btn pos-page-btn--nav" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Trang trước">
                        <i class="bi bi-chevron-left" aria-hidden="true"></i>
                        <span class="d-none d-sm-inline">Trước</span>
                    </a>
                @endif
            </li>
            <li>
                @if ($paginator->hasMorePages())
                    <a class="pos-page-btn pos-page-btn--nav" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Trang sau">
                        <span class="d-none d-sm-inline">Sau</span>
                        <i class="bi bi-chevron-right" aria-hidden="true"></i>
                    </a>
                @else
                    <span class="pos-page-btn pos-page-btn--nav is-disabled" aria-disabled="true">
                        <span class="d-none d-sm-inline">Sau</span>
                        <i class="bi bi-chevron-right" aria-hidden="true"></i>
                    </span>
                @endif
            </li>
        </ul>
    </nav>
@endif
