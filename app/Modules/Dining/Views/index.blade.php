@extends('layouts.pos')

@section('title', 'Bàn & khu vực')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/dining.css') }}?v={{ filemtime(public_path('assets/css/dining.css')) }}">
@endpush

@section('content')
@php
    $statusMeta = [
        'available' => ['Bàn trống', 'green', 'bi-check2-circle'],
        'occupied' => ['Đang có khách', 'amber', 'bi-people'],
        'reserved' => ['Đặt trước', 'violet', 'bi-bookmark-star'],
    ];
@endphp

<div class="pos-page dn-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-grid-3x3-gap-fill"></i></span>
                Bàn &amp; khu vực
            </h1>
            <p class="pos-subtitle">
                Quản lý sơ đồ bàn, sức chứa và mã QR gọi món tại bàn. Đơn khách tự gọi đi thẳng vào sơ đồ bàn và màn hình bếp.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('admin.dining.areas.index') }}">
                <i class="bi bi-diagram-3 me-1"></i> Khu vực
            </a>
            <a class="btn btn-soft" href="{{ route('admin.dining.qr', ['area' => $activeAreaFilter ?: null]) }}">
                <i class="bi bi-qr-code me-1"></i> In mã QR
            </a>
            <a class="btn btn-brand" href="{{ route('admin.dining.tables.create', ['area' => $activeAreaFilter ?: null]) }}">
                <i class="bi bi-plus-lg me-1"></i> Thêm bàn
            </a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show dn-flash" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show dn-flash" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ $errors->first() }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-diagram-3"></i></div>
            <div>
                <div class="stat-card__value">{{ $stats['areas_active'] }}/{{ $stats['areas'] }}</div>
                <div class="stat-card__label">Khu vực đang dùng</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-grid-3x3-gap"></i></div>
            <div>
                <div class="stat-card__value">{{ $stats['tables_active'] }}/{{ $stats['tables'] }}</div>
                <div class="stat-card__label">Bàn đang hoạt động</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-people"></i></div>
            <div>
                <div class="stat-card__value">{{ $stats['occupied'] }}</div>
                <div class="stat-card__label">Bàn đang có khách</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-qr-code-scan"></i></div>
            <div>
                <div class="stat-card__value">{{ $qrOrdersToday }}</div>
                <div class="stat-card__label">Đơn khách gọi QR hôm nay</div>
            </div>
        </div>
    </div>

    <div class="dn-filterbar">
        <a class="dn-chip {{ $activeAreaFilter === 0 ? 'is-active' : '' }}" href="{{ route('admin.dining.index') }}">
            Tất cả <span>{{ $stats['tables'] }}</span>
        </a>
        @foreach ($filterAreas as $area)
            <a class="dn-chip {{ $activeAreaFilter === $area->id ? 'is-active' : '' }}"
               href="{{ route('admin.dining.index', ['area' => $area->id]) }}">
                {{ $area->name }} <span>{{ $area->tables->count() }}</span>
            </a>
        @endforeach
        <span class="dn-filterbar__hint">
            <i class="bi bi-qr-code"></i> {{ $stats['qr_ready'] }}/{{ $stats['tables'] }} bàn đã có mã QR
        </span>
    </div>

    @if ($areas->isEmpty())
        <section class="dn-empty">
            <div class="dn-empty__icon"><i class="bi bi-diagram-3"></i></div>
            <h2>Chưa có khu vực nào</h2>
            <p>Tạo khu vực đầu tiên (Tầng trệt, Tầng lầu, Sân vườn…) rồi thêm bàn vào từng khu.</p>
            <a class="btn btn-brand" href="{{ route('admin.dining.areas.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Tạo khu vực
            </a>
        </section>
    @else
        @foreach ($areas as $area)
            <section class="dn-area {{ $area->isActive() ? '' : 'is-off' }}">
                <header class="dn-area__head">
                    <div class="dn-area__title">
                        <span class="dn-area__icon"><i class="bi bi-geo-alt"></i></span>
                        <div>
                            <h2>{{ $area->name }} <span class="dn-area__code">{{ $area->code }}</span></h2>
                            <div class="dn-area__meta">
                                {{ $area->tables->count() }} bàn
                                · {{ (int) $area->tables->sum('capacity') }} chỗ
                                @if (! $area->isActive())
                                    · <span class="dn-pill dn-pill--muted">Tạm ẩn</span>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="dn-area__actions">
                        <a class="btn btn-ghost btn-sm" href="{{ route('admin.dining.tables.create', ['area' => $area->id]) }}">
                            <i class="bi bi-plus-lg me-1"></i> Thêm bàn
                        </a>
                        <a class="btn btn-ghost btn-sm" href="{{ route('admin.dining.areas.edit', $area) }}">
                            <i class="bi bi-pencil me-1"></i> Sửa khu vực
                        </a>
                        <a class="btn btn-ghost btn-sm" href="{{ route('admin.dining.qr', ['area' => $area->id]) }}">
                            <i class="bi bi-qr-code me-1"></i> QR
                        </a>
                    </div>
                </header>

                @if ($area->tables->isEmpty())
                    <div class="dn-area__empty">
                        <i class="bi bi-plus-square"></i>
                        Khu vực chưa có bàn nào.
                        <a href="{{ route('admin.dining.tables.create', ['area' => $area->id]) }}">Thêm bàn đầu tiên</a>
                    </div>
                @else
                    <div class="dn-tiles">
                        @foreach ($area->tables as $table)
                            @php
                                $openOrder = $table->openOrder;
                                $statusKey = $openOrder ? 'occupied' : $table->status;
                                [$statusLabel, $statusTone, $statusIcon] = $statusMeta[$statusKey] ?? ['Không rõ', 'muted', 'bi-dash'];
                            @endphp
                            <article class="dn-tile dn-tile--{{ $statusTone }} {{ $table->is_active ? '' : 'is-off' }}" id="table-{{ $table->id }}">
                                <header class="dn-tile__head">
                                    <span class="dn-tile__code">{{ $table->table_code }}</span>
                                    <span class="dn-pill dn-pill--{{ $statusTone }}">
                                        <i class="bi {{ $statusIcon }}"></i> {{ $statusLabel }}
                                    </span>
                                </header>

                                <div class="dn-tile__name">{{ $table->name }}</div>

                                <div class="dn-tile__meta">
                                    <span><i class="bi bi-person"></i> {{ $table->capacity }} chỗ</span>
                                    <span><i class="bi bi-qr-code"></i> {{ $table->qr_token ? 'QR sẵn sàng' : 'Chưa có QR' }}</span>
                                    @if (! $table->is_active)
                                        <span class="dn-tile__flag">Tạm ẩn</span>
                                    @endif
                                </div>

                                @if ($openOrder)
                                    <a class="dn-tile__order" href="{{ route('order.edit', $openOrder) }}">
                                        <span class="dn-tile__order-code">
                                            <i class="bi {{ $openOrder->source === 'qr' ? 'bi-qr-code-scan' : 'bi-receipt' }}"></i>
                                            {{ $openOrder->code }}
                                        </span>
                                        <span class="dn-tile__order-total">{{ vnd($openOrder->total) }}</span>
                                    </a>
                                @else
                                    <div class="dn-tile__orderslot">Bàn đang trống</div>
                                @endif

                                <footer class="dn-tile__foot">
                                    <a class="dn-icon" href="{{ route('admin.dining.tables.edit', $table) }}" title="Sửa bàn">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <a class="dn-icon" href="{{ route('admin.dining.qr', ['area' => $area->id]) }}#table-{{ $table->id }}" title="In mã QR">
                                        <i class="bi bi-qr-code"></i>
                                    </a>

                                    @if (! $openOrder)
                                        <form method="POST" action="{{ route('admin.dining.tables.status', $table) }}">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="status" value="{{ $table->status === 'reserved' ? 'available' : 'reserved' }}">
                                            <button class="dn-icon" type="submit"
                                                    title="{{ $table->status === 'reserved' ? 'Bỏ đặt trước' : 'Đánh dấu đặt trước' }}">
                                                <i class="bi {{ $table->status === 'reserved' ? 'bi-bookmark-dash' : 'bi-bookmark-star' }}"></i>
                                            </button>
                                        </form>
                                    @endif

                                    <form method="POST" action="{{ route('admin.dining.tables.active', $table) }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="is_active" value="{{ $table->is_active ? 0 : 1 }}">
                                        <button class="dn-icon" type="submit" {{ $openOrder ? 'disabled' : '' }}
                                                title="{{ $table->is_active ? 'Tạm ẩn bàn' : 'Bật lại bàn' }}">
                                            <i class="bi {{ $table->is_active ? 'bi-eye-slash' : 'bi-eye' }}"></i>
                                        </button>
                                    </form>
                                </footer>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>
        @endforeach
    @endif
</div>
@endsection
