@extends('layouts.pos')

@section('title', 'Tồn kho nhanh')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}?v={{ filemtime(public_path('assets/css/stock.css')) }}">
@endpush

@section('content')
@php
    $stateLabels = ['low' => 'Sắp hết', 'out' => 'Đã hết'];
    $fmt = fn ($value) => \App\Modules\Ingredient\Models\Ingredient::formatQuantity($value, 4);
    $hasFilters = $filters['q'] !== '' || $filters['state'] !== '';
    $total = count($ingredients) + count($products);
@endphp

<div class="pos-page st-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-speedometer2"></i></span>
                Tồn kho nhanh
            </h1>
            <p class="pos-subtitle">
                Chỉ đọc. <strong>Khả dụng</strong> = tồn thực trừ phần đang bị giữ bởi các đơn chưa thanh toán
                (đơn POS nháp và đơn khách gọi qua QR).
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            @if ($canManageStock)
                <a class="btn btn-soft" href="{{ route('admin.stock.inventory') }}">
                    <i class="bi bi-sliders me-1"></i> Quản trị kho
                </a>
            @endif
            <a class="btn btn-soft" href="{{ route('order.pos') }}">
                <i class="bi bi-grid-1x2-fill me-1"></i> Màn hình bán hàng
            </a>
        </div>
    </div>

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-red-soft);color:var(--pos-red)"><i class="bi bi-x-octagon"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['out'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Đã hết (khả dụng ≤ 0)</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-exclamation-triangle"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['low'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Sắp hết (chạm ngưỡng)</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-surface-2);color:var(--pos-ink)"><i class="bi bi-hourglass-split"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['held'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Mặt hàng đang bị giữ</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-list-check"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($total, 0, ',', '.') }}</div>
                <div class="stat-card__label">Mặt hàng đang xem</div>
            </div>
        </div>
    </div>

    <section class="st-panel st-filter-panel">
        <form class="st-filters" method="GET" action="{{ route('stock.overview') }}">
            <div class="st-filter-row">
                <div class="st-search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                           placeholder="Tìm theo tên hoặc mã hàng hóa." autocomplete="off">
                </div>
                <div class="st-chips">
                    <a class="st-chip {{ $filters['state'] === '' ? 'is-active' : '' }}"
                       href="{{ route('stock.overview', array_filter(['q' => $filters['q'] ?: null])) }}">Tất cả</a>
                    <a class="st-chip {{ $filters['state'] === 'low' ? 'is-active' : '' }}"
                       href="{{ route('stock.overview', array_filter(['q' => $filters['q'] ?: null, 'state' => 'low'])) }}">Sắp hết</a>
                    <a class="st-chip {{ $filters['state'] === 'out' ? 'is-active' : '' }}"
                       href="{{ route('stock.overview', array_filter(['q' => $filters['q'] ?: null, 'state' => 'out'])) }}">Đã hết</a>
                    @if ($hasFilters)
                        <a class="st-reset-link" href="{{ route('stock.overview') }}">
                            <i class="bi bi-arrow-counterclockwise"></i> Xóa bộ lọc
                        </a>
                    @endif
                </div>
                <button class="btn btn-brand" type="submit"><i class="bi bi-search me-1"></i> Tìm</button>
                <a class="btn btn-brand" href="{{ route('stock.export', array_filter(request()->query(), fn ($value) => $value !== '' && $value !== null)) }}">
                    <i class="bi bi-download me-1"></i> Xuất CSV
                </a>
            </div>
        </form>
    </section>

    {{-- Nguyên liệu --}}
    <section class="st-panel">
        <div class="st-panel__head">
            <div>
                <h2 class="st-panel__title"><i class="bi bi-box-seam text-warning"></i> Nguyên liệu</h2>
                <p class="st-panel__sub">Đơn vị tính theo đơn vị cơ sở của nguyên liệu.</p>
            </div>
            <span class="st-count-chip">{{ number_format(count($ingredients), 0, ',', '.') }} mặt hàng</span>
        </div>

        @if ($ingredients === [])
            <div class="st-empty">
                <div class="st-empty__icon"><i class="bi bi-box-seam"></i></div>
                <h2>Không có nguyên liệu phù hợp</h2>
                <p>Thử xóa bộ lọc hoặc kiểm tra lại danh mục nguyên liệu.</p>
            </div>
        @else
            <div class="table-responsive">
                <table class="st-table">
                    <thead>
                        <tr>
                            <th>Nguyên liệu</th>
                            <th class="text-end">Tồn thực</th>
                            <th class="text-end">Đang giữ</th>
                            <th class="text-end">Khả dụng</th>
                            <th class="text-end">Ngưỡng</th>
                            <th>Tình trạng</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($ingredients as $row)
                            <tr>
                                <td>
                                    <div class="st-name">{{ $row['name'] }}</div>
                                    <span class="st-code">{{ $row['code'] }}</span>
                                </td>
                                <td class="text-end">{{ $fmt($row['stock']) }} {{ $row['unit'] }}</td>
                                <td class="text-end st-muted">
                                    {{ $row['reserved'] > 0 ? $fmt($row['reserved']).' '.$row['unit'] : '—' }}
                                </td>
                                <td class="text-end">
                                    <span class="st-stock {{ $row['state'] === 'out' ? 'is-out' : ($row['state'] === 'low' ? 'is-low' : '') }}">
                                        {{ $fmt($row['available']) }} {{ $row['unit'] }}
                                    </span>
                                </td>
                                <td class="text-end st-muted">{{ $row['threshold'] > 0 ? $fmt($row['threshold']) : '—' }}</td>
                                <td>
                                    @if ($row['state'] === 'out')
                                        <span class="st-badge st-badge--out"><i class="bi bi-x-circle"></i> Hết hàng</span>
                                    @elseif ($row['state'] === 'low')
                                        <span class="st-badge st-badge--low"><i class="bi bi-exclamation-triangle"></i> Sắp hết</span>
                                    @else
                                        <span class="st-badge st-badge--ok"><i class="bi bi-check-circle"></i> Đủ hàng</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    {{-- Sản phẩm bán trực tiếp --}}
    <section class="st-panel">
        <div class="st-panel__head">
            <div>
                <h2 class="st-panel__title"><i class="bi bi-cup-straw text-warning"></i> Sản phẩm bán trực tiếp</h2>
                <p class="st-panel__sub">Chỉ các sản phẩm loại direct mới quản lý tồn kho theo phần.</p>
            </div>
            <span class="st-count-chip">{{ number_format(count($products), 0, ',', '.') }} mặt hàng</span>
        </div>

        @if ($products === [])
            <div class="st-empty">
                <div class="st-empty__icon"><i class="bi bi-cup-straw"></i></div>
                <h2>Không có sản phẩm phù hợp</h2>
                <p>Thử xóa bộ lọc hoặc kiểm tra danh mục sản phẩm.</p>
            </div>
        @else
            <div class="table-responsive">
                <table class="st-table">
                    <thead>
                        <tr>
                            <th>Sản phẩm</th>
                            <th class="text-end">Tồn thực</th>
                            <th class="text-end">Đang giữ</th>
                            <th class="text-end">Khả dụng</th>
                            <th class="text-end">Ngưỡng</th>
                            <th>Tình trạng</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($products as $row)
                            <tr>
                                <td>
                                    <div class="st-name">{{ $row['name'] }}</div>
                                    <span class="st-code">{{ $row['code'] }}</span>
                                </td>
                                <td class="text-end">{{ $fmt($row['stock']) }} phần</td>
                                <td class="text-end st-muted">{{ $row['reserved'] > 0 ? $fmt($row['reserved']).' phần' : '—' }}</td>
                                <td class="text-end">
                                    <span class="st-stock {{ $row['state'] === 'out' ? 'is-out' : ($row['state'] === 'low' ? 'is-low' : '') }}">
                                        {{ $fmt($row['available']) }} phần
                                    </span>
                                </td>
                                <td class="text-end st-muted">{{ $row['threshold'] > 0 ? $fmt($row['threshold']) : '—' }}</td>
                                <td>
                                    @if ($row['state'] === 'out')
                                        <span class="st-badge st-badge--out"><i class="bi bi-x-circle"></i> Hết hàng</span>
                                    @elseif ($row['state'] === 'low')
                                        <span class="st-badge st-badge--low"><i class="bi bi-exclamation-triangle"></i> Sắp hết</span>
                                    @else
                                        <span class="st-badge st-badge--ok"><i class="bi bi-check-circle"></i> Đủ hàng</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
@endsection
