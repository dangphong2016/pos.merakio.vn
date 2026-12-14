@extends('layouts.pos')

@section('title', 'Quản lý kho')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/ingredient.css') }}?v={{ filemtime(public_path('assets/css/ingredient.css')) }}">
@endpush

@section('content')
@php
    $hasFilters = $filters['q'] !== '' || $filters['state'] !== '' || $filters['sort'] !== 'name';
@endphp

<div class="pos-page ig-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-building"></i></span>
                Quản lý kho
            </h1>
            <p class="pos-subtitle">
                Danh mục kho chứa nguyên liệu và sản phẩm. Kho đang dùng xuất hiện trong phiếu nhập/xuất kho;
                kho đã có phiếu sẽ không xóa được, chỉ tạm ẩn.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('admin.stock.inventory') }}">
                <i class="bi bi-clipboard-check me-1"></i> Tồn kho
            </a>
            <a class="btn btn-brand" href="{{ route('admin.warehouses.import') }}">
                <i class="bi bi-filetype-csv me-1"></i> Nhập CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.warehouses.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Thêm kho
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
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-building"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['total'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Tổng kho</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-check2-circle"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['active'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Đang dùng</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-pause-circle"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['inactive'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Tạm ẩn</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-link-45deg"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['used'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Kho đã phát sinh phiếu</div>
            </div>
        </div>
    </div>

    <section class="ig-panel">
        <form class="ig-filters" method="GET" action="{{ route('admin.warehouses.index') }}">
            <div class="ig-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                       placeholder="Tìm theo tên, mã hoặc địa chỉ kho…" aria-label="Tìm kho">
            </div>

            <select name="state" class="form-select ig-select" aria-label="Trạng thái" data-auto-submit>
                <option value="">Mọi trạng thái</option>
                <option value="active" @selected($filters['state'] === 'active')>Đang dùng</option>
                <option value="inactive" @selected($filters['state'] === 'inactive')>Tạm ẩn</option>
                <option value="used" @selected($filters['state'] === 'used')>Đã phát sinh phiếu</option>
            </select>

            <select name="sort" class="form-select ig-select" aria-label="Sắp xếp" data-auto-submit>
                <option value="name" @selected($filters['sort'] === 'name')>Tên A → Z</option>
                <option value="code" @selected($filters['sort'] === 'code')>Mã kho</option>
                <option value="usage" @selected($filters['sort'] === 'usage')>Dùng nhiều nhất</option>
                <option value="newest" @selected($filters['sort'] === 'newest')>Mới tạo gần đây</option>
            </select>

            <button class="btn btn-soft" type="submit"><i class="bi bi-funnel me-1"></i> Lọc</button>

            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('admin.warehouses.index') }}">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Đặt lại
                </a>
            @endif
        </form>

        <div class="ig-result-line">
            <span>{{ $warehouses->count() }} kho</span>
            @if ($hasFilters)<span>•</span><span>đang áp dụng bộ lọc</span>@endif
        </div>
    </section>

    @if ($warehouses->isEmpty())
        <section class="ig-panel ig-empty">
            <div class="ig-empty__icon"><i class="bi bi-building"></i></div>
            <h2>Chưa có kho nào phù hợp</h2>
            <p>Tạo kho đầu tiên để bắt đầu nhập/xuất nguyên liệu theo từng kho.</p>
            <a class="btn btn-brand" href="{{ route('admin.warehouses.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Thêm kho
            </a>
        </section>
    @else
        <div class="ig-table-wrap">
            <div class="table-responsive">
                <table class="ig-table">
                    <thead>
                        <tr>
                            <th>Kho</th>
                            <th>Mã kho</th>
                            <th>Địa chỉ</th>
                            <th>Phát sinh phiếu</th>
                            <th>Trạng thái</th>
                            <th class="text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($warehouses as $warehouse)
                            @php
                                $usage = $warehouse->receipts_count + $warehouse->issues_count + $warehouse->movements_count;
                            @endphp
                            <tr class="{{ $warehouse->is_active ? '' : 'is-off' }}">
                                <td>
                                    <div class="ig-name">{{ $warehouse->name }}</div>
                                    @if ($warehouse->note)
                                        <div class="ig-sub">{{ $warehouse->note }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="ig-code">{{ $warehouse->code }}</span>
                                </td>
                                <td>
                                    @if ($warehouse->address)
                                        <span><i class="bi bi-geo-alt me-1"></i>{{ $warehouse->address }}</span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($usage > 0)
                                        <span class="ig-state is-on">
                                            <i class="bi bi-link-45deg"></i>
                                            {{ $warehouse->receipts_count }} nhập · {{ $warehouse->issues_count }} xuất · {{ $warehouse->movements_count }} biến động
                                        </span>
                                    @else
                                        <span class="ig-state is-off"><i class="bi bi-dash-circle"></i> Chưa dùng</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="ig-state {{ $warehouse->is_active ? 'is-on' : 'is-off' }}">
                                        <i class="bi {{ $warehouse->is_active ? 'bi-broadcast' : 'bi-pause-circle' }}"></i>
                                        {{ $warehouse->is_active ? 'Đang dùng' : 'Tạm ẩn' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="ig-actions">
                                        <a class="btn btn-sm btn-soft" href="{{ route('admin.warehouses.edit', $warehouse) }}" title="Sửa kho">
                                            <i class="bi bi-pencil"></i>
                                        </a>

                                        <form method="POST" action="{{ route('admin.warehouses.status', $warehouse) }}" class="d-inline">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="is_active" value="{{ $warehouse->is_active ? 0 : 1 }}">
                                            <button class="btn btn-sm {{ $warehouse->is_active ? 'btn-outline-secondary' : 'btn-outline-success' }}"
                                                    type="submit"
                                                    title="{{ $warehouse->is_active ? 'Tạm ẩn kho' : 'Bật lại kho' }}">
                                                <i class="bi {{ $warehouse->is_active ? 'bi-pause-fill' : 'bi-play-fill' }}"></i>
                                            </button>
                                        </form>

                                        @if ($usage > 0)
                                            <button class="btn btn-sm btn-ghost ig-delete ig-delete--locked" type="button" disabled
                                                    title="Kho đang được dùng ở phiếu nhập/xuất — không thể xóa">
                                                <i class="bi bi-lock"></i>
                                            </button>
                                        @else
                                            <button class="btn btn-sm btn-ghost ig-delete" type="button"
                                                    data-bs-toggle="modal" data-bs-target="#whDeleteModal"
                                                    data-delete-action="{{ route('admin.warehouses.destroy', $warehouse) }}"
                                                    data-delete-name="{{ $warehouse->name }}"
                                                    title="Xóa kho">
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

<div class="modal fade" id="whDeleteModal" tabindex="-1" aria-labelledby="whDeleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ig-modal">
            <div class="modal-body">
                <div class="ig-confirm__icon"><i class="bi bi-trash3"></i></div>
                <h2 class="ig-confirm__title" id="whDeleteTitle">Xóa kho?</h2>
                <p class="ig-confirm__text">
                    Kho <strong data-delete-name>này</strong> sẽ bị xóa vĩnh viễn.
                    Kho đã có phiếu nhập/xuất sẽ không xóa được.
                </p>
                <form method="POST" data-delete-form>
                    @csrf @method('DELETE')
                    <div class="ig-confirm__actions">
                        <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="bi bi-trash3 me-1"></i> Xóa kho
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
        var modal = document.getElementById('whDeleteModal');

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
