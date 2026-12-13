@extends('layouts.pos')

@section('title', 'Nhật ký hoạt động')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/audit.css') }}?v={{ filemtime(public_path('assets/css/audit.css')) }}">
@endpush

@section('content')
<div class="pos-page audit-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-clipboard-data"></i></span>
                Nhật ký hoạt động
            </h1>
            <p class="pos-subtitle">
                Toàn bộ thao tác của nhân viên: tạo/hủy đơn, chuyển bàn, giảm giá, gửi bếp, in phiếu… kèm thời gian, người thực hiện và số tiền liên quan.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-soft" href="{{ route('admin.activity.export', request()->query()) }}">
                <i class="bi bi-download me-1"></i> Xuất CSV
            </a>
            <a class="btn btn-soft" href="{{ route('order.pos') }}">
                <i class="bi bi-grid-3x3-gap me-1"></i> Sơ đồ bàn
            </a>
        </div>
    </div>

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-activity"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['total'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Tổng thao tác</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-people"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['staff'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Nhân viên hoạt động</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-bag-check"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['orders'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Đơn tạo mới</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-cash-coin"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($stats['revenue']) }}</div>
                <div class="stat-card__label">Doanh thu thu tiền</div>
            </div>
        </div>
    </div>

    <div class="al-highlights">
        <span class="al-hl al-hl--danger"><i class="bi bi-x-octagon"></i> Hủy đơn: <strong>{{ number_format($stats['cancels'], 0, ',', '.') }}</strong></span>
        <span class="al-hl al-hl--warning"><i class="bi bi-percent"></i> Giảm giá: <strong>{{ vnd($stats['discounts']) }}</strong></span>
        <span class="al-hl al-hl--print"><i class="bi bi-printer"></i> Lượt in phiếu: <strong>{{ number_format($stats['prints'], 0, ',', '.') }}</strong></span>
    </div>

    <div class="al-presets" role="tablist" aria-label="Khoảng thời gian">
        @foreach ($presets as $key => $preset)
            <a class="al-preset {{ $filters['preset'] === $key ? 'is-active' : '' }}"
               href="{{ route('admin.activity.index', array_merge(request()->except(['from', 'to', 'page', 'preset']), $preset['query'])) }}">
                {{ $preset['label'] }}
            </a>
        @endforeach
        @if ($filters['preset'] === 'custom')
            <span class="al-preset is-active">
                {{ $filters['from']?->format('d/m') }} – {{ $filters['to']?->format('d/m') }}
            </span>
        @endif
    </div>

    <form method="GET" action="{{ route('admin.activity.index') }}" class="al-filters">
        <div class="al-field">
            <label for="from">Từ ngày</label>
            <input type="date" id="from" name="from" value="{{ $filters['from']?->format('Y-m-d') }}" class="form-control form-control-sm">
        </div>
        <div class="al-field">
            <label for="to">Đến ngày</label>
            <input type="date" id="to" name="to" value="{{ $filters['to']?->format('Y-m-d') }}" class="form-control form-control-sm">
        </div>
        <div class="al-field">
            <label for="user_id">Nhân viên</label>
            <select id="user_id" name="user_id" class="form-select form-select-sm">
                <option value="">Tất cả nhân viên</option>
                @foreach ($users as $user)
                    @php
                        $userName = trim((string) $user->name);
                        $userHandle = trim((string) $user->username);
                        $userLabel = $userName !== '' ? $userName : $userHandle;
                        $showHandle = $userHandle !== '' && $userHandle !== $userName;
                        $isArchived = $user->deleted_at !== null;
                    @endphp
                    <option value="{{ $user->id }}" @selected((int) $filters['user_id'] === $user->id)>
                        {{ $userLabel }}{{ $showHandle ? ' ('.$userHandle.')' : '' }}{{ $isArchived ? ' — đã lưu trữ' : '' }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="al-field">
            <label for="category">Nhóm</label>
            <select id="category" name="category" class="form-select form-select-sm">
                <option value="">Tất cả nhóm</option>
                @foreach ($categories as $key => $category)
                    <option value="{{ $key }}" @selected($filters['category'] === $key)>{{ $category['label'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="al-field al-field--grow">
            <label for="q">Tìm kiếm</label>
            <input type="search" id="q" name="q" value="{{ $filters['q'] }}" class="form-control form-control-sm"
                   placeholder="Mã đơn, tên nhân viên, bàn, nội dung, IP, trình duyệt…">
        </div>
        <div class="al-field al-field--actions">
            <button class="btn btn-brand btn-sm" type="submit"><i class="bi bi-funnel me-1"></i> Lọc</button>
            <a class="btn btn-soft btn-sm" href="{{ route('admin.activity.index') }}">Xóa lọc</a>
        </div>
    </form>

    <div class="al-grid">
        <section class="al-card al-card--logs">
            <header class="al-card__head">
                <div>
                    <h2 class="al-card__title">Dòng thời gian</h2>
                    <span class="text-muted" style="font-size:12px">
                        {{ number_format($logs->total(), 0, ',', '.') }} bản ghi · trang {{ $logs->currentPage() }}/{{ $logs->lastPage() }}
                    </span>
                </div>
                <label class="al-auto">
                    <input type="checkbox" id="autoRefresh"> Tự động làm mới
                </label>
            </header>

            @include('audit::partials.logs', ['logs' => $logs])

            {{ $logs->links() }}
        </section>

        <aside class="al-card al-card--staff">
            <header class="al-card__head">
                <div>
                    <h2 class="al-card__title">Tổng hợp theo nhân viên</h2>
                    <span class="text-muted" style="font-size:12px">Trong khoảng đang xem</span>
                </div>
            </header>

            @forelse ($staff as $row)
                <div class="al-staff">
                    <div class="al-staff__top">
                        <div class="al-user">
                            <span class="al-avatar">{{ mb_strtoupper(mb_substr(trim($row->user_name), 0, 1)) }}</span>
                            <span>
                                <span class="al-staff__name">{{ $row->user_name }}</span>
                                <span class="al-staff__role">
                                    {{ $row->user_role === 'admin' ? 'Quản trị viên' : ($row->user_role === 'manager' ? 'Quản lý' : 'Nhân viên') }}
                                </span>
                            </span>
                        </div>
                        <span class="al-staff__total">{{ number_format((int) $row->total, 0, ',', '.') }} thao tác</span>
                    </div>
                    <div class="al-staff__stats">
                        <span title="Đơn tạo mới"><i class="bi bi-bag-plus"></i> {{ (int) $row->created }}</span>
                        <span title="Đơn đã thu tiền"><i class="bi bi-cash-coin"></i> {{ (int) $row->checkouts }}</span>
                        <span class="is-danger" title="Đơn hủy"><i class="bi bi-x-octagon"></i> {{ (int) $row->cancels }}</span>
                        <span class="is-warning" title="Lượt giảm giá"><i class="bi bi-percent"></i> {{ (int) $row->discounts }}</span>
                        <span class="al-staff__revenue">{{ vnd_short($row->revenue) }}</span>
                    </div>
                    <a class="al-staff__link" href="{{ route('admin.activity.index', array_merge(request()->except(['page']), ['user_id' => $row->user_id])) }}">
                        Xem nhật ký <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            @empty
                <p class="al-empty al-empty--sm">Chưa có hoạt động nào trong khoảng này.</p>
            @endforelse
        </aside>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const box = document.getElementById('autoRefresh');
        const key = 'posAuditAutoRefresh';
        if (!box) return;

        box.checked = localStorage.getItem(key) === '1';

        let timer = null;
        const sync = () => {
            if (timer) { clearInterval(timer); timer = null; }
            if (box.checked) {
                localStorage.setItem(key, '1');
                timer = setInterval(() => window.location.reload(), 30000);
            } else {
                localStorage.removeItem(key);
            }
        };

        box.addEventListener('change', sync);
        sync();
    })();
</script>
@endpush
