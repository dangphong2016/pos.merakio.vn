@extends('layouts.pos')

@section('title', 'Đơn vị tính')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/ingredient.css') }}?v={{ filemtime(public_path('assets/css/ingredient.css')) }}">
@endpush

@section('content')
@php
    $hasFilters = $filters['q'] !== '' || $filters['type'] !== '' || $filters['sort'] !== 'type';
@endphp

<div class="pos-page ig-page">
    <a class="ig-back" href="{{ route('admin.ingredients.index') }}">
        <i class="bi bi-arrow-left"></i> Danh sách nguyên liệu
    </a>

    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-rulers"></i></span>
                Đơn vị tính
            </h1>
            <p class="pos-subtitle">
                Danh mục đơn vị dùng chung: gram, kilogram, ml, lít, hộp, bao… Mỗi nguyên liệu chọn một đơn vị cơ sở
                và khai báo thêm các đơn vị quy đổi.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('admin.ingredients.index') }}">
                <i class="bi bi-box-seam me-1"></i> Nguyên liệu
            </a>
            <a class="btn btn-brand" href="{{ route('admin.ingredients.units.import') }}">
                <i class="bi bi-filetype-csv me-1"></i> Nhập CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.ingredients.units.export', array_filter(request()->query(), fn ($value) => $value !== '' && $value !== null)) }}">
                <i class="bi bi-download me-1"></i> Xuất CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.ingredients.units.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Thêm đơn vị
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
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-rulers"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['total'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Tổng đơn vị</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-diagram-3"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['types'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Nhóm đo</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-link-45deg"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['links'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Dòng quy đổi nguyên liệu</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-inbox"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['unused'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Đơn vị chưa dùng</div>
            </div>
        </div>
    </div>

    <section class="ig-panel">
        <form class="ig-filters" method="GET" action="{{ route('admin.ingredients.units.index') }}">
            <div class="ig-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                       placeholder="Tìm theo tên hoặc ký hiệu…" aria-label="Tìm đơn vị tính">
            </div>

            <select name="type" class="form-select ig-select" aria-label="Nhóm đo" data-auto-submit>
                <option value="">Mọi nhóm đo</option>
                @foreach ($types as $typeKey => $typeLabel)
                    <option value="{{ $typeKey }}" @selected($filters['type'] === $typeKey)>{{ $typeLabel }}</option>
                @endforeach
            </select>

            <select name="sort" class="form-select ig-select" aria-label="Sắp xếp" data-auto-submit>
                <option value="type" @selected($filters['sort'] === 'type')>Theo nhóm đo</option>
                <option value="name" @selected($filters['sort'] === 'name')>Tên A → Z</option>
                <option value="usage" @selected($filters['sort'] === 'usage')>Dùng nhiều nhất</option>
                <option value="newest" @selected($filters['sort'] === 'newest')>Mới tạo gần đây</option>
            </select>

            <button class="btn btn-soft" type="submit"><i class="bi bi-funnel me-1"></i> Lọc</button>

            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('admin.ingredients.units.index') }}">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Đặt lại
                </a>
            @endif
        </form>

        <div class="ig-result-line">
            <span>{{ $units->count() }} đơn vị</span>
            @if ($hasFilters)<span>•</span><span>đang áp dụng bộ lọc</span>@endif
        </div>
    </section>

    @if ($units->isEmpty())
        <section class="ig-panel ig-empty">
            <div class="ig-empty__icon"><i class="bi bi-rulers"></i></div>
            <h2>Chưa có đơn vị nào phù hợp</h2>
            <p>Thêm đơn vị cơ sở như gram, ml hoặc đơn vị đóng gói như bao, thùng.</p>
            <a class="btn btn-brand" href="{{ route('admin.ingredients.units.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Thêm đơn vị
            </a>
        </section>
    @else
        <div class="ig-table-wrap">
            <div class="table-responsive">
                <table class="ig-table">
                    <thead>
                        <tr>
                            <th>Đơn vị</th>
                            <th>Ký hiệu</th>
                            <th>Nhóm đo</th>
                            <th>Đang dùng</th>
                            <th class="text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($units as $unit)
                            @php
                                $usage = $unit->ingredients_count + $unit->ingredient_units_count;
                            @endphp
                            <tr>
                                <td>
                                    <div class="ig-name">{{ $unit->name }}</div>
                                </td>
                                <td>
                                    <span class="ig-code">{{ $unit->symbol }}</span>
                                </td>
                                <td>
                                    <span class="ig-group-chip">{{ $unit->type_label }}</span>
                                </td>
                                <td>
                                    @if ($usage > 0)
                                        <span class="ig-state is-on">
                                            <i class="bi bi-link-45deg"></i>
                                            {{ $unit->ingredients_count }} nguyên liệu · {{ $unit->ingredient_units_count }} quy đổi
                                        </span>
                                    @else
                                        <span class="ig-state is-off"><i class="bi bi-dash-circle"></i> Chưa dùng</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="ig-actions">
                                        <a class="btn btn-sm btn-soft" href="{{ route('admin.ingredients.units.edit', $unit) }}">
                                            <i class="bi bi-pencil"></i>
                                        </a>

                                        @if ($usage > 0)
                                            <button class="btn btn-sm btn-ghost ig-delete ig-delete--locked" type="button" disabled
                                                    title="Đơn vị đang được nguyên liệu sử dụng — không thể xóa">
                                                <i class="bi bi-lock"></i>
                                            </button>
                                        @else
                                            <button class="btn btn-sm btn-ghost ig-delete" type="button"
                                                    data-bs-toggle="modal" data-bs-target="#igUnitDeleteModal"
                                                    data-delete-action="{{ route('admin.ingredients.units.destroy', $unit) }}"
                                                    data-delete-name="{{ $unit->display_name }}"
                                                    title="Xóa đơn vị">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>

<div class="modal fade" id="igUnitDeleteModal" tabindex="-1" aria-labelledby="igUnitDeleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ig-modal">
            <div class="modal-body">
                <div class="ig-confirm__icon"><i class="bi bi-trash3"></i></div>
                <h2 class="ig-confirm__title" id="igUnitDeleteTitle">Xóa đơn vị tính?</h2>
                <p class="ig-confirm__text">
                    Đơn vị <strong data-delete-name>này</strong> sẽ bị xóa vĩnh viễn.
                    Đơn vị đang được nguyên liệu hoặc công thức sử dụng sẽ không xóa được.
                </p>
                <form method="POST" data-delete-form>
                    @csrf @method('DELETE')
                    <div class="ig-confirm__actions">
                        <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="bi bi-trash3 me-1"></i> Xóa đơn vị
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
        var modal = document.getElementById('igUnitDeleteModal');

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
