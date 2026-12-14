@extends('layouts.pos')

@section('title', 'Nhóm nguyên liệu')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/ingredient.css') }}?v={{ filemtime(public_path('assets/css/ingredient.css')) }}">
@endpush

@section('content')
@php
    $hasFilters = $filters['q'] !== '' || $filters['state'] !== '' || $filters['sort'] !== 'priority';
@endphp

<div class="pos-page ig-page">
    <a class="ig-back" href="{{ route('admin.ingredients.index') }}">
        <i class="bi bi-arrow-left"></i> Danh sách nguyên liệu
    </a>

    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-collection"></i></span>
                Nhóm nguyên liệu
            </h1>
            <p class="pos-subtitle">
                Gom nguyên liệu theo nhóm (Trà, Sữa, Đường, Topping…) để lọc nhanh khi quản lý kho và xây công thức.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('admin.ingredients.index') }}">
                <i class="bi bi-box-seam me-1"></i> Nguyên liệu
            </a>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap ms-auto">
            <a class="btn btn-brand" href="{{ route('admin.ingredients.groups.import') }}">
                <i class="bi bi-filetype-csv me-1"></i> Nhập CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.ingredients.groups.export', array_filter(request()->query(), fn ($value) => $value !== '' && $value !== null)) }}">
                <i class="bi bi-download me-1"></i> Xuất CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.ingredients.groups.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Thêm nhóm
            </a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show ig-flash" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show ig-flash" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-collection"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['total'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Tổng nhóm</div>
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
                <div class="stat-card__label">Nhóm chưa có nguyên liệu</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-box-seam"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['ingredients'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Nguyên liệu trong hệ thống</div>
            </div>
        </div>
    </div>

    <section class="ig-panel">
        <form class="ig-filters" method="GET" action="{{ route('admin.ingredients.groups.index') }}">
            <div class="ig-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                       placeholder="Tìm nhóm theo tên, mã hoặc mô tả…" aria-label="Tìm nhóm nguyên liệu">
            </div>

            <select name="state" class="form-select ig-select" aria-label="Trạng thái" data-auto-submit>
                <option value="">Mọi trạng thái</option>
                <option value="active" @selected($filters['state'] === 'active')>Đang hoạt động</option>
                <option value="inactive" @selected($filters['state'] === 'inactive')>Tạm ẩn</option>
            </select>

            <select name="sort" class="form-select ig-select" aria-label="Sắp xếp" data-auto-submit>
                <option value="priority" @selected($filters['sort'] === 'priority')>Thứ tự hiển thị</option>
                <option value="items" @selected($filters['sort'] === 'items')>Nhiều nguyên liệu nhất</option>
                <option value="name" @selected($filters['sort'] === 'name')>Tên A → Z</option>
                <option value="newest" @selected($filters['sort'] === 'newest')>Mới tạo gần đây</option>
            </select>

            <button class="btn btn-soft" type="submit"><i class="bi bi-funnel me-1"></i> Lọc</button>

            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('admin.ingredients.groups.index') }}">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Đặt lại
                </a>
            @endif
        </form>

        <div class="ig-result-line">
            <span>{{ $groups->count() }} nhóm nguyên liệu</span>
            @if ($hasFilters)<span>•</span><span>đang áp dụng bộ lọc</span>@endif
        </div>
    </section>

    @if ($groups->isEmpty())
        <section class="ig-panel ig-empty">
            <div class="ig-empty__icon"><i class="bi bi-collection"></i></div>
            <h2>Chưa có nhóm nguyên liệu nào</h2>
            <p>
                @if ($hasFilters)
                    Không tìm thấy nhóm phù hợp với bộ lọc hiện tại.
                @else
                    Tạo nhóm đầu tiên để phân loại trà, sữa, đường, topping…
                @endif
            </p>
            @if ($hasFilters)
                <a class="btn btn-soft" href="{{ route('admin.ingredients.groups.index') }}">Xóa bộ lọc</a>
            @else
                <a class="btn btn-brand" href="{{ route('admin.ingredients.groups.create') }}">
                    <i class="bi bi-plus-lg me-1"></i> Thêm nhóm
                </a>
            @endif
        </section>
    @else
        <div class="ig-grid">
            @foreach ($groups as $group)
                <article class="ig-card {{ $group->is_active ? '' : 'is-off' }}">
                    <header class="ig-card__head">
                        <div>
                            <h2 class="ig-card__name">{{ $group->name }}</h2>
                            <span class="ig-code">{{ $group->code }}</span>
                        </div>
                        <span class="ig-state {{ $group->is_active ? 'is-on' : 'is-off' }}">
                            <i class="bi {{ $group->is_active ? 'bi-broadcast' : 'bi-pause-circle' }}"></i>
                            {{ $group->is_active ? 'Đang bật' : 'Tạm ẩn' }}
                        </span>
                    </header>

                    @if ($group->description)
                        <p class="ig-card__desc">{{ $group->description }}</p>
                    @endif

                    <div class="ig-card__meta">
                        <span><i class="bi bi-box-seam"></i>{{ $group->ingredients_count }} nguyên liệu</span>
                        <span><i class="bi bi-sort-numeric-down"></i>Thứ tự {{ $group->sort_order }}</span>
                    </div>

                    <footer class="ig-card__foot">
                        <a class="btn btn-soft btn-sm" href="{{ route('admin.ingredients.groups.edit', $group) }}">
                            <i class="bi bi-pencil me-1"></i> Chỉnh sửa
                        </a>

                        <form method="POST" action="{{ route('admin.ingredients.groups.status', $group) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="is_active" value="{{ $group->is_active ? 0 : 1 }}">
                            <button class="btn btn-sm {{ $group->is_active ? 'btn-outline-secondary' : 'btn-outline-success' }}" type="submit">
                                <i class="bi {{ $group->is_active ? 'bi-pause-fill' : 'bi-play-fill' }} me-1"></i>
                                {{ $group->is_active ? 'Tạm ẩn' : 'Bật lại' }}
                            </button>
                        </form>

                        @if ($group->ingredients_count > 0)
                            <button class="btn btn-sm btn-ghost ig-delete ig-delete--locked" type="button" disabled
                                    title="Nhóm còn {{ $group->ingredients_count }} nguyên liệu — chuyển sang nhóm khác trước khi xóa">
                                <i class="bi bi-lock"></i>
                            </button>
                        @else
                            <button class="btn btn-sm btn-ghost ig-delete" type="button"
                                    data-bs-toggle="modal" data-bs-target="#igGroupDeleteModal"
                                    data-delete-action="{{ route('admin.ingredients.groups.destroy', $group) }}"
                                    data-delete-name="{{ $group->name }}"
                                    title="Xóa nhóm">
                                <i class="bi bi-trash3"></i>
                            </button>
                        @endif
                    </footer>
                </article>
            @endforeach
        </div>
    @endif
</div>

<div class="modal fade" id="igGroupDeleteModal" tabindex="-1" aria-labelledby="igGroupDeleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ig-modal">
            <div class="modal-body">
                <div class="ig-confirm__icon"><i class="bi bi-trash3"></i></div>
                <h2 class="ig-confirm__title" id="igGroupDeleteTitle">Xóa nhóm nguyên liệu?</h2>
                <p class="ig-confirm__text">
                    Nhóm <strong data-delete-name>này</strong> sẽ bị xóa vĩnh viễn. Nhóm còn nguyên liệu sẽ không xóa được.
                </p>
                <form method="POST" data-delete-form>
                    @csrf @method('DELETE')
                    <div class="ig-confirm__actions">
                        <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="bi bi-trash3 me-1"></i> Xóa nhóm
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
        var modal = document.getElementById('igGroupDeleteModal');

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
