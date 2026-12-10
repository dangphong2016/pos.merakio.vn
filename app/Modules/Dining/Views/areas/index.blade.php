@extends('layouts.pos')

@section('title', 'Khu vực bàn')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/dining.css') }}?v={{ filemtime(public_path('assets/css/dining.css')) }}">
@endpush

@section('content')
@php
    $hasFilters = $filters['q'] !== '' || $filters['status'] !== '';
@endphp

<div class="pos-page dn-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-diagram-3"></i></span>
                Khu vực bàn
            </h1>
            <p class="pos-subtitle">
                Khu vực gom các bàn theo không gian (tầng trệt, tầng lầu, sân vườn…). Tạm ẩn khu vực sẽ ẩn toàn bộ bàn bên trong khỏi menu QR.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-soft" href="{{ route('admin.dining.index') }}">
                <i class="bi bi-grid-3x3-gap me-1"></i> Sơ đồ bàn
            </a>
            <a class="btn btn-soft" href="{{ route('admin.dining.areas.import') }}">
                <i class="bi bi-filetype-csv me-1"></i> Nhập CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.dining.areas.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Tạo khu vực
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

    <section class="dn-panel">
        <form class="dn-filters" method="GET" action="{{ route('admin.dining.areas.index') }}">
            <div class="dn-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                       placeholder="Tìm khu vực theo tên hoặc mã…" aria-label="Tìm khu vực">
            </div>

            <select name="status" class="form-select dn-select" aria-label="Trạng thái" data-auto-submit>
                <option value="">Mọi trạng thái</option>
                <option value="active" @selected($filters['status'] === 'active')>Đang dùng</option>
                <option value="inactive" @selected($filters['status'] === 'inactive')>Tạm ẩn</option>
            </select>

            <button class="btn btn-soft" type="submit"><i class="bi bi-funnel me-1"></i> Lọc</button>

            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('admin.dining.areas.index') }}">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Đặt lại
                </a>
            @endif
        </form>

        <div class="dn-result-line">{{ $areas->count() }} khu vực</div>
    </section>

    @if ($areas->isEmpty())
        <section class="dn-empty">
            <div class="dn-empty__icon"><i class="bi bi-diagram-3"></i></div>
            <h2>Chưa có khu vực phù hợp</h2>
            <p>{{ $hasFilters ? 'Thử xóa bộ lọc để xem tất cả khu vực.' : 'Tạo khu vực đầu tiên để bắt đầu xếp bàn.' }}</p>
            @if ($hasFilters)
                <a class="btn btn-soft" href="{{ route('admin.dining.areas.index') }}">Xóa bộ lọc</a>
            @else
                <a class="btn btn-brand" href="{{ route('admin.dining.areas.create') }}">
                    <i class="bi bi-plus-lg me-1"></i> Tạo khu vực
                </a>
            @endif
        </section>
    @else
        <div class="dn-tablewrap">
            <table class="dn-table">
                <thead>
                    <tr>
                        <th>Khu vực</th>
                        <th>Mã</th>
                        <th class="text-center">Số bàn</th>
                        <th class="text-center">Đơn đang mở</th>
                        <th class="text-center">Thứ tự</th>
                        <th>Trạng thái</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($areas as $area)
                        <tr class="{{ $area->isActive() ? '' : 'is-off' }}">
                            <td>
                                <div class="dn-table__name">{{ $area->name }}</div>
                                <div class="dn-table__sub">{{ $area->active_tables_count }}/{{ $area->tables_count }} bàn đang hoạt động</div>
                            </td>
                            <td><span class="dn-code">{{ $area->code }}</span></td>
                            <td class="text-center">{{ $area->tables_count }}</td>
                            <td class="text-center">
                                @if (($openByArea[$area->id] ?? 0) > 0)
                                    <span class="dn-pill dn-pill--amber">{{ $openByArea[$area->id] }}</span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="text-center">{{ $area->sort_order }}</td>
                            <td>
                                <span class="dn-pill dn-pill--{{ $area->isActive() ? 'green' : 'muted' }}">
                                    {{ $area->isActive() ? 'Đang dùng' : 'Tạm ẩn' }}
                                </span>
                            </td>
                            <td>
                                <div class="dn-actions">
                                    <a class="dn-icon" href="{{ route('admin.dining.areas.edit', $area) }}" title="Sửa khu vực">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <form method="POST" action="{{ route('admin.dining.areas.toggle', $area) }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="status" value="{{ $area->isActive() ? 'inactive' : 'active' }}">
                                        <button class="dn-icon" type="submit"
                                                title="{{ $area->isActive() ? 'Tạm ẩn khu vực' : 'Bật lại khu vực' }}">
                                            <i class="bi {{ $area->isActive() ? 'bi-eye-slash' : 'bi-eye' }}"></i>
                                        </button>
                                    </form>

                                    @if ($area->tables_count === 0)
                                        <button class="dn-icon dn-icon--danger" type="button" title="Xóa khu vực"
                                                data-confirm-delete
                                                data-action="{{ route('admin.dining.areas.destroy', $area) }}"
                                                data-name="{{ $area->name }}"
                                                data-code="{{ $area->code }}"
                                                data-meta="{{ $area->tables_count }} bàn · thứ tự {{ $area->sort_order }}"
                                                data-note="Khu vực sẽ bị xoá và khỏi menu QR."
                                                data-warn="Khu vực còn bàn sẽ không xoá được — hãy chuyển hoặc xoá các bàn trước.">
                                            <i class="bi bi-trash3"></i>
                                        </button>
                                    @else
                                        <button class="dn-icon" type="button" disabled
                                                title="Còn {{ $area->tables_count }} bàn — không thể xóa">
                                            <i class="bi bi-lock"></i>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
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
