@extends('layouts.pos')

@section('title', 'Thống kê doanh số')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/report.css') }}?v={{ filemtime(public_path('assets/css/report.css')) }}">
@endpush

@section('content')
<div class="pos-page report-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-graph-up-arrow"></i></span>
                Thống kê doanh số
            </h1>
            <p class="pos-subtitle">
                Tình hình bán hàng của quán theo khoảng thời gian: doanh thu, số đơn, món bán chạy,
                khung giờ cao điểm và đóng góp của từng nhân viên.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="rp-range-badge">
                <i class="bi bi-calendar3 me-1"></i>
                {{ $filters['from']->format('d/m/Y') }} – {{ $filters['to']->format('d/m/Y') }}
            </span>
            <a class="btn btn-soft" href="{{ route('order.pos') }}">
                <i class="bi bi-grid-3x3-gap me-1"></i> Sơ đồ bàn
            </a>
        </div>
    </div>

    <div class="rp-presets" role="tablist" aria-label="Khoảng thời gian">
        @foreach ($presets as $key => $preset)
            <a class="rp-preset {{ $filters['preset'] === $key ? 'is-active' : '' }}"
               href="{{ route('admin.reports.index', $preset['query']) }}">
                {{ $preset['label'] }}
            </a>
        @endforeach
        @if ($filters['preset'] === 'custom')
            <span class="rp-preset is-active">Khoảng tùy chọn</span>
        @endif

        <form method="GET" action="{{ route('admin.reports.index') }}" class="rp-range-form">
            <input type="date" name="from" value="{{ $filters['from']->format('Y-m-d') }}" class="form-control form-control-sm" aria-label="Từ ngày">
            <span class="rp-range-form__sep">→</span>
            <input type="date" name="to" value="{{ $filters['to']->format('Y-m-d') }}" class="form-control form-control-sm" aria-label="Đến ngày">
            <button class="btn btn-brand btn-sm" type="submit"><i class="bi bi-funnel me-1"></i> Xem</button>
        </form>
    </div>

    @if ($stats['orders'] === 0)
        <div class="rp-empty">
            <i class="bi bi-bar-chart-line"></i>
            <p>Chưa có đơn nào được thanh toán trong khoảng thời gian này.</p>
        </div>
    @endif

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-cash-coin"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd($stats['revenue']) }}</div>
                <div class="stat-card__label">Doanh thu thuần</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-receipt"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['orders'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Đơn hoàn tất</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-wallet2"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd($stats['average']) }}</div>
                <div class="stat-card__label">Trung bình / đơn</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-cup-hot"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['items'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Món đã bán</div>
            </div>
        </div>
    </div>

    <div class="rp-highlights">
        <span class="rp-hl rp-hl--warning"><i class="bi bi-percent"></i> Giảm giá: <strong>{{ vnd($stats['discount']) }}</strong></span>
        @if (($stats['refunds'] ?? 0) > 0)
            <span class="rp-hl rp-hl--danger"><i class="bi bi-arrow-counterclockwise"></i> Hoàn tiền: <strong>{{ vnd($stats['refunds']) }}</strong>
                @if (($stats['refunded_orders'] ?? 0) > 0) · {{ $stats['refunded_orders'] }} đơn hoàn toàn bộ @endif
            </span>
        @endif
        <span class="rp-hl rp-hl--danger"><i class="bi bi-x-octagon"></i> Đơn hủy: <strong>{{ number_format($stats['cancelled'], 0, ',', '.') }}</strong>
            @if ($stats['cancelled_value'] > 0) · {{ vnd($stats['cancelled_value']) }} @endif
        </span>
        @if ($stats['peak_hour'])
            <span class="rp-hl rp-hl--violet"><i class="bi bi-clock-history"></i> Cao điểm: <strong>{{ $stats['peak_hour']['label'] }}</strong> · {{ vnd_short($stats['peak_hour']['revenue']) }}</span>
        @endif
        @if ($stats['best_day'])
            <span class="rp-hl rp-hl--green"><i class="bi bi-calendar-check"></i> Ngày cao nhất: <strong>{{ $stats['best_day']['short'] }}</strong> · {{ vnd_short($stats['best_day']['revenue']) }}</span>
        @endif
        <span class="rp-hl"><i class="bi bi-shop"></i> Tại quán: <strong>{{ number_format($stats['dine_in'], 0, ',', '.') }}</strong> · Mang về: <strong>{{ number_format($stats['takeaway'], 0, ',', '.') }}</strong></span>
        <span class="rp-hl rp-hl--violet"><i class="bi bi-globe2"></i> Online: <strong>{{ number_format($stats['online_orders'], 0, ',', '.') }} đơn</strong> · {{ vnd_short($stats['online_revenue']) }}</span>
        <span class="rp-hl rp-hl--green"><i class="bi bi-shop-window"></i> Offline: <strong>{{ number_format($stats['offline_orders'], 0, ',', '.') }} đơn</strong> · {{ vnd_short($stats['offline_revenue']) }}</span>
    </div>

    <section class="rp-card">
        <header class="rp-card__head">
            <div>
                <h2 class="rp-card__title"><i class="bi bi-bar-chart-line me-1"></i> Doanh thu theo ngày</h2>
                <span class="rp-card__sub">{{ count($daily) }} ngày · {{ vnd($stats['revenue']) }} tổng cộng</span>
            </div>
            <span class="rp-card__hint">Rê chuột lên cột để xem chi tiết</span>
        </header>

        <div class="rp-chart {{ count($daily) > 16 ? 'rp-chart--scroll' : '' }}">
            <div class="rp-bars rp-bars--daily">
                @php $dayCount = count($daily); @endphp
                @foreach ($daily as $index => $day)
                    @php $showLabel = $dayCount <= 16 || $index % 3 === 0 || $index === $dayCount - 1; @endphp
                    <div class="rp-bar" title="{{ $day['label'] }} · {{ vnd($day['revenue']) }} · {{ $day['orders'] }} đơn">
                        <span class="rp-bar__value">{{ $dayCount <= 16 && $day['revenue'] > 0 ? vnd_short($day['revenue']) : '' }}</span>
                        <div class="rp-bar__plot">
                            <span class="rp-bar__fill {{ $day['revenue'] > 0 ? '' : 'is-empty' }}"
                                  style="height: {{ max($day['percent'], $day['revenue'] > 0 ? 3 : 0) }}%"></span>
                        </div>
                        <span class="rp-bar__label">{{ $showLabel ? $day['short'] : '' }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <div class="rp-grid">
        <section class="rp-card">
            <header class="rp-card__head">
                <div>
                    <h2 class="rp-card__title"><i class="bi bi-clock me-1"></i> Doanh thu theo khung giờ</h2>
                    <span class="rp-card__sub">Giờ thanh toán, cộng dồn cả khoảng đang xem</span>
                </div>
            </header>

            <div class="rp-chart">
                <div class="rp-bars rp-bars--hourly">
                    @foreach ($hourly as $row)
                        <div class="rp-bar" title="{{ $row['label'] }} · {{ vnd($row['revenue']) }} · {{ $row['orders'] }} đơn">
                            <div class="rp-bar__plot">
                                <span class="rp-bar__fill {{ $row['revenue'] > 0 ? '' : 'is-empty' }}"
                                      style="height: {{ max($row['percent'], $row['revenue'] > 0 ? 3 : 0) }}%"></span>
                            </div>
                            <span class="rp-bar__label">{{ $row['hour'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="rp-card">
            <header class="rp-card__head">
                <div>
                    <h2 class="rp-card__title"><i class="bi bi-credit-card me-1"></i> Hình thức thanh toán</h2>
                    <span class="rp-card__sub">{{ number_format($stats['orders'], 0, ',', '.') }} đơn hoàn tất</span>
                </div>
            </header>

            @forelse ($payments as $payment)
                <div class="rp-pay">
                    <span class="rp-pay__icon"><i class="bi {{ $payment['icon'] }}"></i></span>
                    <div class="rp-pay__body">
                        <div class="rp-pay__top">
                            <span class="rp-pay__label">{{ $payment['label'] }}</span>
                            <strong class="rp-pay__amount">{{ vnd($payment['revenue']) }}</strong>
                        </div>
                        <div class="rp-pay__bar"><span style="width: {{ $payment['percent'] }}%"></span></div>
                        <span class="rp-pay__meta">{{ number_format($payment['orders'], 0, ',', '.') }} đơn · {{ $payment['percent'] }}% doanh thu</span>
                    </div>
                </div>
            @empty
                <p class="rp-empty-sm">Chưa có dữ liệu thanh toán.</p>
            @endforelse

            <div class="rp-channel">
                <div class="rp-channel__row">
                    <span><i class="bi bi-shop-window"></i> Tại quán</span>
                    <strong>{{ number_format($stats['dine_in'], 0, ',', '.') }} đơn</strong>
                </div>
                <div class="rp-channel__row">
                    <span><i class="bi bi-bag"></i> Mang về</span>
                    <strong>{{ number_format($stats['takeaway'], 0, ',', '.') }} đơn</strong>
                </div>
                <div class="rp-channel__row">
                    <span><i class="bi bi-globe2"></i> Online</span>
                    <strong>{{ number_format($stats['online_orders'], 0, ',', '.') }} đơn · {{ vnd($stats['online_revenue']) }}</strong>
                </div>
                <div class="rp-channel__row">
                    <span><i class="bi bi-shop"></i> Offline</span>
                    <strong>{{ number_format($stats['offline_orders'], 0, ',', '.') }} đơn · {{ vnd($stats['offline_revenue']) }}</strong>
                </div>
            </div>
        </section>
    </div>

    <section class="rp-card">
        <header class="rp-card__head">
            <div>
                <h2 class="rp-card__title"><i class="bi bi-broadcast me-1"></i> Chi tiết theo kênh bán</h2>
                <span class="rp-card__sub">Online (app giao đồ ăn) và Offline (tại bàn / khách ghé mua)</span>
            </div>
        </header>

        <div class="rp-channel">
            @forelse ($channels as $channel)
                <div class="rp-channel__row">
                    <span>
                        <i class="bi {{ $channel['icon'] }}"></i>
                        {{ $channel['label'] }}
                        <span class="channel-chip channel-chip--sm {{ $channel['group'] === \App\Modules\Order\Models\Order::CHANNEL_TYPE_ONLINE ? 'channel-chip--online' : 'channel-chip--offline' }}">
                            {{ $channel['group'] === \App\Modules\Order\Models\Order::CHANNEL_TYPE_ONLINE ? 'Online' : 'Offline' }}
                        </span>
                    </span>
                    <strong>{{ number_format($channel['orders'], 0, ',', '.') }} đơn · {{ vnd($channel['revenue']) }} ({{ $channel['percent'] }}%)</strong>
                </div>
            @empty
                <p class="rp-empty-sm">Chưa có dữ liệu kênh bán.</p>
            @endforelse
        </div>
    </section>

    <div class="rp-grid">
        <section class="rp-card">
            <header class="rp-card__head">
                <div>
                    <h2 class="rp-card__title"><i class="bi bi-trophy me-1"></i> Món bán chạy</h2>
                    <span class="rp-card__sub">Xếp theo số lượng bán ra</span>
                </div>
            </header>

            <div class="rp-table-wrap">
                <table class="rp-table">
                    <thead>
                        <tr>
                            <th style="width:44px">#</th>
                            <th>Món</th>
                            <th class="text-end">SL</th>
                            <th class="text-end">Doanh thu</th>
                            <th class="rp-table__share">Tỷ trọng</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($products as $index => $product)
                            @php $share = $stats['revenue'] > 0 ? round($product->revenue / $stats['revenue'] * 100, 1) : 0; @endphp
                            <tr>
                                <td><span class="rp-rank {{ $index < 3 ? 'rp-rank--top' : '' }}">{{ $index + 1 }}</span></td>
                                <td>
                                    <span class="rp-prod">{{ $product->name }}</span>
                                    <span class="rp-prod__meta">{{ number_format($product->orders, 0, ',', '.') }} đơn</span>
                                </td>
                                <td class="text-end fw-semibold">{{ number_format($product->qty, 0, ',', '.') }}</td>
                                <td class="text-end fw-semibold">{{ vnd($product->revenue) }}</td>
                                <td class="rp-table__share">
                                    <div class="rp-share">
                                        <span style="width: {{ $share }}%"></span>
                                    </div>
                                    <small>{{ $share }}%</small>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="rp-table__empty">Chưa có món nào được bán trong khoảng này.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rp-card">
            <header class="rp-card__head">
                <div>
                    <h2 class="rp-card__title"><i class="bi bi-people me-1"></i> Doanh thu theo nhân viên</h2>
                    <span class="rp-card__sub">Theo người tạo đơn</span>
                </div>
            </header>

            <div class="rp-staff">
                @forelse ($staff as $row)
                    <div class="rp-staff__row">
                        <span class="rp-staff__avatar">{{ mb_strtoupper(mb_substr(trim($row['name']), 0, 1)) }}</span>
                        <div class="rp-staff__body">
                            <div class="rp-staff__top">
                                <span class="rp-staff__name">{{ $row['name'] }} <small class="rp-staff__role">{{ $row['role'] }}</small></span>
                                <strong class="rp-staff__amount">{{ vnd($row['revenue']) }}</strong>
                            </div>
                            <div class="rp-share"><span style="width: {{ $row['percent'] }}%"></span></div>
                            <span class="rp-staff__meta">
                                {{ number_format($row['orders'], 0, ',', '.') }} đơn · TB {{ vnd($row['average']) }} · {{ $row['percent'] }}%
                            </span>
                        </div>
                    </div>
                @empty
                    <p class="rp-empty-sm">Chưa có dữ liệu nhân viên.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>
@endsection
