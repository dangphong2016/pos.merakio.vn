@extends('layouts.pos')

@section('title', 'Danh sách bàn')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/dining.css') }}?v={{ filemtime(public_path('assets/css/dining.css')) }}">
@endpush

@section('content')
@php
    $hasFilters = $filters['q'] !== '' || $filters['area'] > 0 || $filters['status'] !== '' || $filters['active'] !== '';
@endphp

<div class="pos-page dn-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-grid-3x3-gap"></i></span>
                Danh sách bàn
            </h1>
            <p class="pos-subtitle">Sức chứa, trạng thái, mã QR và thứ tự hiển thị của từng bàn.</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-soft" href="{{ route('admin.dining.index') }}">
                <i class="bi bi-diagram-3 me-1"></i> Sơ đồ bàn
            </a>
            <a class="btn btn-soft" href="{{ route('admin.dining.qr') }}">
                <i class="bi bi-qr-code me-1"></i> In mã QR
            </a>
            <a class="btn btn-soft" href="{{ route('admin.dining.tables.import') }}">
                <i class="bi bi-filetype-csv me-1"></i> Nhập CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.dining.tables.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Thêm bàn
            </a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show dn-flash" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show dn-flash" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ $errors->first() }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-grid-3x3-gap"></i></div>
            <div>
                <div class="stat-card__value">{{ $stats['total'] }}</div>
                <div class="stat-card__label">Tổng số bàn</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-check2-circle"></i></div>
            <div>
                <div class="stat-card__value">{{ $stats['active'] }}</div>
                <div class="stat-card__label">Đang hoạt động</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-person"></i></div>
            <div>
                <div class="stat-card__value">{{ $stats['capacity'] }}</div>
                <div class="stat-card__label">Tổng sức chứa</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-people"></i></div>
            <div>
                <div class="stat-card__value">{{ $stats['occupied'] }}</div>
                <div class="stat-card__label">Bàn có khách</div>
            </div>
        </div>
    </div>

    <section class="dn-panel">
        <form class="dn-filters" method="GET" action="{{ route('admin.dining.tables.index') }}">
            <div class="dn-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                       placeholder="Tìm bàn theo tên hoặc mã…" aria-label="Tìm bàn">
            </div>

            <select name="area" class="form-select dn-select" aria-label="Khu vực" data-auto-submit>
                <option value="">Mọi khu vực</option>
                @foreach ($areas as $area)
                    <option value="{{ $area->id }}" @selected($filters['area'] === $area->id)>{{ $area->name }}</option>
                @endforeach
            </select>

            <select name="status" class="form-select dn-select" aria-label="Trạng thái" data-auto-submit>
                <option value="">Mọi trạng thái</option>
                <option value="available" @selected($filters['status'] === 'available')>Bàn trống</option>
                <option value="reserved" @selected($filters['status'] === 'reserved')>Đặt trước</option>
            </select>

            <select name="active" class="form-select dn-select" aria-label="Hiển thị" data-auto-submit>
                <option value="">Bật và ẩn</option>
                <option value="1" @selected($filters['active'] === '1')>Đang hoạt động</option>
                <option value="0" @selected($filters['active'] === '0')>Tạm ẩn</option>
            </select>

            <button class="btn btn-soft" type="submit"><i class="bi bi-funnel me-1"></i> Lọc</button>

            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('admin.dining.tables.index') }}">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Đặt lại
                </a>
            @endif
        </form>

        <div class="dn-result-line">{{ $tables->total() }} bàn</div>
    </section>

    @if ($tables->isEmpty())
        <section class="dn-empty">
            <div class="dn-empty__icon"><i class="bi bi-grid-3x3-gap"></i></div>
            <h2>Chưa có bàn phù hợp</h2>
            <p>{{ $hasFilters ? 'Thử xóa bộ lọc để xem tất cả bàn.' : 'Thêm bàn đầu tiên để bắt đầu bán hàng tại bàn.' }}</p>
            @if ($hasFilters)
                <a class="btn btn-soft" href="{{ route('admin.dining.tables.index') }}">Xóa bộ lọc</a>
            @else
                <a class="btn btn-brand" href="{{ route('admin.dining.tables.create') }}">
                    <i class="bi bi-plus-lg me-1"></i> Thêm bàn
                </a>
            @endif
        </section>
    @else
        <div class="dn-tablewrap">
            <table class="dn-table">
                <thead>
                    <tr>
                        <th>Bàn</th>
                        <th>Khu vực</th>
                        <th class="text-center">Sức chứa</th>
                        <th>Trạng thái</th>
                        <th>Đơn đang mở</th>
                        <th class="text-center">QR</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tables as $table)
                        @php $openOrder = $table->openOrder; @endphp
                        <tr class="{{ $table->is_active ? '' : 'is-off' }}">
                            <td>
                                <div class="dn-table__name">{{ $table->name }}</div>
                                <div class="dn-table__sub"><span class="dn-code">{{ $table->table_code }}</span> · thứ tự {{ $table->sort_order }}</div>
                            </td>
                            <td>{{ $table->area?->name ?? '—' }}</td>
                            <td class="text-center">{{ $table->capacity }}</td>
                            <td>
                                @if ($openOrder)
                                    <span class="dn-pill dn-pill--amber"><i class="bi bi-people"></i> Đang có khách</span>
                                @elseif ($table->status === 'reserved')
                                    <span class="dn-pill dn-pill--violet"><i class="bi bi-bookmark-star"></i> Đặt trước</span>
                                @else
                                    <span class="dn-pill dn-pill--green"><i class="bi bi-check2-circle"></i> Bàn trống</span>
                                @endif
                                @unless ($table->is_active)
                                    <span class="dn-pill dn-pill--muted">Tạm ẩn</span>
                                @endunless
                            </td>
                            <td>
                                @if ($openOrder)
                                    <a class="dn-orderlink" href="{{ route('order.edit', $openOrder) }}">
                                        <i class="bi {{ $openOrder->source === 'qr' ? 'bi-qr-code-scan' : 'bi-receipt' }}"></i>
                                        {{ $openOrder->code }} · {{ vnd($openOrder->total) }}
                                    </a>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="text-center">
                                @if ($table->qr_token)
                                    <span class="dn-pill dn-pill--green"><i class="bi bi-qr-code"></i> Có</span>
                                @else
                                    <span class="dn-pill dn-pill--muted">Chưa</span>
                                @endif
                            </td>
                            <td>
                                <div class="dn-actions">
                                    <a class="dn-icon" href="{{ route('admin.dining.tables.edit', $table) }}" title="Sửa bàn">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <a class="dn-icon" href="{{ route('admin.dining.qr', ['area' => $table->area_id]) }}#table-{{ $table->id }}" title="In mã QR">
                                        <i class="bi bi-qr-code"></i>
                                    </a>
                                    @if (! $openOrder)
                                        <form method="POST" action="{{ route('admin.dining.tables.status', $table) }}">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="status" value="{{ $table->status === 'reserved' ? 'available' : 'reserved' }}">
                                            <button class="dn-icon" type="submit"
                                                    title="{{ $table->status === 'reserved' ? 'Bỏ đặt trước' : 'Đánh dấu đặt trước' }}">
                                                <i class="bi {{ $table->status === 'reserved' ? 'bi-bookmark-dash' : 'bi-bookmark-star' }}"></i>
                                            </button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('admin.dining.tables.active', $table) }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="is_active" value="{{ $table->is_active ? 0 : 1 }}">
                                        <button class="dn-icon" type="submit" {{ $openOrder ? 'disabled' : '' }}
                                                title="{{ $table->is_active ? 'Tạm ẩn bàn' : 'Bật lại bàn' }}">
                                            <i class="bi {{ $table->is_active ? 'bi-eye-slash' : 'bi-eye' }}"></i>
                                        </button>
                                    </form>
                                    <button class="dn-icon dn-icon--danger" type="button" title="Xóa bàn"
                                            data-confirm-delete
                                            data-action="{{ route('admin.dining.tables.destroy', $table) }}"
                                            data-name="{{ $table->name }}"
                                            data-code="{{ $table->table_code }}"
                                            data-meta="{{ $table->area?->name ?? 'Chưa xếp khu vực' }} · {{ $table->capacity }} chỗ"
                                            data-note="Bàn sẽ bị xoá khỏi sơ đồ và danh sách bàn."
                                            data-warn="Bàn đã có đơn trong lịch sử sẽ không xoá được — hãy dùng “Tạm ẩn” để giữ báo cáo.">
                                        <i class="bi bi-trash3"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $tables->links() }}
    @endif
</div>

@include('layouts.partials.confirm-delete-modal')
@endsection

@push('scripts')
<script>
    document.querySelectorAll('[data-auto-submit]').forEach(function (select) {
        select.addEventListener('change', function () {
            if (select.form) select.form.submit();
        });
    });
</script>
@endpush
