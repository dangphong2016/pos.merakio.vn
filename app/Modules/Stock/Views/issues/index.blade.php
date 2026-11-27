@extends('layouts.pos')

@section('title', 'Phiếu xuất kho')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}?v={{ filemtime(public_path('assets/css/stock.css')) }}">
@endpush

@section('content')
@php
    $hasFilters = $filters['q'] !== '' || $filters['reason'] !== '' || $filters['from'] !== '' || $filters['to'] !== '';
@endphp

<div class="pos-page st-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-box-arrow-up"></i></span>
                Phiếu xuất kho
            </h1>
            <p class="pos-subtitle">Hao hụt, hết hạn, dùng nội bộ. Xuất do bán hàng được ghi tự động trong nhật ký kho.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('admin.stock.inventory') }}">
                <i class="bi bi-boxes me-1"></i> Tồn kho
            </a>
            <a class="btn btn-brand" href="{{ route('admin.stock.issues.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Lập phiếu xuất
            </a>
        </div>
    </div>

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show st-flash" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-receipt"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($issues->total(), 0, ',', '.') }}</div>
                <div class="stat-card__label">Tổng phiếu xuất</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-calendar-month"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['month_count'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Phiếu tháng này</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-red-soft);color:var(--pos-red)"><i class="bi bi-cash-stack"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($stats['month_amount']) }}</div>
                <div class="stat-card__label">Giá trị hao hụt tháng này</div>
            </div>
        </div>
    </div>

    <section class="st-panel">
        <form class="st-filters" method="GET" action="{{ route('admin.stock.issues.index') }}">
            <div class="st-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                       placeholder="Tìm theo mã phiếu hoặc ghi chú…" aria-label="Tìm phiếu xuất">
            </div>

            <select name="reason" class="form-select" data-auto-submit aria-label="Lý do xuất">
                <option value="">Mọi lý do</option>
                @foreach ($reasons as $value => $label)
                    <option value="{{ $value }}" @selected($filters['reason'] === $value)>{{ $label }}</option>
                @endforeach
            </select>

            <input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" aria-label="Từ ngày">
            <input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" aria-label="Đến ngày">

            <button class="btn btn-soft" type="submit"><i class="bi bi-funnel me-1"></i> Lọc</button>

            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('admin.stock.issues.index') }}">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Đặt lại
                </a>
            @endif
        </form>
    </section>

    @if ($issues->isEmpty())
        <section class="st-panel st-empty">
            <div class="st-empty__icon"><i class="bi bi-box-arrow-up"></i></div>
            <h2>Chưa có phiếu xuất nào</h2>
            <p>Phiếu xuất dùng cho hao hụt, hết hạn hoặc dùng nội bộ. Bán hàng đã tự trừ kho khi thanh toán.</p>
            <a class="btn btn-brand" href="{{ route('admin.stock.issues.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Lập phiếu xuất
            </a>
        </section>
    @else
        <section class="st-panel">
            <div class="st-table-wrap">
                <div class="table-responsive">
                    <table class="st-table">
                        <thead>
                            <tr>
                                <th>Mã phiếu</th>
                                <th>Ngày xuất</th>
                                <th>Kho</th>
                                <th>Lý do</th>
                                <th class="text-end">Số dòng</th>
                                <th class="text-end">Tổng SL (quy đổi)</th>
                                <th class="text-end">Giá trị</th>
                                <th>Người lập</th>
                                <th class="text-end"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($issues as $issue)
                                <tr>
                                    <td><span class="st-name">{{ $issue->code }}</span></td>
                                    <td class="st-time">{{ $issue->issue_date?->format('d/m/Y') }}</td>
                                    <td class="st-muted">{{ $issue->warehouse?->name ?? '—' }}</td>
                                    <td><span class="st-badge st-badge--muted">{{ $issue->reason_label }}</span></td>
                                    <td class="text-end">{{ number_format($issue->items_count, 0, ',', '.') }}</td>
                                    <td class="text-end st-money">{{ \App\Modules\Ingredient\Models\Ingredient::formatQuantity($issue->total_quantity) }}</td>
                                    <td class="text-end st-money">{{ vnd($issue->total_amount) }}</td>
                                    <td class="st-muted">{{ $issue->creator?->name ?? '—' }}</td>
                                    <td class="text-end">
                                        <a class="btn btn-sm btn-soft" href="{{ route('admin.stock.issues.show', $issue) }}">
                                            <i class="bi bi-eye"></i> Xem
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{ $issues->links() }}
        </section>
    @endif
</div>
@endsection

@push('scripts')
<script>
    (function () {
        document.querySelectorAll('[data-auto-submit]').forEach(function (select) {
            select.addEventListener('change', function () {
                var form = select.closest('form');
                if (form) form.submit();
            });
        });
    })();
</script>
@endpush
