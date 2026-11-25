@extends('layouts.pos')

@section('title', 'Ca ' . $shift->code)

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/shift.css') }}?v={{ filemtime(public_path('assets/css/shift.css')) }}">
@endpush

@section('content')
<div class="pos-page shift-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-clock-history"></i></span>
                Ca {{ $shift->code }}
                <span class="sh-badge sh-badge--live"><span class="sh-live-dot"></span> Đang mở</span>
            </h1>
            <p class="pos-subtitle sh-meta-line">
                <span><i class="bi bi-person"></i> {{ $shift->user?->name }}</span>
                <span><i class="bi bi-play-circle"></i> Mở lúc {{ $shift->opened_at?->format('H:i, d/m/Y') }}</span>
                <span><i class="bi bi-hourglass-split"></i> Đã chạy <strong id="shiftLiveClock" data-start="{{ $shift->opened_at?->toIso8601String() }}">—</strong></span>
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-soft" href="{{ route('shift.history') }}">
                <i class="bi bi-list-ul me-1"></i> Lịch sử
            </a>
            <a class="btn btn-brand" href="{{ route('order.pos') }}">
                <i class="bi bi-grid-3x3-gap me-1"></i> Sơ đồ bàn
            </a>
        </div>
    </div>

    @if (session('success'))
        <div class="alert-soft-success mb-3">{{ session('success') }}</div>
    @endif
    @if (session('warning'))
        <div class="alert-soft-warning mb-3">{{ session('warning') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert-soft-danger mb-3">{{ $errors->first() }}</div>
    @endif

    <div class="sh-actions">
        <button type="button" class="sh-action" data-bs-toggle="modal" data-bs-target="#spotModal">
            <span class="sh-action__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-calculator"></i></span>
            <span><strong>Kiểm đếm</strong><small>Đếm tiền giữa ca</small></span>
        </button>
        <button type="button" class="sh-action" data-bs-toggle="modal" data-bs-target="#handoverModal">
            <span class="sh-action__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-arrow-left-right"></i></span>
            <span><strong>Bàn giao ca</strong><small>Chuyển cho nhân viên</small></span>
        </button>
        <button type="button" class="sh-action" data-bs-toggle="modal" data-bs-target="#closeModal">
            <span class="sh-action__icon" style="background:var(--pos-red-soft);color:#b91c1c"><i class="bi bi-lock"></i></span>
            <span><strong>Đóng ca</strong><small>Chốt doanh thu & chênh lệch</small></span>
        </button>
        <a class="sh-action" href="{{ route('shift.show', $shift) }}">
            <span class="sh-action__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-clipboard-check"></i></span>
            <span><strong>Tổng quan ca</strong><small>Đơn hàng & dòng thời gian</small></span>
        </a>
    </div>

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-cash-coin"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($summary['total_revenue']) }}</div>
                <div class="stat-card__label">Doanh thu ca</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-wallet2"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($summary['cash_revenue']) }}</div>
                <div class="stat-card__label">Tiền mặt</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-bank"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($summary['transfer_revenue']) }}</div>
                <div class="stat-card__label">Chuyển khoản</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-bag-check"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($summary['order_count'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Đơn hoàn tất · {{ $summary['open_count'] }} đang mở</div>
            </div>
        </div>
    </div>

    <div class="sh-grid sh-grid--dash">
        <div class="sh-stack">
            <div class="sh-cash-panel">
                <div>
                    <span class="sh-cash-panel__label">Tiền mặt dự kiến trong két</span>
                    <strong class="sh-cash-panel__value">{{ vnd($summary['expected_cash']) }}</strong>
                    <span class="sh-cash-panel__hint">Tiền đầu ca {{ vnd($shift->opening_cash) }} + tiền mặt bán được {{ vnd($summary['cash_revenue']) }}</span>
                </div>
                <i class="bi bi-safe2"></i>
            </div>

            <div class="sh-card">
                <div class="sh-card__head">
                    <h3 class="sh-card__title"><i class="bi bi-receipt"></i> Đơn gần đây trong ca</h3>
                    <a href="{{ route('shift.show', $shift) }}" class="sh-more">Chi tiết <i class="bi bi-chevron-right"></i></a>
                </div>
                @if ($orders->isEmpty())
                    <div class="sh-empty">
                        <i class="bi bi-bag-x"></i>
                        <p>Chưa có đơn nào trong ca. Mở sơ đồ bàn để bắt đầu nhận đơn.</p>
                    </div>
                @else
                    <ul class="sh-orders">
                        @foreach ($orders as $order)
                            <li class="sh-order">
                                <div class="sh-order__main">
                                    <span class="sh-order__code">{{ $order->code }}</span>
                                    <span class="sh-order__meta">
                                        {{ $order->table?->name ?? 'Mang về' }}
                                        · {{ $order->checked_out_at?->format('H:i') ?? $order->created_at?->format('H:i') }}
                                    </span>
                                </div>
                                <span class="sh-order__amount">{{ vnd($order->total) }}</span>
                                <span class="sh-tag sh-tag--{{ $order->status }}">{{ $order->status_label }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div class="sh-card">
                <div class="sh-card__head">
                    <h3 class="sh-card__title"><i class="bi bi-arrow-left-right"></i> Bàn giao trong ca</h3>
                </div>
                @if ($handovers->isEmpty())
                    <div class="sh-empty sh-empty--sm">
                        <i class="bi bi-people"></i>
                        <p>Chưa có bàn giao. Ca đang do {{ $shift->user?->name }} phụ trách.</p>
                    </div>
                @else
                    <ul class="sh-handovers">
                        @foreach ($handovers as $handover)
                            <li>
                                <span class="sh-handover__flow">{{ $handover->fromUser?->name }} <i class="bi bi-arrow-right"></i> {{ $handover->toUser?->name }}</span>
                                <span class="sh-handover__money">{{ vnd($handover->counted_cash) }}</span>
                                <span class="sh-handover__time">{{ $handover->accepted_at?->format('H:i d/m') }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

        <div class="sh-stack">
            <div class="sh-card">
                <div class="sh-card__head">
                    <h3 class="sh-card__title"><i class="bi bi-activity"></i> Dòng thời gian ca</h3>
                </div>
                <ul class="sh-timeline">
                    @foreach ($events as $event)
                        <li class="sh-tl is-{{ $event->tone }}">
                            <span class="sh-tl__dot"><i class="bi {{ $event->icon }}"></i></span>
                            <div class="sh-tl__body">
                                <p>{{ $event->description }}</p>
                                <span class="sh-tl__time">{{ $event->created_at?->format('H:i d/m') }} · {{ $event->user?->name ?? 'Hệ thống' }}</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>

            @if ($lastSpot)
                <div class="sh-spot">
                    <div class="sh-spot__head"><i class="bi bi-calculator"></i> Kiểm đếm gần nhất</div>
                    <div class="sh-spot__grid">
                        <div><span>Thực tế</span><strong>{{ vnd($lastSpot->meta['counted_cash'] ?? 0) }}</strong></div>
                        <div><span>Hệ thống</span><strong>{{ vnd($lastSpot->meta['expected_cash'] ?? 0) }}</strong></div>
                        <div><span>Chênh lệch</span><strong class="{{ ($lastSpot->meta['difference'] ?? 0) == 0 ? 'is-zero' : (($lastSpot->meta['difference'] ?? 0) > 0 ? 'is-plus' : 'is-minus') }}">{{ vnd($lastSpot->meta['difference'] ?? 0) }}</strong></div>
                    </div>
                    <span class="sh-spot__time">{{ $lastSpot->created_at?->format('H:i d/m') }}</span>
                </div>
            @endif
        </div>
    </div>
</div>

{{-- Modal kiểm đếm giữa ca --}}
<div class="modal fade" id="spotModal" tabindex="-1" aria-labelledby="spotModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content sh-modal" method="POST" action="{{ route('shift.spot', $shift) }}">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="spotModalLabel"><i class="bi bi-calculator me-2"></i>Kiểm đếm tiền giữa ca</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <p class="sh-modal__desc">Đếm tiền mặt thực tế trong két để so với hệ thống. Thao tác này không đóng ca.</p>
                @include('shift::partials.cash-counter', [
                    'denominations' => $denominations,
                    'expected' => $summary['expected_cash'],
                    'quickFill' => false,
                ])
                <label class="form-label sh-label mt-3" for="spot_note">Ghi chú</label>
                <input type="text" class="form-control" id="spot_note" name="note" maxlength="300" placeholder="Lý do kiểm đếm (không bắt buộc)">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-brand"><i class="bi bi-check2 me-1"></i> Lưu kiểm đếm</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal bàn giao ca --}}
<div class="modal fade" id="handoverModal" tabindex="-1" aria-labelledby="handoverModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content sh-modal" method="POST" action="{{ route('shift.handover', $shift) }}">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="handoverModalLabel"><i class="bi bi-arrow-left-right me-2"></i>Bàn giao ca</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <p class="sh-modal__desc">Chuyển quyền phụ trách ca cho nhân viên khác và ghi nhận tiền mặt bàn giao.</p>

                <label class="form-label sh-label" for="to_user_id">Nhân viên nhận ca</label>
                <select class="form-select" id="to_user_id" name="to_user_id" required>
                    <option value="">— Chọn nhân viên —</option>
                    @foreach ($staff as $person)
                        <option value="{{ $person->id }}">{{ $person->name }} · {{ $person->role_label }}</option>
                    @endforeach
                </select>

                <div class="sh-divider"><span>Kiểm đếm tiền bàn giao</span></div>
                @include('shift::partials.cash-counter', [
                    'denominations' => $denominations,
                    'expected' => $summary['expected_cash'],
                    'quickFill' => false,
                ])

                <label class="form-label sh-label mt-3" for="handover_note">Ghi chú bàn giao</label>
                <textarea class="form-control sh-textarea" id="handover_note" name="note" rows="2" maxlength="500" placeholder="Tình trạng két, việc cần lưu ý cho ca sau…"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-brand"><i class="bi bi-arrow-left-right me-1"></i> Xác nhận bàn giao</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal đóng ca --}}
<div class="modal fade" id="closeModal" tabindex="-1" aria-labelledby="closeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content sh-modal" method="POST" action="{{ route('shift.close', $shift) }}">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="closeModalLabel"><i class="bi bi-lock me-2"></i>Đóng ca {{ $shift->code }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="sh-warn">
                    <i class="bi bi-exclamation-triangle"></i>
                    <p>Sau khi đóng ca, bạn không thể thêm đơn vào ca này. Hãy kiểm đếm tiền mặt thực tế trước khi xác nhận.</p>
                </div>
                @if ($summary['open_count'] > 0)
                    <div class="sh-warn">
                        <i class="bi bi-receipt-cutoff"></i>
                        <p>Còn <strong>{{ $summary['open_count'] }} đơn chưa thanh toán</strong> trong ca. Vui lòng thanh toán hoặc hủy trước khi đóng ca.</p>
                    </div>
                @endif
                @include('shift::partials.cash-counter', [
                    'denominations' => $denominations,
                    'expected' => $summary['expected_cash'],
                    'quickFill' => false,
                ])
                <label class="form-label sh-label mt-3" for="close_note">Ghi chú đóng ca</label>
                <textarea class="form-control sh-textarea" id="close_note" name="close_note" rows="2" maxlength="500" placeholder="Giải thích nếu có chênh lệch, bàn giao két…"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-danger">
                    <i class="bi bi-lock me-1"></i> Xác nhận đóng ca
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/shift.js') }}?v={{ filemtime(public_path('assets/js/shift.js')) }}"></script>
@endpush
