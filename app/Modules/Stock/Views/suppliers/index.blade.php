@extends('layouts.pos')

@section('title', 'Nhà cung cấp')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}?v={{ filemtime(public_path('assets/css/stock.css')) }}">
@endpush

@section('content')
@php
    $hasFilters = $filters['q'] !== '' || $filters['state'] !== '';
    $totalResults = $suppliers->total();

    $activeParams = array_filter([
        'q' => $filters['q'] !== '' ? $filters['q'] : null,
        'state' => $filters['state'] !== '' ? $filters['state'] : null,
    ], fn ($value) => $value !== null);

    $stateLabels = ['active' => 'Đang hoạt động', 'inactive' => 'Tạm ngưng'];
@endphp

<div class="pos-page st-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-truck"></i></span>
                Nhà cung cấp
            </h1>
            <p class="pos-subtitle">
                Danh mục đối tác cung cấp nguyên liệu, hàng hóa. Nhà cung cấp đang bật sẽ hiện trong ô chọn khi lập phiếu nhập kho.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('admin.stock.receipts.index') }}">
                <i class="bi bi-box-arrow-in-down me-1"></i> Phiếu nhập
            </a>
            <a class="btn btn-brand" href="{{ route('admin.stock.suppliers.import') }}">
                <i class="bi bi-filetype-csv me-1"></i> Nhập CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.stock.suppliers.export', array_filter(request()->query(), fn ($value) => $value !== '' && $value !== null)) }}">
                <i class="bi bi-download me-1"></i> Xuất CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.stock.suppliers.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Thêm nhà cung cấp
            </a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show st-flash" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show st-flash" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-truck"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['total'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Tổng nhà cung cấp</div>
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
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-receipt"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['linked'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Đã có phiếu nhập</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-cash-stack"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($stats['purchase']) }}</div>
                <div class="stat-card__label">Giá trị nhập theo nhà cung cấp</div>
            </div>
        </div>
    </div>

    <section class="st-panel st-filter-panel">
        <form class="st-filters" method="GET" action="{{ route('admin.stock.suppliers.index') }}" data-stock-filter>
            <div class="st-filter-row">
                <div class="st-search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                           placeholder="Tìm theo tên, mã, người liên hệ, SĐT, email…" aria-label="Tìm nhà cung cấp"
                           data-filter-search autocomplete="off">
                    <button type="button" class="st-search__clear" data-filter-clear
                            aria-label="Xóa từ khóa" @if ($filters['q'] === '') hidden @endif>
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>

                <div class="st-filter-select">
                    <select name="state" class="form-select" data-auto-submit aria-label="Trạng thái">
                        <option value="">Mọi trạng thái</option>
                        <option value="active" @selected($filters['state'] === 'active')>Đang hoạt động</option>
                        <option value="inactive" @selected($filters['state'] === 'inactive')>Tạm ngưng</option>
                    </select>
                </div>

                <button class="btn btn-brand st-filter-submit" type="submit">
                    <i class="bi bi-funnel me-1"></i> Lọc
                </button>
            </div>

            <div class="st-filter-meta">
                <span class="st-result-count" aria-live="polite">
                    <i class="bi bi-truck"></i>
                    Tìm thấy <strong>{{ number_format($totalResults, 0, ',', '.') }}</strong> nhà cung cấp
                </span>

                @if ($hasFilters)
                    <span class="st-chips">
                        <span class="st-chips__label">Đang lọc:</span>

                        @if ($filters['q'] !== '')
                            <a class="st-chip" href="{{ route('admin.stock.suppliers.index', array_diff_key($activeParams, ['q' => true])) }}">
                                <i class="bi bi-search"></i> “{{ \Illuminate\Support\Str::limit($filters['q'], 28) }}”
                                <span class="st-chip__x"><i class="bi bi-x"></i></span>
                            </a>
                        @endif

                        @if ($filters['state'] !== '')
                            <a class="st-chip st-chip--muted" href="{{ route('admin.stock.suppliers.index', array_diff_key($activeParams, ['state' => true])) }}">
                                <i class="bi {{ $filters['state'] === 'active' ? 'bi-broadcast' : 'bi-pause-circle' }}"></i>
                                {{ $stateLabels[$filters['state']] ?? $filters['state'] }}
                                <span class="st-chip__x"><i class="bi bi-x"></i></span>
                            </a>
                        @endif

                        <a class="st-reset-link" href="{{ route('admin.stock.suppliers.index') }}">
                            <i class="bi bi-arrow-counterclockwise"></i> Đặt lại
                        </a>
                    </span>
                @endif
            </div>
        </form>
    </section>

    @if ($suppliers->isEmpty())
        <section class="st-panel st-empty">
            <div class="st-empty__icon"><i class="bi bi-truck"></i></div>
            <h2>{{ $hasFilters ? 'Không có nhà cung cấp phù hợp' : 'Chưa có nhà cung cấp nào' }}</h2>
            <p>
                @if ($hasFilters)
                    Không tìm thấy nhà cung cấp phù hợp với bộ lọc hiện tại.
                @else
                    Thêm nhà cung cấp đầu tiên để chọn nhanh khi lập phiếu nhập kho.
                @endif
            </p>
            @if ($hasFilters)
                <a class="btn btn-soft" href="{{ route('admin.stock.suppliers.index') }}">Xóa bộ lọc</a>
            @else
                <a class="btn btn-brand" href="{{ route('admin.stock.suppliers.create') }}">
                    <i class="bi bi-plus-lg me-1"></i> Thêm nhà cung cấp
                </a>
            @endif
        </section>
    @else
        <section class="st-panel">
            <div class="st-table-wrap">
                <div class="table-responsive">
                    <table class="st-table">
                        <thead>
                            <tr>
                                <th>Nhà cung cấp</th>
                                <th>Liên hệ</th>
                                <th>Địa chỉ</th>
                                <th class="text-end">Phiếu nhập</th>
                                <th class="text-end">Tổng giá trị nhập</th>
                                <th>Trạng thái</th>
                                <th class="text-end">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($suppliers as $supplier)
                                <tr class="{{ $supplier->is_active ? '' : 'st-muted' }}">
                                    <td>
                                        <div class="st-name">{{ $supplier->name }}</div>
                                        <span class="st-code">{{ $supplier->code }}</span>
                                    </td>
                                    <td>
                                        @if ($supplier->contact_person)
                                            <div>{{ $supplier->contact_person }}</div>
                                        @endif
                                        @if ($supplier->phone)
                                            <div class="st-muted" style="font-size:.78rem">
                                                <i class="bi bi-telephone"></i> {{ $supplier->phone }}
                                            </div>
                                        @endif
                                        @if ($supplier->email)
                                            <div class="st-muted" style="font-size:.78rem">
                                                <i class="bi bi-envelope"></i> {{ $supplier->email }}
                                            </div>
                                        @endif
                                        @unless ($supplier->contact_person || $supplier->phone || $supplier->email)
                                            <span class="st-muted">—</span>
                                        @endunless
                                    </td>
                                    <td class="st-muted">{{ $supplier->address ?: '—' }}</td>
                                    <td class="text-end st-money">{{ number_format($supplier->receipts_count, 0, ',', '.') }}</td>
                                    <td class="text-end st-money">
                                        {{ $supplier->receipts_sum_total_amount ? vnd($supplier->receipts_sum_total_amount) : '—' }}
                                    </td>
                                    <td>
                                        <span class="st-badge {{ $supplier->is_active ? 'st-badge--ok' : 'st-badge--muted' }}">
                                            <i class="bi {{ $supplier->is_active ? 'bi-broadcast' : 'bi-pause-circle' }}"></i>
                                            {{ $supplier->is_active ? 'Đang bật' : 'Tạm ngưng' }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="st-actions">
                                            <a class="btn btn-soft btn-sm" href="{{ route('admin.stock.suppliers.edit', $supplier) }}">
                                                <i class="bi bi-pencil me-1"></i> Sửa
                                            </a>

                                            <form method="POST" action="{{ route('admin.stock.suppliers.status', $supplier) }}">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="is_active" value="{{ $supplier->is_active ? 0 : 1 }}">
                                                <button class="btn btn-sm {{ $supplier->is_active ? 'btn-outline-secondary' : 'btn-outline-success' }}" type="submit">
                                                    <i class="bi {{ $supplier->is_active ? 'bi-pause-fill' : 'bi-play-fill' }}"></i>
                                                </button>
                                            </form>

                                            @if ($supplier->receipts_count > 0)
                                                <button class="btn btn-sm btn-ghost" type="button" disabled
                                                        title="Đã có {{ $supplier->receipts_count }} phiếu nhập — tạm ngưng thay vì xóa">
                                                    <i class="bi bi-lock"></i>
                                                </button>
                                            @else
                                                <button class="btn btn-sm btn-ghost" type="button"
                                                        data-bs-toggle="modal" data-bs-target="#stSupplierDeleteModal"
                                                        data-delete-action="{{ route('admin.stock.suppliers.destroy', $supplier) }}"
                                                        data-delete-name="{{ $supplier->name }}"
                                                        title="Xóa nhà cung cấp">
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

            @if ($suppliers->hasPages())
                <div class="mt-3">{{ $suppliers->links() }}</div>
            @endif
        </section>
    @endif
</div>

<div class="modal fade" id="stSupplierDeleteModal" tabindex="-1" aria-labelledby="stSupplierDeleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body text-center">
                <div class="st-empty__icon"><i class="bi bi-trash3"></i></div>
                <h2 class="h5 mt-1" id="stSupplierDeleteTitle">Xóa nhà cung cấp?</h2>
                <p class="st-muted">
                    Nhà cung cấp <strong data-delete-name>này</strong> sẽ bị xóa vĩnh viễn.
                    Nhà cung cấp đã có phiếu nhập kho không xóa được — hãy tạm ngưng thay vì xóa.
                </p>
                <form method="POST" data-delete-form>
                    @csrf @method('DELETE')
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="bi bi-trash3 me-1"></i> Xóa
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/stock-filters.js') }}?v={{ filemtime(public_path('assets/js/stock-filters.js')) }}"></script>
<script>
    (function () {
        var modal = document.getElementById('stSupplierDeleteModal');

        if (modal) {
            modal.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                if (!button) return;

                modal.querySelector('[data-delete-form]').setAttribute('action', button.dataset.deleteAction);
                modal.querySelector('[data-delete-name]').textContent = button.dataset.deleteName || 'Này';
            });
        }

    })();
</script>
@endpush
