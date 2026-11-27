@extends('layouts.pos')

@section('title', 'Ca ' . $shift->code)

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/shift.css') }}?v={{ filemtime(public_path('assets/css/shift.css')) }}">
@endpush

@php
    $diff = (float) ($shift->difference ?? 0);
    $diffTone = abs($diff) < 1 ? 'zero' : ($diff > 0 ? 'plus' : 'minus');
    $isOpen = $shift->isOpen();
@endphp

@section('content')
<div class="pos-page shift-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi {{ $isOpen ? 'bi-clock-history' : 'bi-file-earmark-check' }}"></i></span>
                Ca {{ $shift->code }}
                <span class="sh-badge {{ $isOpen ? 'sh-badge--live' : 'sh-badge--closed' }}">
                    @if ($isOpen)<span class="sh-live-dot"></span>@endif {{ $shift->status_label }}
                </span>
            </h1>
            <p class="pos-subtitle sh-meta-line">
                <span><i class="bi bi-person"></i> {{ $shift->user?->name }}</span>
                <span><i class="bi bi-play-circle"></i> {{ $shift->opened_at?->format('H:i, d/m/Y') }}</span>
                @if ($shift->closed_at)
                    <span><i class="bi bi-stop-circle"></i> {{ $shift->closed_at->format('H:i, d/m/Y') }}</span>
                @endif
                <span><i class="bi bi-hourglass-split"></i> {{ $shift->duration_label }}</span>
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 no-print">
            <a class="btn btn-soft" href="{{ $isOpen ? route('shift.index') : route('shift.history') }}">
                <i class="bi bi-arrow-left me-1"></i> {{ $isOpen ? 'Bảng điều khiển' : 'Lịch sử ca' }}
            </a>
            <button type="button" class="btn btn-soft" onclick="window.print()">
                <i class="bi bi-printer me-1"></i> In biên bản
            </button>
            @if ($isOpen)
                <a class="btn btn-brand" href="{{ route('order.pos') }}">
                    <i class="bi bi-grid-3x3-gap me-1"></i> Bán hàng
                </a>
            @endif
        </div>
    </div>

    @if (session('success'))
        <div class="alert-soft-success mb-3 no-print">{{ session('success') }}</div>
    @endif
    @if (session('warning'))
        <div class="alert-soft-warning mb-3 no-print">{{ session('warning') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert-soft-danger mb-3 no-print">{{ $errors->first() }}</div>
    @endif

    <div class="sh-print-head">
        <strong>BIÊN BẢN CA {{ $shift->code }}</strong>
        <span>{{ $shift->opened_at?->format('H:i d/m/Y') }} → {{ $shift->closed_at?->format('H:i d/m/Y') ?? 'đang mở' }}</span>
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
                <div class="stat-card__label">
                    Đơn hoàn tất · {{ $summary['cancelled_count'] }} hủy
                    @if (($summary['refunded_count'] ?? 0) > 0) · {{ $summary['refunded_count'] }} hoàn tiền @endif
                </div>
            </div>
        </div>
    </div>

    <div class="sh-grid sh-grid--show">
        <div class="sh-stack">
            <div class="sh-card">
                <div class="sh-card__head">
                    <h3 class="sh-card__title"><i class="bi bi-safe2"></i> Đối soát tiền mặt</h3>
                    @if (! $isOpen)
                        <span class="sh-recon-badge sh-recon-badge--{{ $shift->reconcile_status ?? 'pending' }}">{{ $shift->reconcile_label }}</span>
                    @endif
                </div>

                <div class="sh-cash-summary">
                    <div class="sh-cash-summary__item">
                        <span>Tiền đầu ca</span>
                        <strong>{{ vnd($shift->opening_cash) }}</strong>
                    </div>
                    <div class="sh-cash-summary__item">
                        <span>Tiền mặt bán được</span>
                        <strong>{{ vnd($summary['cash_revenue']) }}</strong>
                    </div>
                    <div class="sh-cash-summary__item">
                        <span>Dự kiến trong két</span>
                        <strong>{{ vnd($summary['expected_cash']) }}</strong>
                    </div>
                    <div class="sh-cash-summary__item">
                        <span>Thực tế kiểm đếm</span>
                        <strong>{{ $shift->counted_cash !== null ? vnd($shift->counted_cash) : ($isOpen ? '—' : vnd(0)) }}</strong>
                    </div>
                </div>

                @if (! $isOpen)
                    <div class="sh-diff sh-diff--{{ $diffTone }}">
                        <span>Chênh lệch</span>
                        <strong>{{ $diff > 0 ? '+' : '' }}{{ vnd($diff) }}</strong>
                        <span class="sh-diff__hint">
                            @if ($diffTone === 'zero') Khớp hoàn toàn
                            @elseif ($diffTone === 'plus') Thừa tiền mặt
                            @else Thiếu tiền mặt @endif
                        </span>
                    </div>
                @else
                    <div class="sh-inline-actions no-print">
                        <a class="btn btn-brand" href="{{ route('shift.index') }}"><i class="bi bi-calculator me-1"></i> Kiểm đếm / Đóng ca</a>
                        <span class="text-muted" style="font-size:12px">Tiền mặt dự kiến đang tạm tính theo đơn đã thanh toán.</span>
                    </div>
                @endif

                @if ($shift->opening_note)
                    <div class="sh-note-line"><i class="bi bi-journal-text"></i> <strong>Mở ca:</strong> {{ $shift->opening_note }}</div>
                @endif
                @if ($shift->close_note)
                    <div class="sh-note-line"><i class="bi bi-journal-check"></i> <strong>Đóng ca:</strong> {{ $shift->close_note }}</div>
                @endif
                @if ($shift->reconcile_note)
                    <div class="sh-note-line"><i class="bi bi-shield-check"></i> <strong>Đối soát:</strong> {{ $shift->reconcile_note }} <em>— {{ $shift->reconciler?->name }}</em></div>
                @endif
            </div>

            <div class="sh-card">
                <div class="sh-card__head">
                    <h3 class="sh-card__title"><i class="bi bi-receipt"></i> Đơn hàng trong ca ({{ $orders->count() }})</h3>
                </div>
                @if ($orders->isEmpty())
                    <div class="sh-empty"><i class="bi bi-bag-x"></i><p>Không có đơn hàng trong ca này.</p></div>
                @else
                    <div class="sh-table-wrap">
                        <table class="sh-table">
                            <thead>
                                <tr>
                                    <th>Mã đơn</th>
                                    <th>Bàn / Loại</th>
                                    <th class="text-end">Tổng</th>
                                    <th>Thanh toán</th>
                                    <th>Trạng thái</th>
                                    <th>Giờ</th>
                                    <th class="text-end no-print">Hoàn tiền</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($orders as $order)
                                    <tr>
                                        <td><span class="sh-order__code">{{ $order->code }}</span></td>
                                        <td>{{ $order->table?->name ?? ($order->isTakeaway() ? 'Mang về' : '—') }}</td>
                                        <td class="text-end fw-semibold">{{ vnd($order->total) }}</td>
                                        <td>
                                            @if ($order->payment_method === 'cash') <i class="bi bi-cash"></i> Tiền mặt
                                            @elseif ($order->payment_method === 'transfer') <i class="bi bi-bank"></i> CK
                                            @else — @endif
                                        </td>
                                        <td><span class="sh-tag sh-tag--{{ $order->status }}">{{ $order->status_label }}</span></td>
                                        <td class="text-muted">{{ ($order->checked_out_at ?? $order->created_at)?->format('H:i') }}</td>
                                        <td class="text-end no-print">
                                            @if ($order->isRefundable())
                                                <button type="button" class="btn btn-soft btn-sm" data-refund-open
                                                        data-action="{{ route('order.refunds.store', $order) }}"
                                                        data-code="{{ $order->code }}"
                                                        data-max="{{ $order->refundableAmount() }}">
                                                    <i class="bi bi-arrow-counterclockwise me-1"></i> Hoàn tiền
                                                </button>
                                            @elseif ($order->pendingRefund())
                                                <span class="sh-tag sh-tag--pending"><i class="bi bi-hourglass-split"></i> Chờ duyệt</span>
                                            @elseif ((float) $order->refunded_amount > 0)
                                                <span class="sh-tag sh-tag--refunded" title="Đã hoàn {{ vnd($order->refunded_amount) }}">Đã hoàn {{ vnd_short($order->refunded_amount) }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            @if ($refunds->isNotEmpty())
                <div class="sh-card">
                    <div class="sh-card__head">
                        <h3 class="sh-card__title"><i class="bi bi-arrow-counterclockwise"></i> Hoàn tiền sau thanh toán ({{ $refunds->count() }})</h3>
                        @if (auth()->user()->canManageStore())
                            <a class="btn btn-soft btn-sm no-print" href="{{ route('order.refunds.index') }}">Hàng chờ duyệt</a>
                        @endif
                    </div>
                    <div class="sh-table-wrap">
                        <table class="sh-table">
                            <thead>
                                <tr>
                                    <th>Mã yêu cầu</th>
                                    <th>Đơn</th>
                                    <th class="text-end">Số tiền</th>
                                    <th>Hình thức</th>
                                    <th>Lý do</th>
                                    <th>Người lập</th>
                                    <th>Trạng thái</th>
                                    <th class="text-end no-print">Xử lý</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($refunds as $refund)
                                    <tr>
                                        <td><span class="sh-order__code">{{ $refund->code }}</span></td>
                                        <td>{{ $refund->order?->code ?? '—' }}</td>
                                        <td class="text-end fw-semibold">{{ vnd($refund->amount) }}</td>
                                        <td>{{ $refund->method_label }}</td>
                                        <td class="text-muted" style="max-width:220px">{{ $refund->reason }}</td>
                                        <td>{{ $refund->requester?->name ?? '—' }}</td>
                                        <td>
                                            <span class="sh-tag sh-tag--{{ $refund->status === 'approved' ? 'refunded' : $refund->status }}">{{ $refund->status_label }}</span>
                                            @if ($refund->approved_by)
                                                <div class="text-muted" style="font-size:11px">{{ $refund->approver?->name }}</div>
                                            @endif
                                            @if ($refund->decision_note)
                                                <div class="text-muted" style="font-size:11px">{{ $refund->decision_note }}</div>
                                            @endif
                                        </td>
                                        <td class="text-end no-print">
                                            @if ($refund->isPending() && auth()->user()->canManageStore())
                                                <button type="button" class="btn btn-brand btn-sm" data-refund-approve
                                                        data-action="{{ route('order.refunds.approve', $refund) }}"
                                                        data-code="{{ $refund->code }}"
                                                        data-order="{{ $refund->order?->code ?? '—' }}"
                                                        data-table="{{ $refund->order?->table?->name ?? ($refund->order?->isTakeaway() ? 'Mang về' : '—') }}"
                                                        data-amount="{{ vnd($refund->amount) }}"
                                                        data-method="{{ $refund->method_label }}"
                                                        data-requester="{{ $refund->requester?->name ?? '—' }}"
                                                        data-reason="{{ $refund->reason }}"
                                                        @disabled((int) $refund->requested_by === (int) auth()->id() && ! auth()->user()->isAdmin())
                                                        title="{{ (int) $refund->requested_by === (int) auth()->id() && ! auth()->user()->isAdmin() ? 'Không tự duyệt yêu cầu của mình' : 'Duyệt hoàn tiền' }}">
                                                    <i class="bi bi-check2-circle me-1"></i> Duyệt
                                                </button>
                                                <button type="button" class="btn btn-ghost btn-sm" data-refund-reject
                                                        data-action="{{ route('order.refunds.reject', $refund) }}"
                                                        data-code="{{ $refund->code }}">
                                                    Từ chối
                                                </button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if ($closingCounts->isNotEmpty())
                <div class="sh-card">
                    <div class="sh-card__head">
                        <h3 class="sh-card__title"><i class="bi bi-cash-stack"></i> Chi tiết kiểm đếm khi đóng ca</h3>
                    </div>
                    <div class="sh-count-grid">
                        @foreach ($closingCounts as $count)
                            <div class="sh-count">
                                <span>{{ number_format($count->denomination, 0, ',', '.') }}đ</span>
                                <strong>{{ $count->quantity }} tờ</strong>
                                <em>{{ vnd($count->amount) }}</em>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="sh-stack">
            <div class="sh-card">
                <div class="sh-card__head">
                    <h3 class="sh-card__title"><i class="bi bi-activity"></i> Dòng thời gian</h3>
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

            @if ($handovers->isNotEmpty())
                <div class="sh-card">
                    <div class="sh-card__head">
                        <h3 class="sh-card__title"><i class="bi bi-arrow-left-right"></i> Bàn giao</h3>
                    </div>
                    <ul class="sh-handovers">
                        @foreach ($handovers as $handover)
                            <li>
                                <span class="sh-handover__flow">{{ $handover->fromUser?->name }} <i class="bi bi-arrow-right"></i> {{ $handover->toUser?->name }}</span>
                                <span class="sh-handover__money">{{ vnd($handover->counted_cash) }}</span>
                                <span class="sh-handover__time">{{ $handover->accepted_at?->format('H:i d/m') }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if (! $isOpen)
                <div class="sh-card no-print">
                    <div class="sh-card__head">
                        <h3 class="sh-card__title"><i class="bi bi-shield-check"></i> Đối soát của quản lý</h3>
                    </div>
                    @if (auth()->user()->canManageStore())
                        <form method="POST" action="{{ route('shift.reconcile', $shift) }}">
                            @csrf
                            <label class="form-label sh-label" for="reconcile_status">Kết quả đối soát</label>
                            <select class="form-select mb-2" id="reconcile_status" name="reconcile_status" required>
                                <option value="ok" @selected($shift->reconcile_status === 'ok')>Khớp — chấp nhận ca</option>
                                <option value="disputed" @selected($shift->reconcile_status === 'disputed')>Có chênh lệch — cần xử lý</option>
                            </select>
                            <label class="form-label sh-label" for="reconcile_note">Ghi chú</label>
                            <textarea class="form-control sh-textarea mb-3" id="reconcile_note" name="reconcile_note" rows="2" maxlength="500" placeholder="Hướng xử lý chênh lệch…">{{ $shift->reconcile_note }}</textarea>
                            <button class="btn btn-brand w-100"><i class="bi bi-check2-circle me-1"></i> Lưu đối soát</button>
                        </form>
                        @if ($shift->reconciled_at)
                            <p class="sh-side__hint">Đã đối soát {{ $shift->reconciled_at->format('H:i d/m/Y') }} bởi {{ $shift->reconciler?->name }}.</p>
                        @endif
                    @else
                        <div class="sh-empty sh-empty--sm">
                            <i class="bi bi-shield-lock"></i>
                            <p>{{ $shift->reconciled_at ? 'Đã đối soát bởi '.$shift->reconciler?->name.'.' : 'Chờ quản lý đối soát ca này.' }}</p>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>

<div class="modal fade" id="refundRequestModal" tabindex="-1" aria-labelledby="refundRequestModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="" id="refundRequestForm">
                @csrf
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title mb-0" id="refundRequestModalLabel">Yêu cầu hoàn tiền</h5>
                        <div class="text-muted" style="font-size:12px">Đơn <span id="refundRequestCode">—</span> · cần quản lý duyệt</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label" for="refundAmount">Số tiền hoàn (VNĐ)</label>
                        <input type="number" class="form-control" id="refundAmount" name="amount" min="1" step="1" inputmode="numeric" required>
                        <div class="form-text" id="refundAmountHint"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="refundMethod">Hình thức hoàn</label>
                        <select class="form-select" id="refundMethod" name="method" required>
                            <option value="cash">Tiền mặt</option>
                            <option value="transfer">Chuyển khoản</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="refundReason">Lý do hoàn tiền</label>
                        <textarea class="form-control" id="refundReason" name="reason" rows="3" maxlength="500" required
                                  placeholder="VD: khách đổi ý, pha sai món, tính nhầm tiền…"></textarea>
                    </div>
                    <div class="alert alert-warning py-2 px-3 mb-0" style="font-size:12.5px">
                        <i class="bi bi-shield-exclamation me-1"></i> Yêu cầu sẽ được ghi nhật ký và chờ quản lý duyệt. Đơn gốc không bị xoá.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Đóng</button>
                    <button type="submit" class="btn btn-brand"><i class="bi bi-send me-1"></i> Gửi yêu cầu</button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('layouts.partials.refund-approve-modal')

<div class="modal fade" id="refundRejectModal" tabindex="-1" aria-labelledby="refundRejectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="" id="refundRejectForm">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title mb-0" id="refundRejectModalLabel">Từ chối yêu cầu hoàn tiền</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2" style="font-size:13px">Yêu cầu <strong id="refundRejectCode">—</strong> sẽ bị từ chối và lưu vào nhật ký.</p>
                    <label class="form-label" for="refundDecisionNote">Lý do từ chối</label>
                    <textarea class="form-control" id="refundDecisionNote" name="decision_note" rows="3" maxlength="500" required
                              placeholder="VD: đơn đã hoàn trước đó, không đủ căn cứ…"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Đóng</button>
                    <button type="submit" class="btn btn-brand"><i class="bi bi-x-circle me-1"></i> Từ chối</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/shift.js') }}?v={{ filemtime(public_path('assets/js/shift.js')) }}"></script>
    <script>
        (function () {
            function money(value) {
                return new Intl.NumberFormat('vi-VN').format(value) + 'đ';
            }

            document.addEventListener('click', function (event) {
                var open = event.target.closest('[data-refund-open]');
                if (open) {
                    var form = document.getElementById('refundRequestForm');
                    var max = parseFloat(open.dataset.max || '0');
                    form.action = open.dataset.action;
                    document.getElementById('refundRequestCode').textContent = open.dataset.code;
                    var input = document.getElementById('refundAmount');
                    input.max = max;
                    input.value = max;
                    document.getElementById('refundAmountHint').textContent = 'Tối đa ' + money(max) + ' (số còn lại của đơn).';
                    if (window.bootstrap) {
                        window.bootstrap.Modal.getOrCreateInstance(document.getElementById('refundRequestModal')).show();
                    }
                    return;
                }

                var reject = event.target.closest('[data-refund-reject]');
                if (reject) {
                    document.getElementById('refundRejectForm').action = reject.dataset.action;
                    document.getElementById('refundRejectCode').textContent = reject.dataset.code;
                    if (window.bootstrap) {
                        window.bootstrap.Modal.getOrCreateInstance(document.getElementById('refundRejectModal')).show();
                    }
                }
            });
        })();
    </script>
@endpush
