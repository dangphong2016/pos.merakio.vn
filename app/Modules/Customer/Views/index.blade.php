@extends('layouts.pos')

@section('title', 'Khách hàng thân thiết')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/customer.css') }}?v={{ filemtime(public_path('assets/css/customer.css')) }}">
@endpush

@section('content')
<div class="pos-page ct-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-people-fill"></i></span>
                Khách hàng thân thiết
            </h1>
            <p class="pos-subtitle">
                Hồ sơ khách, điểm tích luỹ và lịch sử mua. Khách được tạo tự động khi thu ngân nhập số điện thoại ở màn hình bán hàng.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('order.pos') }}">
                <i class="bi bi-grid-3x3-gap me-1"></i> Sơ đồ bàn
            </a>
            <button class="btn btn-brand" type="button" data-bs-toggle="modal" data-bs-target="#customerCreateModal">
                <i class="bi bi-person-plus me-1"></i> Thêm khách
            </button>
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
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-people"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['total'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Tổng khách hàng</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-coin"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['points_total'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Điểm đang lưu hành</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-gem"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['with_points'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Khách có điểm</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-person-plus"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['new_month'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Khách mới tháng này</div>
            </div>
        </div>
    </div>

    <section class="ct-panel">
        <form class="ct-filters" method="GET" action="{{ route('customers.index') }}" id="customerFilterForm">
            <div class="ct-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                       placeholder="Tìm theo tên, SĐT, mã khách hoặc email…" aria-label="Tìm khách hàng">
            </div>

            <select name="tier" class="form-select" data-auto-submit aria-label="Hạng thành viên">
                <option value="">Mọi hạng</option>
                @foreach ($tiers as $key => $tier)
                    <option value="{{ $key }}" @selected($filters['tier'] === $key)>{{ $tier['label'] }}</option>
                @endforeach
            </select>

            <select name="sort" class="form-select" data-auto-submit aria-label="Sắp xếp">
                <option value="recent" @selected($filters['sort'] === 'recent')>Mua gần đây</option>
                <option value="spent" @selected($filters['sort'] === 'spent')>Chi tiêu cao</option>
                <option value="points" @selected($filters['sort'] === 'points')>Nhiều điểm</option>
                <option value="name" @selected($filters['sort'] === 'name')>Tên A → Z</option>
            </select>

            <button class="btn btn-soft" type="submit"><i class="bi bi-funnel me-1"></i> Lọc</button>
            @if ($filters['q'] !== '' || $filters['tier'] !== '' || $filters['sort'] !== 'recent')
                <a class="btn btn-ghost" href="{{ route('customers.index') }}">Xoá lọc</a>
            @endif
        </form>

        <div class="ct-table-wrap">
            <table class="ct-table">
                <thead>
                    <tr>
                        <th>Khách hàng</th>
                        <th>Hạng</th>
                        <th class="ct-num">Điểm</th>
                        <th class="ct-num">Chi tiêu</th>
                        <th class="ct-num">Số đơn</th>
                        <th>Lần mua cuối</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($customers as $customer)
                        <tr data-href="{{ route('customers.show', $customer) }}"
                            aria-label="Xem hồ sơ {{ $customer->name }}">
                            <td>
                                <div class="ct-person">
                                    <div class="ct-person__name">
                                        {{ $customer->name }}
                                        @unless ($customer->is_active)
                                            <span class="badge-soft">Tạm ẩn</span>
                                        @endunless
                                    </div>
                                    <div class="ct-person__meta">
                                        <span>{{ $customer->phone }}</span>
                                        @if ($customer->code)
                                            <span class="ct-code">{{ $customer->code }}</span>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="ct-tier" style="background:{{ $customer->tier_color }}1a;color:{{ $customer->tier_color }}">
                                    <i class="bi {{ $customer->tier_icon }}"></i> {{ $customer->tier_label }}
                                </span>
                            </td>
                            <td class="ct-num">
                                <span class="ct-points">{{ number_format((int) $customer->points_balance, 0, ',', '.') }}
                                    <small>{{ vnd($customer->points_value) }}</small>
                                </span>
                            </td>
                            <td class="ct-num">{{ vnd($customer->total_spent) }}</td>
                            <td class="ct-num">{{ number_format((int) $customer->total_orders, 0, ',', '.') }}</td>
                            <td>
                                @if ($customer->last_order_at)
                                    <div>{{ $customer->last_order_at->format('d/m/Y') }}</div>
                                    <div class="ct-hint">{{ $customer->last_order_at->diffForHumans(short: true) }}</div>
                                @else
                                    <span class="ct-hint">Chưa mua</span>
                                @endif
                            </td>
                            <td class="ct-num">
                                <a class="btn btn-soft btn-sm" href="{{ route('customers.show', $customer) }}">
                                    Hồ sơ <i class="bi bi-chevron-right"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="ct-empty">
                                    <i class="bi bi-people"></i>
                                    Chưa có khách hàng nào khớp bộ lọc.
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($customers->hasPages())
            <div class="ct-pagination">
                {{ $customers->links('pagination.pos-simple') }}
            </div>
        @endif
    </section>
</div>

{{-- Thêm khách hàng --}}
<div class="modal fade" id="customerCreateModal" tabindex="-1" aria-labelledby="customerCreateTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" action="{{ route('customers.store') }}">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="customerCreateTitle"><i class="bi bi-person-plus me-1"></i> Thêm khách hàng</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body ct-form">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="newCustomerName">Tên khách <span class="text-danger">*</span></label>
                        <input class="form-control" id="newCustomerName" name="name" value="{{ old('name') }}" maxlength="150" required>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="newCustomerPhone">Số điện thoại <span class="text-danger">*</span></label>
                        <input class="form-control" id="newCustomerPhone" name="phone" value="{{ old('phone') }}" maxlength="30" required>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="newCustomerBirthday">Sinh nhật</label>
                        <input class="form-control" id="newCustomerBirthday" type="date" name="birthday" value="{{ old('birthday') }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="newCustomerEmail">Email</label>
                        <input class="form-control" id="newCustomerEmail" type="email" name="email" value="{{ old('email') }}" maxlength="150">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="newCustomerAddress">Địa chỉ</label>
                        <input class="form-control" id="newCustomerAddress" name="address" value="{{ old('address') }}" maxlength="255">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="newCustomerNote">Ghi chú</label>
                        <textarea class="form-control" id="newCustomerNote" name="note" rows="2" maxlength="500">{{ old('note') }}</textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-brand"><i class="bi bi-check2 me-1"></i> Tạo hồ sơ</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        document.querySelectorAll('#customerFilterForm [data-auto-submit]').forEach(function (el) {
            el.addEventListener('change', function () {
                document.getElementById('customerFilterForm').submit();
            });
        });

        document.querySelectorAll('.ct-table tr[data-href]').forEach(function (row) {
            row.addEventListener('click', function (event) {
                if (event.target.closest('a, button, form, input, select')) return;
                window.location.href = row.dataset.href;
            });
        });

        @if ($errors->any())
            var modal = document.getElementById('customerCreateModal');
            if (modal && window.bootstrap) {
                window.bootstrap.Modal.getOrCreateInstance(modal).show();
            }
        @endif
    })();
</script>
@endpush
