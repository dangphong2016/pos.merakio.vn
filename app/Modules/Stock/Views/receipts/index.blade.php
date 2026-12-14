@extends('layouts.pos')

@section('title', 'Phiếu nhập kho')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}?v={{ filemtime(public_path('assets/css/stock.css')) }}">
@endpush

@section('content')
@php
    $hasFilters = $filters['q'] !== '' || $filters['supplier'] > 0 || $filters['from'] !== '' || $filters['to'] !== '';
    $totalResults = $receipts->total();

    $activeParams = array_filter([
        'q' => $filters['q'] !== '' ? $filters['q'] : null,
        'supplier' => $filters['supplier'] > 0 ? $filters['supplier'] : null,
        'from' => $filters['from'] !== '' ? $filters['from'] : null,
        'to' => $filters['to'] !== '' ? $filters['to'] : null,
    ], fn ($value) => $value !== null);

    $supplierLabel = $filters['supplier'] > 0
        ? ($suppliers->firstWhere('id', $filters['supplier'])?->name ?? '#'.$filters['supplier'])
        : '';

    $dateLabel = function (string $value): string {
        try {
            return $value !== '' ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y') : '';
        } catch (\Throwable $e) {
            return $value;
        }
    };
@endphp

<div class="pos-page st-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-box-arrow-in-down"></i></span>
                Phiếu nhập kho
            </h1>
            <p class="pos-subtitle">Lịch sử nhập nguyên liệu và sản phẩm bán trực tiếp. Mỗi phiếu là chứng từ bất biến.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('admin.stock.inventory') }}">
                <i class="bi bi-boxes me-1"></i> Tồn kho
            </a>
            @if (auth()->user()?->isAdmin())
                <a class="btn btn-soft" href="{{ route('admin.stock.suppliers.index') }}">
                    <i class="bi bi-truck me-1"></i> Nhà cung cấp
                </a>
            @endif
            <a class="btn btn-brand" href="{{ route('admin.stock.receipts.import') }}">
                <i class="bi bi-filetype-csv me-1"></i> Nhập CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.stock.receipts.export', array_filter(request()->query(), fn ($value) => $value !== '' && $value !== null)) }}">
                <i class="bi bi-download me-1"></i> Xuất CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.stock.receipts.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Lập phiếu nhập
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
                <div class="stat-card__value">{{ number_format($receipts->total(), 0, ',', '.') }}</div>
                <div class="stat-card__label">Tổng phiếu nhập</div>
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
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-cash-stack"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($stats['month_amount']) }}</div>
                <div class="stat-card__label">Giá trị nhập tháng này</div>
            </div>
        </div>
    </div>

    <section class="st-panel st-filter-panel">
        <form class="st-filters" method="GET" action="{{ route('admin.stock.receipts.index') }}" data-stock-filter>
            <div class="st-filter-row">
                <div class="st-search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                           placeholder="Tìm theo mã phiếu hoặc nhà cung cấp…" aria-label="Tìm phiếu nhập"
                           data-filter-search autocomplete="off">
                    <button type="button" class="st-search__clear" data-filter-clear
                            aria-label="Xóa từ khóa" @if ($filters['q'] === '') hidden @endif>
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>

                <div class="st-filter-select">
                    <select name="supplier" class="form-select" data-auto-submit aria-label="Nhà cung cấp">
                        <option value="">Mọi nhà cung cấp</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected($filters['supplier'] === $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="st-date-range">
                    <input type="date" name="from" value="{{ $filters['from'] }}" class="form-control"
                           aria-label="Từ ngày" title="Từ ngày">
                    <span class="st-date-range__sep" aria-hidden="true"><i class="bi bi-arrow-right"></i></span>
                    <input type="date" name="to" value="{{ $filters['to'] }}" class="form-control"
                           aria-label="Đến ngày" title="Đến ngày">
                </div>

                <button class="btn btn-brand st-filter-submit" type="submit">
                    <i class="bi bi-funnel me-1"></i> Lọc
                </button>
            </div>

            <div class="st-filter-meta">
                <span class="st-result-count" aria-live="polite">
                    <i class="bi bi-receipt"></i>
                    Tìm thấy <strong>{{ number_format($totalResults, 0, ',', '.') }}</strong> phiếu nhập
                </span>

                @if ($hasFilters)
                    <span class="st-chips">
                        <span class="st-chips__label">Đang lọc:</span>

                        @if ($filters['q'] !== '')
                            <a class="st-chip" href="{{ route('admin.stock.receipts.index', array_diff_key($activeParams, ['q' => true])) }}">
                                <i class="bi bi-search"></i> “{{ \Illuminate\Support\Str::limit($filters['q'], 28) }}”
                                <span class="st-chip__x"><i class="bi bi-x"></i></span>
                            </a>
                        @endif

                        @if ($supplierLabel !== '')
                            <a class="st-chip st-chip--muted" href="{{ route('admin.stock.receipts.index', array_diff_key($activeParams, ['supplier' => true])) }}">
                                <i class="bi bi-truck"></i> {{ \Illuminate\Support\Str::limit($supplierLabel, 30) }}
                                <span class="st-chip__x"><i class="bi bi-x"></i></span>
                            </a>
                        @endif

                        @if ($filters['from'] !== '')
                            <a class="st-chip st-chip--muted" href="{{ route('admin.stock.receipts.index', array_diff_key($activeParams, ['from' => true])) }}">
                                <i class="bi bi-calendar-event"></i> Từ {{ $dateLabel($filters['from']) }}
                                <span class="st-chip__x"><i class="bi bi-x"></i></span>
                            </a>
                        @endif

                        @if ($filters['to'] !== '')
                            <a class="st-chip st-chip--muted" href="{{ route('admin.stock.receipts.index', array_diff_key($activeParams, ['to' => true])) }}">
                                <i class="bi bi-calendar-check"></i> Đến {{ $dateLabel($filters['to']) }}
                                <span class="st-chip__x"><i class="bi bi-x"></i></span>
                            </a>
                        @endif

                        <a class="st-reset-link" href="{{ route('admin.stock.receipts.index') }}">
                            <i class="bi bi-arrow-counterclockwise"></i> Đặt lại
                        </a>
                    </span>
                @endif
            </div>
        </form>
    </section>

    @if ($receipts->isEmpty())
        <section class="st-panel st-empty">
            <div class="st-empty__icon"><i class="bi bi-box-arrow-in-down"></i></div>
            <h2>{{ $hasFilters ? 'Không có phiếu nhập phù hợp' : 'Chưa có phiếu nhập nào' }}</h2>
            <p>Lập phiếu nhập đầu tiên để bắt đầu theo dõi tồn kho nguyên liệu và sản phẩm direct.</p>
            @if ($hasFilters)
                <a class="btn btn-soft" href="{{ route('admin.stock.receipts.index') }}">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Xóa bộ lọc
                </a>
            @else
                <a class="btn btn-brand" href="{{ route('admin.stock.receipts.create') }}">
                    <i class="bi bi-plus-lg me-1"></i> Lập phiếu nhập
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
                                <th>Mã phiếu</th>
                                <th>Ngày nhập</th>
                                <th>Kho</th>
                                <th>Nhà cung cấp</th>
                                <th class="text-end">Số dòng</th>
                                <th class="text-end">Tổng SL (quy đổi)</th>
                                <th class="text-end">Tổng tiền</th>
                                <th>Người lập</th>
                                <th class="text-end"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($receipts as $receipt)
                                <tr>
                                    <td><span class="st-name">{{ $receipt->code }}</span></td>
                                    <td class="st-time">{{ $receipt->receipt_date?->format('d/m/Y') }}</td>
                                    <td class="st-muted">{{ $receipt->warehouse?->name ?? '—' }}</td>
                                    <td>{{ $receipt->supplier_name }}</td>
                                    <td class="text-end">{{ number_format($receipt->items_count, 0, ',', '.') }}</td>
                                    <td class="text-end st-money">{{ \App\Modules\Ingredient\Models\Ingredient::formatQuantity($receipt->total_quantity) }}</td>
                                    <td class="text-end st-money">{{ vnd($receipt->total_amount) }}</td>
                                    <td class="st-muted">{{ $receipt->creator?->name ?? '—' }}</td>
                                    <td class="text-end">
                                        <a class="btn btn-sm btn-soft" href="{{ route('admin.stock.receipts.show', $receipt) }}">
                                            <i class="bi bi-eye"></i> Xem
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{ $receipts->links() }}
        </section>
    @endif
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/stock-filters.js') }}?v={{ filemtime(public_path('assets/js/stock-filters.js')) }}"></script>
@endpush
