@extends('layouts.pos')

@section('title', 'Đơn hôm nay')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/shift.css') }}?v={{ filemtime(public_path('assets/css/shift.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/audit.css') }}?v={{ filemtime(public_path('assets/css/audit.css')) }}">
@endpush

@section('content')
<div class="pos-page shift-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-receipt"></i></span>
                Đơn hôm nay
            </h1>
            <p class="pos-subtitle">
                Tra cứu đơn đã thanh toán (kể cả đơn đã rời bàn / mang về) để in lại hoặc gửi lại bill cho khách.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 no-print">
            <a class="btn btn-soft" href="{{ route('order.pos') }}"><i class="bi bi-grid-3x3-gap me-1"></i> Sơ đồ bàn</a>
            @if ($manager)
                <a class="btn btn-soft" href="{{ route('order.refunds.index') }}"><i class="bi bi-arrow-counterclockwise me-1"></i> Hoàn tiền</a>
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

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-receipt"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['orders'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Số đơn</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-cash-coin"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($stats['revenue']) }}</div>
                <div class="stat-card__label">Doanh thu đã thu</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-cash"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($stats['cash']) }}</div>
                <div class="stat-card__label">Tiền mặt</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-bank"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($stats['transfer']) }}</div>
                <div class="stat-card__label">Chuyển khoản</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-red-soft);color:#b91c1c"><i class="bi bi-x-octagon"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['cancelled'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Đơn hủy · hoàn {{ vnd_short($stats['refunded']) }}</div>
            </div>
        </div>
    </div>

    <div class="al-presets sh-presets">
        @foreach ($presets as $key => $preset)
            <a class="al-preset {{ $filters['preset'] === $key ? 'is-active' : '' }}"
               href="{{ route('order.history', array_merge(request()->except(['from', 'to', 'page', 'preset']), $preset['query'])) }}">
                {{ $preset['label'] }}
            </a>
        @endforeach
        @if ($filters['preset'] === 'custom')
            <span class="al-preset is-active">{{ $filters['from']?->format('d/m') }} – {{ $filters['to']?->format('d/m') }}</span>
        @endif
    </div>

    <form method="GET" action="{{ route('order.history') }}" class="sh-filters">
        <input type="hidden" name="preset" value="{{ $filters['preset'] === 'custom' ? 'custom' : $filters['preset'] }}">
        @if ($filters['preset'] === 'custom')
            <input type="date" name="from" value="{{ $filters['from']?->format('Y-m-d') }}" class="sh-select" aria-label="Từ ngày">
            <input type="date" name="to" value="{{ $filters['to']?->format('Y-m-d') }}" class="sh-select" aria-label="Đến ngày">
        @endif
        <div class="sh-filter">
            <i class="bi bi-search"></i>
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Mã đơn, tên khách, SĐT…">
        </div>
        <select name="status" class="sh-select" aria-label="Trạng thái đơn">
            <option value="">Mọi trạng thái</option>
            <option value="paid" @selected($filters['status'] === 'paid')>Đã thanh toán</option>
            <option value="completed" @selected($filters['status'] === 'completed')>Đã thu tiền</option>
            <option value="refunded" @selected($filters['status'] === 'refunded')>Đã hoàn tiền</option>
            <option value="open" @selected($filters['status'] === 'open')>Đang mở</option>
            <option value="cancelled" @selected($filters['status'] === 'cancelled')>Đã hủy</option>
            <option value="merged" @selected($filters['status'] === 'merged')>Đã gộp đơn</option>
        </select>
        <select name="type" class="sh-select" aria-label="Loại đơn">
            <option value="">Mọi loại</option>
            <option value="dine_in" @selected($filters['type'] === 'dine_in')>Tại bàn</option>
            <option value="takeaway" @selected($filters['type'] === 'takeaway')>Mang về</option>
        </select>
        <select name="payment" class="sh-select" aria-label="Hình thức thanh toán">
            <option value="">Mọi thanh toán</option>
            <option value="cash" @selected($filters['payment'] === 'cash')>Tiền mặt</option>
            <option value="transfer" @selected($filters['payment'] === 'transfer')>Chuyển khoản</option>
        </select>
        <select name="channel_type" class="sh-select" aria-label="Kênh bán">
            <option value="">Mọi kênh</option>
            <option value="offline" @selected($filters['channel_type'] === 'offline')>Offline (tại quán / ghé mua)</option>
            <option value="online" @selected($filters['channel_type'] === 'online')>Online (app giao đồ ăn)</option>
        </select>
        @if ($manager)
            <select name="user_id" class="sh-select" aria-label="Nhân viên">
                <option value="">Tất cả nhân viên</option>
                @foreach ($staff as $person)
                    <option value="{{ $person->id }}" @selected((int) $filters['user_id'] === $person->id)>{{ $person->name }}</option>
                @endforeach
            </select>
        @endif
        <button class="btn btn-brand"><i class="bi bi-funnel me-1"></i> Lọc</button>
        @if ($filters['q'] || $filters['status'] || $filters['type'] || $filters['channel_type'] || $filters['payment'] || $filters['user_id'])
            <a class="btn btn-soft" href="{{ route('order.history', ['preset' => $filters['preset']]) }}"><i class="bi bi-x-lg me-1"></i> Xóa lọc</a>
        @endif
    </form>

    <div class="sh-card">
        <div class="sh-table-wrap">
            <table class="sh-table">
                <thead>
                    <tr>
                        <th>Mã đơn</th>
                        <th>Thời gian</th>
                        <th>Bàn / Loại</th>
                        <th>Khách</th>
                        <th class="text-end">Tổng tiền</th>
                        <th>Thanh toán</th>
                        <th>Trạng thái</th>
                        <th>Thu ngân</th>
                        <th class="text-end no-print">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        @php
                            $paid = in_array($order->status, [\App\Modules\Order\Models\Order::STATUS_COMPLETED, \App\Modules\Order\Models\Order::STATUS_REFUNDED], true);
                            $statusTone = match ($order->status) {
                                'completed' => 'completed',
                                'refunded' => 'refunded',
                                'cancelled' => 'cancelled',
                                'pending' => 'pending',
                                'merged' => 'cancelled',
                                default => 'draft',
                            };
                        @endphp
                        <tr>
                            <td>
                                <span class="sh-row-code">{{ $order->code }}</span>
                                @if ((float) ($order->item_qty ?? 0) > 0)
                                    <span class="sh-row-role">{{ rtrim(rtrim(number_format((float) $order->item_qty, 2, ',', '.'), '0'), ',') }} món</span>
                                @endif
                                @if ($order->split_from_order_id)
                                    <span class="sh-row-role" title="Đơn được tách ra từ đơn khác">
                                        <i class="bi bi-scissors"></i> tách từ
                                        @if ($order->splitParent)
                                            <a href="{{ route('order.history', ['preset' => 'all', 'q' => $order->splitParent->code]) }}">{{ $order->splitParent->code }}</a>
                                        @else
                                            #{{ $order->split_from_order_id }}
                                        @endif
                                    </span>
                                @endif
                                @if ($order->merged_into_order_id)
                                    <span class="sh-row-role" title="Đơn đã được gộp vào đơn khác">
                                        <i class="bi bi-intersect"></i> gộp vào
                                        @if ($order->mergedInto)
                                            <a href="{{ route('order.history', ['preset' => 'all', 'q' => $order->mergedInto->code]) }}">{{ $order->mergedInto->code }}</a>
                                        @else
                                            #{{ $order->merged_into_order_id }}
                                        @endif
                                    </span>
                                @endif
                            </td>
                            <td>
                                <span class="sh-row-time">{{ ($order->checked_out_at ?? $order->created_at)?->format('H:i d/m') }}</span>
                                <span class="sh-row-role">{{ $order->checked_out_at ? 'thanh toán' : 'tạo đơn' }}</span>
                            </td>
                            <td>
                                {{ $order->table?->name ?? 'Mang về' }}
                                <span class="sh-row-role">
                                    {{ $order->isTakeaway() ? 'Mang về' : ($order->table?->area?->name ?? 'Tại bàn') }}
                                </span>
                                <span class="channel-chip channel-chip--sm {{ $order->isOnlineOrder() ? 'channel-chip--online' : 'channel-chip--offline' }}">
                                    {{ $order->channel_label }} · {{ $order->channel_type_label }}
                                </span>
                            </td>
                            <td>
                                {{ $order->customer_name ?: '—' }}
                                @if ($order->customer_phone)
                                    <span class="sh-row-role">{{ $order->customer_phone }}</span>
                                @endif
                            </td>
                            <td class="text-end fw-semibold">
                                {{ vnd($order->total) }}
                                @if ((float) $order->refunded_amount > 0)
                                    <span class="sh-row-role">hoàn {{ vnd($order->refunded_amount) }}</span>
                                @endif
                            </td>
                            <td>
                                @if ($order->payment_method === 'cash')
                                    <i class="bi bi-cash me-1"></i> Tiền mặt
                                @elseif ($order->payment_method === 'transfer')
                                    <i class="bi bi-bank me-1"></i> Chuyển khoản
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>
                                <span class="sh-tag sh-tag--{{ $statusTone }}">{{ $order->status_label }}</span>
                                @if ($order->refund_status_label && $order->status !== 'refunded')
                                    <span class="sh-row-role">{{ $order->refund_status_label }}</span>
                                @endif
                            </td>
                            <td>{{ $order->creator?->name ?? '—' }}</td>
                            <td class="text-end no-print">
                                @if ($paid)
                                    <a class="btn btn-soft btn-sm" target="_blank" rel="noopener"
                                       href="{{ route('order.receipt', ['order' => $order, 'auto' => 1]) }}">
                                        <i class="bi bi-printer me-1"></i> In lại
                                    </a>
                                    <button type="button" class="btn btn-soft btn-sm" data-share-bill
                                            data-action="{{ route('order.share', $order) }}"
                                            data-code="{{ $order->code }}"
                                            data-phone="{{ $order->customer_phone }}">
                                        <i class="bi bi-send me-1"></i> Gửi bill
                                    </button>
                                @elseif ($order->isOpen())
                                    <a class="btn btn-soft btn-sm" href="{{ route('order.edit', $order) }}">
                                        <i class="bi bi-pencil-square me-1"></i> Mở đơn
                                    </a>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9">
                                <div class="sh-empty"><i class="bi bi-inbox"></i><p>Không có đơn nào khớp bộ lọc.</p></div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($orders->hasPages())
        <div class="pos-pagination-card">
            {{ $orders->links() }}
        </div>
    @endif
</div>

<div class="modal fade" id="shareBillModal" tabindex="-1" aria-labelledby="shareBillModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title mb-0" id="shareBillModalLabel">
                    Gửi lại bill <span class="text-muted" id="shareBillCode">—</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="alert-soft-warning mb-3 d-none" id="shareBillNoPhone">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    Đơn chưa có SĐT khách. Sao chép nội dung hoặc link bên dưới để gửi tay.
                </div>

                <label class="form-label" for="shareBillText">Nội dung tin nhắn</label>
                <textarea class="form-control" id="shareBillText" rows="8" readonly style="font-family:ui-monospace,Consolas,monospace;font-size:13px"></textarea>

                <label class="form-label mt-3" for="shareBillLink">Link hóa đơn (có hiệu lực 7 ngày)</label>
                <div class="input-group">
                    <input type="text" class="form-control" id="shareBillLink" readonly>
                    <button class="btn btn-soft" type="button" id="shareBillCopyLink"><i class="bi bi-link-45deg me-1"></i> Copy</button>
                </div>
                <div class="text-muted mt-1" style="font-size:13.5px">Link chỉ xem được bill, không vào được hệ thống POS.</div>

                <div class="d-flex flex-wrap gap-2 mt-3">
                    <button class="btn btn-brand" type="button" id="shareBillCopyText"><i class="bi bi-clipboard-check me-1"></i> Copy nội dung</button>
                    <a class="btn btn-soft" id="shareBillZalo" target="_blank" rel="noopener"><i class="bi bi-chat-dots me-1"></i> Mở Zalo</a>
                    <a class="btn btn-soft" id="shareBillSms"><i class="bi bi-phone me-1"></i> Nhắn SMS</a>
                    <a class="btn btn-soft" id="shareBillPrint" target="_blank" rel="noopener"><i class="bi bi-printer me-1"></i> Mở bill</a>
                </div>
            </div>
            <div class="modal-footer">
                <span class="me-auto text-muted" id="shareBillHint" style="font-size:13.5px"></span>
                <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    <script>
        (function () {
            var modalEl = document.getElementById('shareBillModal');
            if (!modalEl || !window.bootstrap) return;

            var modal = window.bootstrap.Modal.getOrCreateInstance(modalEl);
            var textEl = document.getElementById('shareBillText');
            var linkEl = document.getElementById('shareBillLink');
            var codeEl = document.getElementById('shareBillCode');
            var hintEl = document.getElementById('shareBillHint');
            var noPhoneEl = document.getElementById('shareBillNoPhone');
            var zaloEl = document.getElementById('shareBillZalo');
            var smsEl = document.getElementById('shareBillSms');
            var printEl = document.getElementById('shareBillPrint');
            var copyTextBtn = document.getElementById('shareBillCopyText');
            var copyLinkBtn = document.getElementById('shareBillCopyLink');
            var state = { link: '', text: '', phoneDigits: '', action: '' };

            function copy(value, done) {
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(value).then(done, function () { fallback(); });
                } else {
                    fallback();
                }
                function fallback() {
                    var ta = document.createElement('textarea');
                    ta.value = value;
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    try { document.execCommand('copy'); } catch (e) {}
                    document.body.removeChild(ta);
                    done();
                }
            }

            function flash(btn, label) {
                var original = btn.innerHTML;
                btn.innerHTML = '<i class="bi bi-check2 me-1"></i>' + label;
                setTimeout(function () { btn.innerHTML = original; }, 1600);
            }

            function load(action, channel) {
                state.action = action;
                textEl.value = 'Đang tải…';
                linkEl.value = '';
                modal.show();

                var url = action + (action.indexOf('?') === -1 ? '?' : '&') + 'channel=' + encodeURIComponent(channel || 'view');

                fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': window.POS.csrf,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin'
                }).then(function (res) {
                    return res.json().then(function (data) { return { ok: res.ok, data: data }; });
                }).then(function (result) {
                    if (!result.ok) {
                        textEl.value = result.data.message || 'Không tạo được bill để gửi.';
                        hintEl.textContent = '';
                        return;
                    }

                    var data = result.data;
                    state.link = data.link || '';
                    state.text = data.text || '';
                    state.phoneDigits = data.phone_digits || '';

                    textEl.value = state.text;
                    linkEl.value = state.link;
                    hintEl.textContent = 'Link hết hạn sau 7 ngày.';

                    var hasPhone = state.phoneDigits.length > 0;
                    noPhoneEl.classList.toggle('d-none', hasPhone);

                    zaloEl.href = 'https://zalo.me/' + state.phoneDigits;
                    smsEl.href = 'sms:' + state.phoneDigits;
                    printEl.href = state.link;

                    zaloEl.classList.toggle('d-none', !hasPhone);
                    smsEl.classList.toggle('d-none', !hasPhone);
                }).catch(function () {
                    textEl.value = 'Không kết nối được máy chủ. Thử lại.';
                });
            }

            document.addEventListener('click', function (event) {
                var trigger = event.target.closest('[data-share-bill]');
                if (!trigger) return;
                codeEl.textContent = trigger.dataset.code || '';
                load(trigger.dataset.action, 'view');
            });

            copyTextBtn.addEventListener('click', function () {
                if (!state.text) return;
                copy(state.text, function () { flash(copyTextBtn, 'Đã copy'); });
            });

            copyLinkBtn.addEventListener('click', function () {
                if (!state.link) return;
                copy(state.link, function () { flash(copyLinkBtn, 'Đã copy'); });
            });

            zaloEl.addEventListener('click', function () {
                if (!state.action) return;
                fetch(state.action + '?channel=zalo', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': window.POS.csrf, 'Accept': 'application/json' },
                    credentials: 'same-origin'
                }).catch(function () {});
            });

            smsEl.addEventListener('click', function () {
                if (!state.action) return;
                fetch(state.action + '?channel=sms', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': window.POS.csrf, 'Accept': 'application/json' },
                    credentials: 'same-origin'
                }).catch(function () {});
            });
        })();
    </script>
@endpush
