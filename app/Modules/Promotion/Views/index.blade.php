@extends('layouts.pos')

@section('title', 'Khuyến mãi')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/promotion.css') }}?v={{ filemtime(public_path('assets/css/promotion.css')) }}">
@endpush

@section('content')
@php
    $hasFilters = $filters['q'] !== '' || $filters['type'] !== '' || $filters['state'] !== '' || $filters['sort'] !== 'priority';
@endphp
<div class="pos-page pm-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-ticket-perforated"></i></span>
                Quản lý khuyến mãi
            </h1>
            <p class="pos-subtitle">
                Thiết lập voucher, combo và happy hour cho quán: mức ưu đãi, điều kiện áp dụng,
                thời gian chạy và giới hạn lượt dùng.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('admin.promotions.export', request()->query()) }}">
                <i class="bi bi-download me-1"></i> Xuất CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.promotions.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Tạo khuyến mãi
            </a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show pm-flash" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show pm-flash" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-ticket-perforated"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['total'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Tổng chương trình</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-broadcast"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['running'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Đang chạy</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-people"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['used'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Tổng lượt đã dùng</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-hourglass-split"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['ending'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Kết thúc trong 7 ngày</div>
            </div>
        </div>
    </div>

    <section class="pm-panel">
        <form class="pm-filters" method="GET" action="{{ route('admin.promotions.index') }}" id="pmFilterForm">
            <div class="pm-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                       placeholder="Tìm theo mã, tên hoặc mô tả…" aria-label="Tìm chương trình khuyến mãi">
                @if ($filters['q'] !== '')
                    <a href="{{ route('admin.promotions.index', array_filter(['type' => $filters['type'], 'state' => $filters['state'], 'sort' => $filters['sort'] === 'priority' ? null : $filters['sort']])) }}"
                       class="pm-search__clear" title="Xóa từ khóa"><i class="bi bi-x-lg"></i></a>
                @endif
            </div>

            <select name="type" class="form-select pm-select" aria-label="Hình thức" data-auto-submit>
                <option value="">Mọi hình thức</option>
                @foreach ($types as $key => $type)
                    <option value="{{ $key }}" @selected($filters['type'] === $key)>{{ $type['label'] }}</option>
                @endforeach
            </select>

            <select name="sort" class="form-select pm-select" aria-label="Sắp xếp" data-auto-submit>
                <option value="priority" @selected($filters['sort'] === 'priority')>Ưu tiên cao trước</option>
                <option value="newest" @selected($filters['sort'] === 'newest')>Mới tạo gần đây</option>
                <option value="usage" @selected($filters['sort'] === 'usage')>Dùng nhiều nhất</option>
                <option value="ending" @selected($filters['sort'] === 'ending')>Sắp kết thúc</option>
                <option value="name" @selected($filters['sort'] === 'name')>Tên A → Z</option>
            </select>

            @if ($filters['state'] !== '')
                <input type="hidden" name="state" value="{{ $filters['state'] }}">
            @endif

            <button class="btn btn-soft pm-filter-submit" type="submit">
                <i class="bi bi-funnel me-1"></i> Lọc
            </button>

            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('admin.promotions.index') }}">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Đặt lại
                </a>
            @endif
        </form>

        <div class="pm-chips" role="tablist" aria-label="Trạng thái chương trình">
            <a class="pm-chip {{ $filters['state'] === '' ? 'is-active' : '' }}"
               href="{{ route('admin.promotions.index', array_filter(['q' => $filters['q'] ?: null, 'type' => $filters['type'] ?: null, 'sort' => $filters['sort'] === 'priority' ? null : $filters['sort']])) }}">
                Tất cả <span class="pm-chip__count">{{ number_format($stats['total'], 0, ',', '.') }}</span>
            </a>
            @foreach ($states as $key => $state)
                <a class="pm-chip pm-chip--{{ $state['tone'] }} {{ $filters['state'] === $key ? 'is-active' : '' }}"
                   href="{{ route('admin.promotions.index', array_filter(['q' => $filters['q'] ?: null, 'type' => $filters['type'] ?: null, 'sort' => $filters['sort'] === 'priority' ? null : $filters['sort'], 'state' => $key])) }}">
                    <i class="bi {{ $state['icon'] }}"></i>
                    {{ $state['label'] }} <span class="pm-chip__count">{{ number_format($counts[$key] ?? 0, 0, ',', '.') }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="pm-table-card">
        <header class="pm-table-head">
            <div>
                <h2 class="pm-table-title">Danh sách chương trình</h2>
                <span class="pm-table-sub">
                    {{ $promotions->total() }} chương trình
                    @if ($hasFilters) · đang áp dụng bộ lọc @endif
                </span>
            </div>
            <span class="pm-table-hint"><i class="bi bi-info-circle me-1"></i>Nhấn vào dòng để chỉnh sửa</span>
        </header>

        <div class="pm-table-wrap">
            <table class="pm-table">
                <thead>
                    <tr>
                        <th class="pm-col-program">Chương trình</th>
                        <th class="pm-col-type">Hình thức</th>
                        <th class="pm-col-value">Ưu đãi</th>
                        <th class="pm-col-time">Thời gian</th>
                        <th class="pm-col-usage">Lượt dùng</th>
                        <th class="pm-col-state">Trạng thái</th>
                        <th class="pm-col-actions"><span class="visually-hidden">Thao tác</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($promotions as $promotion)
                        @php $meta = $promotion->type_meta; @endphp
                        <tr class="pm-row" data-href="{{ route('admin.promotions.edit', $promotion) }}" tabindex="0"
                            aria-label="Chỉnh sửa {{ $promotion->name }}">
                            <td class="pm-col-program">
                                <div class="pm-program">
                                    <div class="pm-program__meta">
                                        <span class="pm-code">{{ $promotion->code }}</span>
                                        <span class="pm-dot" aria-hidden="true">•</span>
                                        <span class="pm-priority" title="Độ ưu tiên">Ưu tiên {{ $promotion->priority }}</span>
                                        @if ($promotion->items_count > 0)
                                            <span class="pm-items-count" title="{{ $promotion->items_count }} món áp dụng">
                                                <i class="bi bi-box-seam"></i> {{ $promotion->items_count }} món
                                            </span>
                                        @endif
                                    </div>
                                    <div class="pm-program__name">{{ $promotion->name }}</div>
                                    <div class="pm-program__desc">{{ $promotion->description ?: 'Chưa có mô tả cho chương trình này.' }}</div>
                                </div>
                            </td>
                            <td class="pm-col-type">
                                <span class="pm-type pm-type--{{ $meta['tone'] }}">
                                    <i class="bi {{ $meta['icon'] }}"></i> {{ $meta['label'] }}
                                </span>
                            </td>
                            <td class="pm-col-value">
                                <div class="pm-value__headline">{{ $promotion->discount_headline }}</div>
                                @foreach (array_slice($promotion->condition_labels, 0, 2) as $line)
                                    <div class="pm-value__line">{{ $line }}</div>
                                @endforeach
                            </td>
                            <td class="pm-col-time">
                                <div class="pm-time__range">{{ $promotion->schedule_label }}</div>
                                @if ($promotion->time_window_label)
                                    <div class="pm-time__window">
                                        <i class="bi bi-clock"></i> {{ $promotion->time_window_label }}
                                    </div>
                                @endif
                                @if ($promotion->weekdays_label)
                                    <div class="pm-time__days">{{ $promotion->weekdays_label }}</div>
                                @endif
                            </td>
                            <td class="pm-col-usage">
                                <div class="pm-usage">
                                    <div class="pm-usage__label">{{ $promotion->usage_label }}</div>
                                    @if ($promotion->usage_limit)
                                        <div class="pm-usage__bar pm-usage__bar--{{ $promotion->usage_percent >= 90 ? 'danger' : ($promotion->usage_percent >= 60 ? 'warning' : 'ok') }}">
                                            <span style="width: {{ $promotion->usage_percent }}%"></span>
                                        </div>
                                        <div class="pm-usage__pct">{{ $promotion->usage_percent }}%</div>
                                    @else
                                        <div class="pm-usage__bar pm-usage__bar--none"><span style="width: 0"></span></div>
                                        <div class="pm-usage__pct">Không giới hạn</div>
                                    @endif
                                </div>
                            </td>
                            <td class="pm-col-state">
                                <span class="pm-state pm-state--{{ $promotion->state_tone }}">
                                    <i class="bi {{ $promotion->state_icon }}"></i> {{ $promotion->state_label }}
                                </span>
                                <div class="pm-state__hint">{{ $promotion->state_hint }}</div>
                            </td>
                            <td class="pm-col-actions" onclick="event.stopPropagation()">
                                <div class="pm-actions">
                                    @if ($promotion->status === 'active')
                                        <form method="POST" action="{{ route('admin.promotions.toggle', $promotion) }}">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="status" value="paused">
                                            <button class="pm-icon-btn" type="submit" title="Tạm dừng" aria-label="Tạm dừng {{ $promotion->code }}">
                                                <i class="bi bi-pause-fill"></i>
                                            </button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('admin.promotions.toggle', $promotion) }}">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="status" value="active">
                                            <button class="pm-icon-btn pm-icon-btn--on" type="submit" title="Kích hoạt" aria-label="Kích hoạt {{ $promotion->code }}">
                                                <i class="bi bi-play-fill"></i>
                                            </button>
                                        </form>
                                    @endif

                                    <a class="pm-icon-btn" href="{{ route('admin.promotions.edit', $promotion) }}" title="Chỉnh sửa" aria-label="Chỉnh sửa {{ $promotion->code }}">
                                        <i class="bi bi-pencil"></i>
                                    </a>

                                    <div class="dropdown">
                                        <button class="pm-icon-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false"
                                                title="Thêm thao tác" aria-label="Thêm thao tác cho {{ $promotion->code }}">
                                            <i class="bi bi-three-dots"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end pm-menu">
                                            <li>
                                                <a class="dropdown-item" href="{{ route('admin.promotions.edit', $promotion) }}">
                                                    <i class="bi bi-pencil-square"></i> Chỉnh sửa
                                                </a>
                                            </li>
                                            <li>
                                                <form method="POST" action="{{ route('admin.promotions.duplicate', $promotion) }}">
                                                    @csrf
                                                    <button class="dropdown-item" type="submit">
                                                        <i class="bi bi-files"></i> Nhân bản
                                                    </button>
                                                </form>
                                            </li>
                                            <li>
                                                <form method="POST" action="{{ route('admin.promotions.toggle', $promotion) }}">
                                                    @csrf @method('PATCH')
                                                    <input type="hidden" name="status" value="draft">
                                                    <button class="dropdown-item" type="submit">
                                                        <i class="bi bi-file-earmark"></i> Chuyển về nháp
                                                    </button>
                                                </form>
                                            </li>
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <button class="dropdown-item text-danger" type="button"
                                                        data-bs-toggle="modal" data-bs-target="#pmDeleteModal"
                                                        data-delete-action="{{ route('admin.promotions.destroy', $promotion) }}"
                                                        data-delete-name="{{ $promotion->code }} · {{ $promotion->name }}">
                                                    <i class="bi bi-trash3"></i> Xóa chương trình
                                                </button>
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="pm-empty">
                                    <div class="pm-empty__icon"><i class="bi bi-ticket-detailed"></i></div>
                                    <h3>Chưa có chương trình nào</h3>
                                    <p>
                                        @if ($hasFilters)
                                            Không tìm thấy chương trình phù hợp với bộ lọc hiện tại. Thử xóa bộ lọc để xem tất cả.
                                        @else
                                            Tạo chương trình khuyến mãi đầu tiên để thu hút khách hàng.
                                        @endif
                                    </p>
                                    @if ($hasFilters)
                                        <a class="btn btn-soft" href="{{ route('admin.promotions.index') }}">
                                            <i class="bi bi-arrow-counterclockwise me-1"></i> Xóa bộ lọc
                                        </a>
                                    @else
                                        <a class="btn btn-brand" href="{{ route('admin.promotions.create') }}">
                                            <i class="bi bi-plus-lg me-1"></i> Tạo khuyến mãi
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $promotions->links() }}
    </section>
</div>

<div class="modal fade" id="pmDeleteModal" tabindex="-1" aria-labelledby="pmDeleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content pm-modal">
            <div class="modal-body">
                <div class="pm-confirm__icon"><i class="bi bi-trash3"></i></div>
                <h2 class="pm-confirm__title" id="pmDeleteTitle">Xóa chương trình khuyến mãi?</h2>
                <p class="pm-confirm__text">
                    <strong data-delete-name>Chương trình này</strong> sẽ bị xóa vĩnh viễn khỏi hệ thống.
                    Lịch sử đơn hàng đã áp dụng vẫn được giữ nguyên.
                </p>
                <form method="POST" data-delete-form>
                    @csrf @method('DELETE')
                    <div class="pm-confirm__actions">
                        <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="bi bi-trash3 me-1"></i> Xóa chương trình
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        // Nhấn vào dòng để mở trang chỉnh sửa (bỏ qua khi bấm nút/thao tác).
        document.querySelectorAll('.pm-row').forEach(function (row) {
            row.addEventListener('click', function () {
                window.location.href = row.dataset.href;
            });
            row.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' && !event.target.closest('button, a, input, select, form')) {
                    window.location.href = row.dataset.href;
                }
            });
        });

        // Modal xác nhận xóa dùng chung.
        var modal = document.getElementById('pmDeleteModal');
        if (modal) {
            modal.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                if (!button) return;
                modal.querySelector('[data-delete-form]').setAttribute('action', button.dataset.deleteAction);
                modal.querySelector('[data-delete-name]').textContent = button.dataset.deleteName;
            });
        }

        // Tự gửi form khi đổi bộ lọc.
        document.querySelectorAll('[data-auto-submit]').forEach(function (select) {
            select.addEventListener('change', function () {
                var form = select.closest('form');
                if (form) form.submit();
            });
        });
    })();
</script>
@endpush
