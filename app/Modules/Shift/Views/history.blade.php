@extends('layouts.pos')

@section('title', 'Lịch sử ca làm việc')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/shift.css') }}?v={{ filemtime(public_path('assets/css/shift.css')) }}">
@endpush

@section('content')
<div class="pos-page shift-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-list-ul"></i></span>
                Lịch sử ca
            </h1>
            <p class="pos-subtitle">
                {{ $manager ? 'Toàn bộ ca làm việc của nhân viên, kèm doanh thu và chênh lệch tiền mặt để đối soát.' : 'Các ca bạn đã mở hoặc phụ trách, kèm doanh thu và chênh lệch tiền mặt.' }}
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-soft" href="{{ route('shift.history.export', request()->query()) }}">
                <i class="bi bi-download me-1"></i> Xuất CSV
            </a>
            @if ($manager)
                <a class="btn btn-brand" href="{{ route('shift.index') }}">
                    <i class="bi bi-clock-history me-1"></i> Ca của tôi
                </a>
            @else
                <a class="btn btn-brand" href="{{ route('shift.index') }}">
                    <i class="bi bi-clock-history me-1"></i> Ca của tôi
                </a>
            @endif
        </div>
    </div>

    @if (session('success'))
        <div class="alert-soft-success mb-3">{{ session('success') }}</div>
    @endif

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-clock-history"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['shifts'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Số ca</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-cash-coin"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($stats['revenue']) }}</div>
                <div class="stat-card__label">Tổng doanh thu</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:{{ $stats['difference'] == 0 ? 'var(--pos-green-soft)' : 'var(--pos-red-soft)' }};color:{{ $stats['difference'] == 0 ? '#0b7a44' : '#b91c1c' }}"><i class="bi bi-sliders"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($stats['difference']) }}</div>
                <div class="stat-card__label">Chênh lệch tiền mặt</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-exclamation-diamond"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['disputed'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Ca cần xử lý · {{ $stats['open'] }} đang mở</div>
            </div>
        </div>
    </div>

    <div class="al-presets sh-presets">
        @foreach ($presets as $key => $preset)
            <a class="al-preset {{ $filters['preset'] === $key ? 'is-active' : '' }}"
               href="{{ route('shift.history', array_merge(request()->except(['from', 'to', 'page', 'preset']), $preset['query'])) }}">
                {{ $preset['label'] }}
            </a>
        @endforeach
        @if ($filters['preset'] === 'custom')
            <span class="al-preset is-active">{{ $filters['from']?->format('d/m') }} – {{ $filters['to']?->format('d/m') }}</span>
        @endif
    </div>

    <form method="GET" action="{{ route('shift.history') }}" class="sh-filters">
        <input type="hidden" name="preset" value="{{ $filters['preset'] === 'custom' ? 'custom' : $filters['preset'] }}">
        @if ($filters['from'])
            <input type="hidden" name="from" value="{{ $filters['from']->format('Y-m-d') }}">
        @endif
        @if ($filters['to'])
            <input type="hidden" name="to" value="{{ $filters['to']->format('Y-m-d') }}">
        @endif
        <div class="sh-filter">
            <i class="bi bi-search"></i>
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Tìm mã ca, ghi chú…">
        </div>
        @if ($manager)
            <select name="user_id" class="sh-select" aria-label="Nhân viên">
                <option value="">Tất cả nhân viên</option>
                @foreach ($staff as $person)
                    <option value="{{ $person->id }}" @selected($filters['user_id'] === $person->id)>{{ $person->name }}</option>
                @endforeach
            </select>
        @endif
        <select name="status" class="sh-select" aria-label="Trạng thái ca">
            <option value="">Mọi trạng thái</option>
            <option value="open" @selected($filters['status'] === 'open')>Đang mở</option>
            <option value="closed" @selected($filters['status'] === 'closed')>Đã đóng</option>
        </select>
        <select name="reconcile" class="sh-select" aria-label="Đối soát">
            <option value="">Mọi đối soát</option>
            <option value="pending" @selected($filters['reconcile'] === 'pending')>Chờ đối soát</option>
            <option value="ok" @selected($filters['reconcile'] === 'ok')>Đã khớp</option>
            <option value="disputed" @selected($filters['reconcile'] === 'disputed')>Có chênh lệch</option>
        </select>
        <button class="btn btn-brand"><i class="bi bi-funnel me-1"></i> Lọc</button>
    </form>

    <div class="sh-card">
        <div class="sh-table-wrap">
            <table class="sh-table sh-table--history">
                <thead>
                    <tr>
                        <th>Mã ca</th>
                        <th>Nhân viên</th>
                        <th>Thời gian</th>
                        <th class="text-end">Doanh thu</th>
                        <th class="text-end">Kiểm đếm</th>
                        <th class="text-end">Chênh lệch</th>
                        <th>Trạng thái</th>
                        <th>Đối soát</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($shifts as $row)
                        @php
                            $rowDiff = $row->difference !== null ? (float) $row->difference : null;
                            $rowRevenue = $row->isOpen() ? $row->liveSummary()['total_revenue'] : (float) $row->total_revenue;
                        @endphp
                        <tr>
                            <td><a class="sh-row-code" href="{{ route('shift.show', $row) }}">{{ $row->code }}</a></td>
                            <td>
                                <span class="sh-row-staff">{{ $row->user?->name ?? '—' }}</span>
                                <span class="sh-row-role">{{ $row->user?->role_label }}</span>
                            </td>
                            <td>
                                <span class="sh-row-time">{{ $row->opened_at?->format('H:i d/m') }}</span>
                                <span class="sh-row-role">{{ $row->closed_at?->format('H:i d/m') ?? 'đang mở' }} · {{ $row->duration_label }}</span>
                            </td>
                            <td class="text-end fw-semibold">{{ vnd($rowRevenue) }}</td>
                            <td class="text-end">{{ $row->counted_cash !== null ? vnd($row->counted_cash) : '—' }}</td>
                            <td class="text-end">
                                @if ($rowDiff === null)
                                    <span class="text-muted">—</span>
                                @else
                                    <span class="sh-diff-chip {{ abs($rowDiff) < 1 ? 'is-zero' : ($rowDiff > 0 ? 'is-plus' : 'is-minus') }}">
                                        {{ $rowDiff > 0 ? '+' : '' }}{{ vnd($rowDiff) }}
                                    </span>
                                @endif
                            </td>
                            <td>
                                <span class="sh-badge {{ $row->isOpen() ? 'sh-badge--live' : 'sh-badge--closed' }}">
                                    @if ($row->isOpen())<span class="sh-live-dot"></span>@endif {{ $row->status_label }}
                                </span>
                            </td>
                            <td>
                                <span class="sh-recon-badge sh-recon-badge--{{ $row->reconcile_status ?? 'pending' }}">{{ $row->reconcile_label }}</span>
                            </td>
                            <td class="text-end">
                                <a class="btn btn-soft btn-sm" href="{{ route('shift.show', $row) }}">Chi tiết</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9">
                                <div class="sh-empty"><i class="bi bi-inbox"></i><p>Không có ca nào khớp bộ lọc.</p></div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($shifts->hasPages())
        <div class="pos-pagination-card">
            {{ $shifts->links() }}
        </div>
    @endif
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/shift.js') }}?v={{ filemtime(public_path('assets/js/shift.js')) }}"></script>
@endpush
