@extends('layouts.pos')

@section('title', 'Danh mục món')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/product.css') }}?v={{ filemtime(public_path('assets/css/product.css')) }}">
@endpush

@section('content')
@php
    $hasFilters = $filters['q'] !== '' || $filters['state'] !== '' || $filters['sort'] !== 'priority';
@endphp

<div class="pos-page pd-page">
    <a class="pd-back" href="{{ route('admin.products.index') }}">
        <i class="bi bi-arrow-left"></i> Danh sách sản phẩm
    </a>

    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-collection"></i></span>
                Danh mục món
            </h1>
            <p class="pos-subtitle">
                Nhóm món theo danh mục (Trà sữa, Cà phê, Topping…) để menu POS và menu QR gọn gàng, dễ chọn.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            @if (! empty($catalogHealth))
                <span class="chip {{ $catalogHealth['ok'] ? 'chip--green' : 'chip--danger' }}"
                      title="{{ $catalogHealth['ok'] ? 'Số món đang bán được trên menu POS' : $catalogHealth['summary'] }}">
                    <i class="bi bi-grid-3x3-gap"></i> Menu POS: {{ number_format($catalogHealth['counts']['priced'], 0, ',', '.') }} món
                </span>
            @endif
            <a class="btn btn-soft" href="{{ route('admin.products.index') }}">
                <i class="bi bi-cup-straw me-1"></i> Sản phẩm
            </a>
            <a class="btn btn-brand" href="{{ route('admin.products.categories.import') }}">
                <i class="bi bi-filetype-csv me-1"></i> Nhập CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.products.categories.export', array_filter(request()->query(), fn ($value) => $value !== '' && $value !== null)) }}">
                <i class="bi bi-download me-1"></i> Xuất CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.products.categories.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Thêm danh mục
            </a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show pd-flash" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show pd-flash" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    @include('product::partials.catalog-alert')

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-collection"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['total'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Tổng danh mục</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-toggle-on"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['active'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Đang hoạt động</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-inbox"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['empty'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Danh mục chưa có món</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-cup-straw"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['products'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Sản phẩm trong hệ thống</div>
            </div>
        </div>
    </div>

    <section class="pd-panel">
        <form class="pd-filters" method="GET" action="{{ route('admin.products.categories.index') }}">
            <div class="pd-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                       placeholder="Tìm danh mục theo tên, mã hoặc mô tả…" aria-label="Tìm danh mục">
            </div>

            <select name="state" class="form-select pd-select" aria-label="Trạng thái" data-auto-submit>
                <option value="">Mọi trạng thái</option>
                <option value="active" @selected($filters['state'] === 'active')>Đang hoạt động</option>
                <option value="inactive" @selected($filters['state'] === 'inactive')>Tạm ẩn</option>
            </select>

            <select name="sort" class="form-select pd-select" aria-label="Sắp xếp" data-auto-submit>
                <option value="priority" @selected($filters['sort'] === 'priority')>Thứ tự hiển thị</option>
                <option value="items" @selected($filters['sort'] === 'items')>Nhiều món nhất</option>
                <option value="name" @selected($filters['sort'] === 'name')>Tên A → Z</option>
                <option value="newest" @selected($filters['sort'] === 'newest')>Mới tạo gần đây</option>
            </select>

            <button class="btn btn-soft" type="submit"><i class="bi bi-funnel me-1"></i> Lọc</button>

            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('admin.products.categories.index') }}">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Đặt lại
                </a>
            @endif
        </form>

        <div class="pd-result-line">
            <span>{{ $categories->count() }} danh mục</span>
            @if ($hasFilters)<span>•</span><span>đang áp dụng bộ lọc</span>@endif
        </div>
    </section>

    @if ($categories->isEmpty())
        <section class="pd-panel pd-empty">
            <div class="pd-empty__icon"><i class="bi bi-collection"></i></div>
            <h2>Chưa có danh mục món nào</h2>
            <p>
                @if ($hasFilters)
                    Không tìm thấy danh mục phù hợp với bộ lọc hiện tại.
                @else
                    Tạo danh mục đầu tiên để phân loại trà sữa, cà phê, topping…
                @endif
            </p>
            @if ($hasFilters)
                <a class="btn btn-soft" href="{{ route('admin.products.categories.index') }}">Xóa bộ lọc</a>
            @else
                <a class="btn btn-brand" href="{{ route('admin.products.categories.create') }}">
                    <i class="bi bi-plus-lg me-1"></i> Thêm danh mục
                </a>
            @endif
        </section>
    @else
        <div class="pd-grid">
            @foreach ($categories as $category)
                <article class="pd-card {{ $category->is_active ? '' : 'is-off' }}">
                    <header class="pd-card__head">
                        <div>
                            <h2 class="pd-card__name">{{ $category->name }}</h2>
                            <span class="pd-code">{{ $category->code }}</span>
                        </div>
                        <span class="pd-state {{ $category->is_active ? 'is-on' : 'is-off' }}">
                            <i class="bi {{ $category->is_active ? 'bi-broadcast' : 'bi-pause-circle' }}"></i>
                            {{ $category->is_active ? 'Đang bật' : 'Tạm ẩn' }}
                        </span>
                    </header>

                    @if ($category->description)
                        <p class="pd-card__desc">{{ $category->description }}</p>
                    @endif

                    <div class="pd-card__meta">
                        <span><i class="bi bi-cup-straw"></i>{{ $category->products_count }} sản phẩm</span>
                        <span><i class="bi bi-sort-numeric-down"></i>Thứ tự {{ $category->sort_order }}</span>
                    </div>

                    <footer class="pd-card__foot">
                        <a class="btn btn-soft btn-sm" href="{{ route('admin.products.categories.edit', $category) }}">
                            <i class="bi bi-pencil me-1"></i> Chỉnh sửa
                        </a>

                        <form method="POST" action="{{ route('admin.products.categories.status', $category) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="is_active" value="{{ $category->is_active ? 0 : 1 }}">
                            <button class="btn btn-sm {{ $category->is_active ? 'btn-outline-secondary' : 'btn-outline-success' }}" type="submit">
                                <i class="bi {{ $category->is_active ? 'bi-pause-fill' : 'bi-play-fill' }} me-1"></i>
                                {{ $category->is_active ? 'Tạm ẩn' : 'Bật lại' }}
                            </button>
                        </form>

                        @if ($category->products_count > 0)
                            <button class="btn btn-sm btn-ghost pd-delete pd-delete--locked" type="button" disabled
                                    title="Danh mục còn {{ $category->products_count }} sản phẩm — chuyển sang danh mục khác trước khi xóa">
                                <i class="bi bi-lock"></i>
                            </button>
                        @else
                            <button class="btn btn-sm btn-ghost pd-delete" type="button"
                                    data-bs-toggle="modal" data-bs-target="#pdCategoryDeleteModal"
                                    data-delete-action="{{ route('admin.products.categories.destroy', $category) }}"
                                    data-delete-name="{{ $category->name }}"
                                    title="Xóa danh mục">
                                <i class="bi bi-trash3"></i>
                            </button>
                        @endif
                    </footer>
                </article>
            @endforeach
        </div>
    @endif
</div>

<div class="modal fade" id="pdCategoryDeleteModal" tabindex="-1" aria-labelledby="pdCategoryDeleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content pd-modal">
            <div class="modal-body">
                <div class="pd-confirm__icon"><i class="bi bi-trash3"></i></div>
                <h2 class="pd-confirm__title" id="pdCategoryDeleteTitle">Xóa danh mục món?</h2>
                <p class="pd-confirm__text">
                    Danh mục <strong data-delete-name>này</strong> sẽ bị xóa vĩnh viễn. Danh mục còn sản phẩm sẽ không xóa được.
                </p>
                <form method="POST" data-delete-form>
                    @csrf @method('DELETE')
                    <div class="pd-confirm__actions">
                        <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="bi bi-trash3 me-1"></i> Xóa danh mục
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        var modal = document.getElementById('pdCategoryDeleteModal');

        if (modal) {
            modal.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                if (!button) return;

                modal.querySelector('[data-delete-form]').setAttribute('action', button.dataset.deleteAction);
                modal.querySelector('[data-delete-name]').textContent = button.dataset.deleteName || 'Này';
            });
        }

        document.querySelectorAll('[data-auto-submit]').forEach(function (select) {
            select.addEventListener('change', function () {
                var form = select.closest('form');
                if (form) form.submit();
            });
        });
    })();
</script>
@endpush
