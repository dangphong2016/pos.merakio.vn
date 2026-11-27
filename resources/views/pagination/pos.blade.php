@if ($paginator->hasPages())
    <nav class="pos-pagination" role="navigation" aria-label="Phân trang">
        <p class="pos-pagination__summary">
            Hiển thị
            <strong>{{ number_format($paginator->firstItem() ?? 0, 0, ',', '.') }}</strong>–<strong>{{ number_format($paginator->lastItem() ?? 0, 0, ',', '.') }}</strong>
            trong <strong>{{ number_format($paginator->total(), 0, ',', '.') }}</strong> kết quả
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

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="pos-page-btn is-dots">{{ $element }}</span></li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li>
                            @if ($page == $paginator->currentPage())
                                <span class="pos-page-btn is-active" aria-current="page">{{ $page }}</span>
                            @else
                                <a class="pos-page-btn" href="{{ $url }}" aria-label="Trang {{ $page }}">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach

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
