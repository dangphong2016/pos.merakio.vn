@extends('layouts.pos')

@section('title', 'Hoàn tiền')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/shift.css') }}?v={{ filemtime(public_path('assets/css/shift.css')) }}">
@endpush

@section('content')
<div class="pos-page shift-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-arrow-counterclockwise"></i></span>
                Hoàn tiền sau thanh toán
            </h1>
            <p class="pos-subtitle">Yêu cầu hoàn tiền do nhân viên lập, quản lý/admin duyệt. Đơn gốc luôn được giữ và đánh dấu.</p>
        </div>
        <div class="d-flex align-items-center gap-2 no-print">
            <a class="btn btn-soft" href="{{ route('order.pos') }}"><i class="bi bi-arrow-left me-1"></i> Bán hàng</a>
            <a class="btn btn-soft" href="{{ route('shift.index') }}"><i class="bi bi-clock-history me-1"></i> Ca làm việc</a>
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

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-hourglass-split"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($pending->count(), 0, ',', '.') }}</div>
                <div class="stat-card__label">Yêu cầu chờ duyệt</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-cash-stack"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($pending->sum('amount')) }}</div>
                <div class="stat-card__label">Giá trị chờ duyệt</div>
            </div>
        </div>
    </div>

    <div class="sh-card">
        <div class="sh-card__head">
            <h3 class="sh-card__title"><i class="bi bi-inbox"></i> Hàng chờ duyệt ({{ $pending->count() }})</h3>
        </div>
        @if ($pending->isEmpty())
            <div class="sh-empty"><i class="bi bi-check2-circle"></i><p>Không có yêu cầu hoàn tiền nào đang chờ.</p></div>
        @else
            <div class="sh-table-wrap">
                <table class="sh-table">
                    <thead>
                        <tr>
                            <th>Mã</th>
                            <th>Đơn</th>
                            <th class="text-end">Số tiền</th>
                            <th>Hình thức</th>
                            <th>Lý do</th>
                            <th>Người lập</th>
                            <th>Thời gian</th>
                            <th class="text-end no-print">Xử lý</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pending as $refund)
                            <tr>
                                <td><span class="sh-order__code">{{ $refund->code }}</span></td>
                                <td>
                                    <span class="sh-order__code">{{ $refund->order?->code ?? '—' }}</span>
                                    <div class="text-muted" style="font-size:11.5px">
                                        {{ $refund->order?->table?->name ?? ($refund->order?->isTakeaway() ? 'Mang về' : '—') }}
                                        · {{ vnd($refund->order?->total ?? 0) }}
                                    </div>
                                </td>
                                <td class="text-end fw-semibold">{{ vnd($refund->amount) }}</td>
                                <td>{{ $refund->method_label }}</td>
                                <td class="text-muted" style="max-width:220px">{{ $refund->reason }}</td>
                                <td>
                                    {{ $refund->requester?->name ?? '—' }}
                                    <div class="text-muted" style="font-size:11px">{{ $refund->requester?->role_label }}</div>
                                </td>
                                <td class="text-muted">{{ $refund->requested_at?->format('H:i d/m') }}</td>
                                <td class="text-end no-print">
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
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="sh-card">
        <div class="sh-card__head">
            <h3 class="sh-card__title"><i class="bi bi-clock-history"></i> Đã xử lý gần đây</h3>
        </div>
        @if ($recent->isEmpty())
            <div class="sh-empty"><i class="bi bi-journal"></i><p>Chưa có yêu cầu nào được xử lý.</p></div>
        @else
            <div class="sh-table-wrap">
                <table class="sh-table">
                    <thead>
                        <tr>
                            <th>Mã</th>
                            <th>Đơn</th>
                            <th class="text-end">Số tiền</th>
                            <th class="text-end">Điểm</th>
                            <th>Lý do</th>
                            <th>Người lập</th>
                            <th>Người duyệt</th>
                            <th>Trạng thái</th>
                            <th>Thời gian</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recent as $refund)
                            <tr>
                                <td><span class="sh-order__code">{{ $refund->code }}</span></td>
                                <td>{{ $refund->order?->code ?? '—' }}</td>
                                <td class="text-end fw-semibold">{{ vnd($refund->amount) }}</td>
                                <td class="text-end" style="font-size:12px">
                                    @if ((int) $refund->points_restored === 0 && (int) $refund->points_reversed === 0)
                                        <span class="text-muted">—</span>
                                    @else
                                        @if ((int) $refund->points_restored > 0)
                                            <div style="color:#0b7a44">+{{ number_format((int) $refund->points_restored, 0, ',', '.') }} hoàn</div>
                                        @endif
                                        @if ((int) $refund->points_reversed > 0)
                                            <div style="color:#b42318">−{{ number_format((int) $refund->points_reversed, 0, ',', '.') }} thu</div>
                                        @endif
                                    @endif
                                </td>
                                <td class="text-muted" style="max-width:220px">{{ $refund->reason }}</td>
                                <td>{{ $refund->requester?->name ?? '—' }}</td>
                                <td>
                                    {{ $refund->approver?->name ?? '—' }}
                                    @if ($refund->decision_note)
                                        <div class="text-muted" style="font-size:11px">{{ $refund->decision_note }}</div>
                                    @endif
                                </td>
                                <td><span class="sh-tag sh-tag--{{ $refund->status === 'approved' ? 'refunded' : 'rejected' }}">{{ $refund->status_label }}</span></td>
                                <td class="text-muted">{{ $refund->decided_at?->format('H:i d/m') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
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
    <script>
        (function () {
            document.addEventListener('click', function (event) {
                var reject = event.target.closest('[data-refund-reject]');
                if (!reject || !window.bootstrap) {
                    return;
                }

                document.getElementById('refundRejectForm').action = reject.dataset.action;
                document.getElementById('refundRejectCode').textContent = reject.dataset.code;
                window.bootstrap.Modal.getOrCreateInstance(document.getElementById('refundRejectModal')).show();
            });
        })();
    </script>
@endpush
