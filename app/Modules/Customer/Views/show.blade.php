@extends('layouts.pos')

@section('title', 'Hồ sơ khách hàng')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/customer.css') }}?v={{ filemtime(public_path('assets/css/customer.css')) }}">
@endpush

@section('content')
@php
    $canManage = auth()->user()?->canManageStore() ?? false;
    $initials = collect(preg_split('/\s+/', trim($customer->name)))->filter()->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('');
    $nextTier = $customer->next_tier;
@endphp
<div class="pos-page ct-page">
    <div class="pos-page__head">
        <div>
            <a class="btn btn-ghost btn-sm mb-2" href="{{ route('customers.index') }}">
                <i class="bi bi-arrow-left me-1"></i> Danh sách khách
            </a>
            <div class="ct-hero">
                <div class="ct-avatar" aria-hidden="true">{{ mb_strtoupper($initials ?: '?') }}</div>
                <div>
                    <h1 class="ct-hero__name">
                        {{ $customer->name }}
                        <span class="ct-tier" style="background:{{ $customer->tier_color }}1a;color:{{ $customer->tier_color }}">
                            <i class="bi {{ $customer->tier_icon }}"></i> {{ $customer->tier_label }}
                        </span>
                        @unless ($customer->is_active)
                            <span class="badge-soft">Tạm ẩn</span>
                        @endunless
                    </h1>
                    <div class="ct-hero__meta">
                        <span><i class="bi bi-telephone me-1"></i>{{ $customer->phone }}</span>
                        @if ($customer->code)
                            <span><i class="bi bi-hash me-1"></i>{{ $customer->code }}</span>
                        @endif
                        <span><i class="bi bi-calendar3 me-1"></i>Tham gia {{ $customer->created_at?->format('d/m/Y') }}</span>
                        @if ($customer->birthday)
                            <span><i class="bi bi-gift me-1"></i>{{ $customer->birthday->format('d/m') }}</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('order.pos') }}">
                <i class="bi bi-grid-3x3-gap me-1"></i> Bán hàng
            </a>
        </div>
    </div>

    @if (session('success'))
        <div class="alert-soft-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert-soft-danger">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert-soft-danger">{{ $errors->first() }}</div>
    @endif

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-coin"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format((int) $customer->points_balance, 0, ',', '.') }}</div>
                <div class="stat-card__label">Điểm hiện tại · {{ vnd($customer->points_value) }}</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-cash-coin"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($stats['spent']) }}</div>
                <div class="stat-card__label">Tổng chi tiêu</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-receipt"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['orders'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Đơn đã mua</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-graph-up"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($stats['average']) }}</div>
                <div class="stat-card__label">Trung bình / đơn</div>
            </div>
        </div>
    </div>

    <div class="ct-profile">
        <div class="ct-stack">
            <section class="ct-panel">
                <div class="ct-panel__head">
                    <h2 class="ct-panel__title"><i class="bi bi-bag-check"></i> Lịch sử mua</h2>
                    <span class="ct-hint">{{ $orders->total() }} đơn</span>
                </div>
                <div class="ct-table-wrap">
                    <table class="ct-mini-table">
                        <thead>
                            <tr>
                                <th>Đơn</th>
                                <th>Thời gian</th>
                                <th class="ct-num">Món</th>
                                <th class="ct-num">Tổng</th>
                                <th class="ct-num">Điểm</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($orders as $order)
                                <tr>
                                    <td>
                                        @if ($order->status === \App\Modules\Order\Models\Order::STATUS_COMPLETED)
                                            <a href="{{ route('order.receipt', $order) }}" target="_blank" rel="noopener">
                                                {{ $order->code }} <i class="bi bi-box-arrow-up-right" style="font-size:11px"></i>
                                            </a>
                                        @else
                                            <span class="fw-semibold">{{ $order->code }}</span>
                                        @endif
                                        <div class="ct-hint">
                                            {{ $order->table?->name ?? 'Mang về' }}
                                            · {{ $order->status_label }}
                                        </div>
                                    </td>
                                    <td>
                                        {{ ($order->checked_out_at ?? $order->created_at)?->format('d/m/Y H:i') }}
                                    </td>
                                    <td class="ct-num">{{ number_format($order->items_count, 0, ',', '.') }}</td>
                                    <td class="ct-num">{{ vnd($order->total) }}</td>
                                    <td class="ct-num">
                                        @if ((int) $order->points_earned > 0)
                                            <span class="ct-points">+{{ (int) $order->points_earned }}</span>
                                        @endif
                                        @if ((int) $order->points_redeemed > 0)
                                            <div class="ct-hint">−{{ (int) $order->points_redeemed }} dùng</div>
                                        @endif
                                        @if ((int) $order->points_earned === 0 && (int) $order->points_redeemed === 0)
                                            <span class="ct-hint">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5">
                                        <div class="ct-empty" style="padding:32px 12px">
                                            <i class="bi bi-bag"></i>
                                            Khách chưa có đơn nào được ghi nhận.
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($orders->hasPages())
                    <div class="ct-pagination">{{ $orders->links('pagination.pos-simple') }}</div>
                @endif
            </section>

            <section class="ct-panel">
                <div class="ct-panel__head">
                    <h2 class="ct-panel__title"><i class="bi bi-clock-history"></i> Lịch sử điểm</h2>
                    <span class="ct-hint">+{{ number_format($stats['earned'], 0, ',', '.') }} / −{{ number_format($stats['redeemed'], 0, ',', '.') }}</span>
                </div>
                <div class="ct-panel__body" style="padding-top:4px">
                    <div class="ct-list">
                        @forelse ($transactions as $transaction)
                            <div class="ct-list__item">
                                <div class="ct-list__icon"><i class="bi {{ $transaction->type_icon }}"></i></div>
                                <div class="ct-list__main">
                                    <div class="ct-list__title">
                                        {{ $transaction->type_label }}
                                        @if ($transaction->order)
                                            <span class="ct-code">{{ $transaction->order->code }}</span>
                                        @endif
                                    </div>
                                    <div class="ct-list__sub">
                                        {{ $transaction->created_at?->format('d/m/Y H:i') }}
                                        @if ($transaction->note) · {{ $transaction->note }} @endif
                                    </div>
                                </div>
                                <div class="ct-list__value {{ $transaction->points >= 0 ? 'is-plus' : 'is-minus' }}">
                                    {{ $transaction->points_text }}
                                    <div class="ct-hint" style="font-weight:500;text-align:right">còn {{ number_format((int) $transaction->balance_after, 0, ',', '.') }}</div>
                                </div>
                            </div>
                        @empty
                            <div class="ct-empty" style="padding:32px 12px">
                                <i class="bi bi-coin"></i>
                                Chưa có giao dịch điểm nào.
                            </div>
                        @endforelse
                    </div>
                </div>
                @if ($transactions->hasPages())
                    <div class="ct-pagination">{{ $transactions->links('pagination.pos-simple') }}</div>
                @endif
            </section>
        </div>

        <div class="ct-stack">
            <section class="ct-panel">
                <div class="ct-panel__head">
                    <h2 class="ct-panel__title"><i class="bi bi-gem"></i> Hạng thành viên</h2>
                </div>
                <div class="ct-panel__body">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="ct-tier" style="background:{{ $customer->tier_color }}1a;color:{{ $customer->tier_color }}">
                            <i class="bi {{ $customer->tier_icon }}"></i> {{ $customer->tier_label }}
                        </span>
                        <strong style="font-size:13.5px">x{{ rtrim(rtrim(number_format((float) (\App\Modules\Customer\Models\Customer::tierConfig($customer->tier)['multiplier'] ?? 1), 1), '0'), '.') }} điểm</strong>
                    </div>
                    @if ($nextTier)
                        <div class="ct-progress"><span style="width:{{ $customer->tier_progress }}%"></span></div>
                        <div class="ct-hint">
                            Còn <strong>{{ vnd($nextTier['missing']) }}</strong> để lên hạng {{ $nextTier['label'] }}.
                        </div>
                    @else
                        <div class="ct-progress"><span style="width:100%"></span></div>
                        <div class="ct-hint">Đã ở hạng cao nhất — cảm ơn khách đã ủng hộ!</div>
                    @endif
                    <div class="ct-hint mt-2">
                        Tích 1 điểm mỗi {{ vnd((int) config('loyalty.earn.amount_per_point', 10000)) }} ·
                        1 điểm = {{ vnd($redeemValue) }} khi thanh toán.
                    </div>
                    @if ($customer->points_expire_at)
                        <div class="ct-hint mt-1">
                            <i class="bi bi-hourglass-split me-1"></i>
                            Điểm hiện tại hết hạn {{ $customer->points_expire_at->format('d/m/Y') }} nếu khách không mua hàng.
                        </div>
                    @endif
                </div>
            </section>

            @if ($favorites->isNotEmpty())
                <section class="ct-panel">
                    <div class="ct-panel__head">
                        <h2 class="ct-panel__title"><i class="bi bi-cup-straw"></i> Món yêu thích</h2>
                    </div>
                    <div class="ct-panel__body" style="padding-top:6px">
                        @foreach ($favorites as $favorite)
                            <div class="ct-favorite">
                                <span>{{ $favorite->name }}</span>
                                <span class="ct-favorite__qty">{{ rtrim(rtrim(number_format((float) $favorite->qty, 2, ',', '.'), '0'), ',') }} phần</span>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($canManage)
                <section class="ct-panel">
                    <div class="ct-panel__head">
                        <h2 class="ct-panel__title"><i class="bi bi-coin"></i> Điều chỉnh điểm</h2>
                    </div>
                    <form class="ct-panel__body ct-form" method="POST" action="{{ route('customers.points', $customer) }}">
                        @csrf
                        <label class="form-label" for="adjustPoints">Số điểm (âm để trừ)</label>
                        <input class="form-control mb-2" id="adjustPoints" type="number" name="points" step="1" value="{{ old('points') }}" required>
                        <label class="form-label" for="adjustNote">Lý do</label>
                        <input class="form-control mb-3" id="adjustNote" name="note" maxlength="255" value="{{ old('note') }}"
                               placeholder="VD: tặng sinh nhật, trừ điểm sai…">
                        <button class="btn btn-brand w-100" type="submit"><i class="bi bi-check2 me-1"></i> Cập nhật điểm</button>
                    </form>
                </section>

                <section class="ct-panel">
                    <div class="ct-panel__head">
                        <h2 class="ct-panel__title"><i class="bi bi-pencil-square"></i> Thông tin hồ sơ</h2>
                    </div>
                    <form class="ct-panel__body ct-form" method="POST" action="{{ route('customers.update', $customer) }}">
                        @csrf
                        @method('PUT')
                        <div class="mb-2">
                            <label class="form-label" for="editName">Tên khách</label>
                            <input class="form-control" id="editName" name="name" value="{{ old('name', $customer->name) }}" maxlength="150" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="editPhone">Số điện thoại</label>
                            <input class="form-control" id="editPhone" name="phone" value="{{ old('phone', $customer->phone) }}" maxlength="30" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="editEmail">Email</label>
                            <input class="form-control" id="editEmail" type="email" name="email" value="{{ old('email', $customer->email) }}" maxlength="150">
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="editBirthday">Sinh nhật</label>
                            <input class="form-control" id="editBirthday" type="date" name="birthday"
                                   value="{{ old('birthday', $customer->birthday?->format('Y-m-d')) }}">
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="editAddress">Địa chỉ</label>
                            <input class="form-control" id="editAddress" name="address" value="{{ old('address', $customer->address) }}" maxlength="255">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="editNote">Ghi chú</label>
                            <textarea class="form-control" id="editNote" name="note" rows="2" maxlength="500">{{ old('note', $customer->note) }}</textarea>
                        </div>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="editActive" name="is_active" value="1"
                                   @checked(old('is_active', $customer->is_active))>
                            <label class="form-check-label" for="editActive">Đang hoạt động</label>
                        </div>
                        <button class="btn btn-brand w-100" type="submit"><i class="bi bi-check2 me-1"></i> Lưu thay đổi</button>
                    </form>
                </section>
            @endif
        </div>
    </div>
</div>
@endsection
