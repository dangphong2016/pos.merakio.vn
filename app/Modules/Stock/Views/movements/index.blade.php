@extends('layouts.pos')

@section('title', 'Nhật ký biến động kho')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}?v={{ filemtime(public_path('assets/css/stock.css')) }}">
@endpush

@section('content')
@php
    $hasFilters = $filters['q'] !== '' || $filters['item_type'] !== '' || $filters['source'] !== ''
        || $filters['direction'] !== '' || $filters['item_id'] > 0
        || $filters['from'] !== '' || $filters['to'] !== '';

    $totalResults = $movements->total();

    $activeParams = array_filter([
        'q' => $filters['q'] !== '' ? $filters['q'] : null,
        'item_type' => $filters['item_type'] !== '' ? $filters['item_type'] : null,
        'source' => $filters['source'] !== '' ? $filters['source'] : null,
        'direction' => $filters['direction'] !== '' ? $filters['direction'] : null,
        'item_id' => $filters['item_id'] > 0 ? $filters['item_id'] : null,
        'from' => $filters['from'] !== '' ? $filters['from'] : null,
        'to' => $filters['to'] !== '' ? $filters['to'] : null,
    ], fn ($value) => $value !== null);

    $itemTypeLabels = ['ingredient' => 'Nguyên liệu', 'product' => 'Sản phẩm'];
    $directionLabels = ['in' => 'Chỉ nhập', 'out' => 'Chỉ xuất'];
    $sourceLabel = $sources[$filters['source']]['label'] ?? $filters['source'];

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
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-journal-text"></i></span>
                Nhật ký biến động kho
            </h1>
            <p class="pos-subtitle">
                Mỗi dòng là một thay đổi tồn của đúng một mặt hàng, kèm số dư sau giao dịch.
                Không sửa/xóa được — đây là sổ kho chuẩn để đối soát.
            </p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('admin.stock.inventory') }}">
                <i class="bi bi-boxes me-1"></i> Tồn kho
            </a>
            <a class="btn btn-soft" href="{{ route('admin.stock.receipts.index') }}">
                <i class="bi bi-box-arrow-in-down me-1"></i> Phiếu nhập
            </a>
            <a class="btn btn-soft" href="{{ route('admin.stock.issues.index') }}">
                <i class="bi bi-box-arrow-up me-1"></i> Phiếu xuất
            </a>
            <a class="btn btn-brand" href="{{ route('admin.stock.movements.export', array_filter(request()->query(), fn ($value) => $value !== '' && $value !== null)) }}">
                <i class="bi bi-download me-1"></i> Xuất CSV
            </a>
        </div>
    </div>

    @if ($highlight)
        <div class="alert alert-info st-flash d-flex align-items-center justify-content-between flex-wrap gap-2" role="alert">
            <span><i class="bi bi-funnel-fill me-2"></i>Đang xem biến động của <strong>{{ $highlight }}</strong>.</span>
            <a class="btn btn-sm btn-soft" href="{{ route('admin.stock.movements.index') }}">Bỏ lọc mặt hàng</a>
        </div>
    @endif

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-activity"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['today_count'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Giao dịch hôm nay</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-arrow-down-circle"></i></div>
            <div>
                <div class="stat-card__value">{{ \App\Modules\Ingredient\Models\Ingredient::formatQuantity($stats['today_in']) }}</div>
                <div class="stat-card__label">Tổng nhập hôm nay (quy đổi)</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-red-soft);color:var(--pos-red)"><i class="bi bi-arrow-up-circle"></i></div>
            <div>
                <div class="stat-card__value">{{ \App\Modules\Ingredient\Models\Ingredient::formatQuantity($stats['today_out']) }}</div>
                <div class="stat-card__label">Tổng xuất hôm nay (quy đổi)</div>
            </div>
        </div>
    </div>

    <section class="st-panel st-filter-panel">
        <form class="st-filters" method="GET" action="{{ route('admin.stock.movements.index') }}" data-stock-filter>
            <input type="hidden" name="item_id" value="{{ $filters['item_id'] ?: '' }}">

            <div class="st-filter-row">
                <div class="st-search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                           placeholder="Tìm theo tên/mã hàng, mã chứng từ…" aria-label="Tìm biến động"
                           data-filter-search autocomplete="off">
                    <button type="button" class="st-search__clear" data-filter-clear
                            aria-label="Xóa từ khóa" @if ($filters['q'] === '') hidden @endif>
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>

                <div class="st-filter-select">
                    <select name="item_type" class="form-select" data-auto-submit aria-label="Loại hàng">
                        <option value="">Mọi loại hàng</option>
                        <option value="ingredient" @selected($filters['item_type'] === 'ingredient')>Nguyên liệu</option>
                        <option value="product" @selected($filters['item_type'] === 'product')>Sản phẩm</option>
                    </select>
                </div>

                <div class="st-filter-select">
                    <select name="source" class="form-select" data-auto-submit aria-label="Nguồn">
                        <option value="">Mọi nguồn</option>
                        @foreach ($sources as $key => $source)
                            <option value="{{ $key }}" @selected($filters['source'] === $key)>{{ $source['label'] }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="st-filter-select">
                    <select name="direction" class="form-select" data-auto-submit aria-label="Chiều">
                        <option value="">Nhập &amp; xuất</option>
                        <option value="in" @selected($filters['direction'] === 'in')>Chỉ nhập</option>
                        <option value="out" @selected($filters['direction'] === 'out')>Chỉ xuất</option>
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
                    <i class="bi bi-journal-text"></i>
                    Tìm thấy <strong>{{ number_format($totalResults, 0, ',', '.') }}</strong> biến động
                </span>

                @if ($hasFilters)
                    <span class="st-chips">
                        <span class="st-chips__label">Đang lọc:</span>

                        @if ($filters['q'] !== '')
                            <a class="st-chip" href="{{ route('admin.stock.movements.index', array_diff_key($activeParams, ['q' => true])) }}">
                                <i class="bi bi-search"></i> “{{ \Illuminate\Support\Str::limit($filters['q'], 28) }}”
                                <span class="st-chip__x"><i class="bi bi-x"></i></span>
                            </a>
                        @endif

                        @if ($filters['item_type'] !== '')
                            <a class="st-chip st-chip--muted" href="{{ route('admin.stock.movements.index', array_diff_key($activeParams, ['item_type' => true])) }}">
                                <i class="bi bi-box"></i> {{ $itemTypeLabels[$filters['item_type']] ?? $filters['item_type'] }}
                                <span class="st-chip__x"><i class="bi bi-x"></i></span>
                            </a>
                        @endif

                        @if ($filters['source'] !== '')
                            <a class="st-chip st-chip--muted" href="{{ route('admin.stock.movements.index', array_diff_key($activeParams, ['source' => true])) }}">
                                <i class="bi bi-diagram-3"></i> {{ \Illuminate\Support\Str::limit($sourceLabel, 30) }}
                                <span class="st-chip__x"><i class="bi bi-x"></i></span>
                            </a>
                        @endif

                        @if ($filters['direction'] !== '')
                            <a class="st-chip st-chip--muted" href="{{ route('admin.stock.movements.index', array_diff_key($activeParams, ['direction' => true])) }}">
                                <i class="bi bi-arrow-left-right"></i> {{ $directionLabels[$filters['direction']] ?? $filters['direction'] }}
                                <span class="st-chip__x"><i class="bi bi-x"></i></span>
                            </a>
                        @endif

                        @if ($filters['from'] !== '')
                            <a class="st-chip st-chip--muted" href="{{ route('admin.stock.movements.index', array_diff_key($activeParams, ['from' => true])) }}">
                                <i class="bi bi-calendar-event"></i> Từ {{ $dateLabel($filters['from']) }}
                                <span class="st-chip__x"><i class="bi bi-x"></i></span>
                            </a>
                        @endif

                        @if ($filters['to'] !== '')
                            <a class="st-chip st-chip--muted" href="{{ route('admin.stock.movements.index', array_diff_key($activeParams, ['to' => true])) }}">
                                <i class="bi bi-calendar-check"></i> Đến {{ $dateLabel($filters['to']) }}
                                <span class="st-chip__x"><i class="bi bi-x"></i></span>
                            </a>
                        @endif

                        <a class="st-reset-link" href="{{ route('admin.stock.movements.index') }}">
                            <i class="bi bi-arrow-counterclockwise"></i> Đặt lại
                        </a>
                    </span>
                @endif
            </div>
        </form>
    </section>

    @if ($movements->isEmpty())
        <section class="st-panel st-empty">
            <div class="st-empty__icon"><i class="bi bi-journal-text"></i></div>
            <h2>Chưa có biến động phù hợp</h2>
            <p>Nhập kho hoặc bán hàng sẽ tạo bút toán đầu tiên tại đây.</p>
            @if ($hasFilters)
                <a class="btn btn-soft mt-3" href="{{ route('admin.stock.movements.index') }}">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Xóa bộ lọc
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
                                <th>Thời điểm</th>
                                <th>Hàng hóa</th>
                                <th>Nguồn</th>
                                <th class="text-end">Thay đổi</th>
                                <th class="text-end">Số dư sau</th>
                                <th class="text-end">Giá vốn</th>
                                <th>Chứng từ</th>
                                <th>Người thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($movements as $movement)
                                <tr>
                                    <td class="st-time">
                                        {{ $movement->created_at?->format('H:i') }}
                                        <small>{{ $movement->created_at?->format('d/m/Y') }}</small>
                                    </td>
                                    <td>
                                        <div class="st-name">{{ $movement->item_name }}</div>
                                        <span class="st-code">{{ $movement->item_code }}</span>
                                    </td>
                                    <td>
                                        <span class="st-source">
                                            <i class="bi {{ $movement->source_icon }}"></i>
                                            {{ $movement->source_label }}
                                        </span>
                                        @if ($movement->note)
                                            <div class="st-muted" style="font-size:.74rem">{{ \Illuminate\Support\Str::limit($movement->note, 70) }}</div>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <span class="st-delta {{ $movement->isIn() ? 'is-in' : 'is-out' }}">
                                            {{ $movement->isIn() ? '+' : '−' }}{{ \App\Modules\Ingredient\Models\Ingredient::formatQuantity($movement->quantity) }}
                                            {{ $movement->unit_label }}
                                        </span>
                                    </td>
                                    <td class="text-end st-money">
                                        {{ \App\Modules\Ingredient\Models\Ingredient::formatQuantity($movement->balance_after) }}
                                        {{ $movement->unit_label }}
                                    </td>
                                    <td class="text-end st-money">
                                        {{ $movement->amount > 0 ? vnd($movement->amount) : '—' }}
                                    </td>
                                    <td>
                                        @if ($movement->source_code)
                                            <span class="st-ref">{{ $movement->source_code }}</span>
                                        @else
                                            <span class="st-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="st-muted">{{ $movement->creator?->name ?? 'Hệ thống' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{ $movements->links() }}
        </section>
    @endif
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/stock-filters.js') }}?v={{ filemtime(public_path('assets/js/stock-filters.js')) }}"></script>
@endpush
