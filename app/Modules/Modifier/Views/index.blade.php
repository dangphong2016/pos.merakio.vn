@extends('layouts.pos')

@section('title', 'Tùy chọn món')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/modifier.css') }}?v={{ filemtime(public_path('assets/css/modifier.css')) }}">
@endpush

@section('content')
@php
    $hasFilters = $filters['q'] !== '' || $filters['type'] !== '' || $filters['state'] !== '' || $filters['sort'] !== 'priority';

    $queryWithout = function (array $overrides = []) use ($filters) {
        $params = array_merge([
            'q' => $filters['q'] ?: null,
            'type' => $filters['type'] ?: null,
            'state' => $filters['state'] ?: null,
            'sort' => $filters['sort'] === 'priority' ? null : $filters['sort'],
        ], $overrides);

        return array_filter($params, fn ($value) => $value !== null && $value !== '');
    };
@endphp

<div class="pos-page md-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-sliders"></i></span>
                Tùy chọn món
            </h1>
            <p class="pos-subtitle">
                Quản lý nhóm tùy chọn (mức đường, mức đá, topping…) và từng lựa chọn kèm giá bán.
                Nhóm đang tắt sẽ không hiện trên màn hình bán hàng.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a class="btn btn-brand" href="{{ route('admin.modifiers.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Tạo nhóm tùy chọn
            </a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show md-flash" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show md-flash" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-sliders"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['groups'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Tổng nhóm tùy chọn</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-toggle-on"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['active'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Nhóm đang hoạt động</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-list-ul"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['modifiers'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Tùy chọn trong hệ thống</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-bag-check"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['used'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Nhóm đang gán cho món</div>
            </div>
        </div>
    </div>

    <section class="md-panel">
        <form class="md-filters" method="GET" action="{{ route('admin.modifiers.index') }}">
            <div class="md-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                       placeholder="Tìm nhóm hoặc tên tùy chọn…" aria-label="Tìm nhóm tùy chọn">
                @if ($filters['q'] !== '')
                    <a href="{{ route('admin.modifiers.index', $queryWithout(['q' => null])) }}"
                       class="md-search__clear" title="Xóa từ khóa"><i class="bi bi-x-lg"></i></a>
                @endif
            </div>

            <select name="type" class="form-select md-select" aria-label="Kiểu chọn" data-auto-submit>
                <option value="">Mọi kiểu chọn</option>
                <option value="single" @selected($filters['type'] === 'single')>Chọn 1</option>
                <option value="multiple" @selected($filters['type'] === 'multiple')>Chọn nhiều</option>
            </select>

            <select name="state" class="form-select md-select" aria-label="Trạng thái" data-auto-submit>
                <option value="">Mọi trạng thái</option>
                <option value="active" @selected($filters['state'] === 'active')>Đang hoạt động</option>
                <option value="inactive" @selected($filters['state'] === 'inactive')>Đang tạm ẩn</option>
            </select>

            <select name="sort" class="form-select md-select" aria-label="Sắp xếp" data-auto-submit>
                <option value="priority" @selected($filters['sort'] === 'priority')>Thứ tự hiển thị</option>
                <option value="items" @selected($filters['sort'] === 'items')>Nhiều tùy chọn nhất</option>
                <option value="newest" @selected($filters['sort'] === 'newest')>Mới tạo gần đây</option>
                <option value="name" @selected($filters['sort'] === 'name')>Tên A → Z</option>
            </select>

            <button class="btn btn-soft" type="submit"><i class="bi bi-funnel me-1"></i> Lọc</button>

            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('admin.modifiers.index') }}">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Đặt lại
                </a>
            @endif
        </form>

        <div class="md-result-line">
            <span>{{ $groups->total() }} nhóm tùy chọn</span>
            @if ($hasFilters)<span class="md-dot">•</span><span>đang áp dụng bộ lọc</span>@endif
        </div>
    </section>

    @if ($groups->isEmpty())
        <section class="md-panel md-empty">
            <div class="md-empty__icon"><i class="bi bi-sliders2"></i></div>
            <h2>Chưa có nhóm tùy chọn nào</h2>
            <p>
                @if ($hasFilters)
                    Không tìm thấy nhóm phù hợp với bộ lọc hiện tại.
                @else
                    Tạo nhóm đầu tiên để cấu hình mức đường, mức đá hoặc topping cho món.
                @endif
            </p>
            @if ($hasFilters)
                <a class="btn btn-soft" href="{{ route('admin.modifiers.index') }}">Xóa bộ lọc</a>
            @else
                <a class="btn btn-brand" href="{{ route('admin.modifiers.create') }}">
                    <i class="bi bi-plus-lg me-1"></i> Tạo nhóm tùy chọn
                </a>
            @endif
        </section>
    @else
        <div class="md-grid">
            @foreach ($groups as $group)
                <article class="md-card {{ $group->is_active ? '' : 'is-off' }}">
                    <header class="md-card__head">
                        <div class="md-card__heading">
                            <h2 class="md-card__name">{{ $group->name }}</h2>
                            <span class="md-badge md-badge--{{ $group->is_single ? 'single' : 'multiple' }}">
                                <i class="bi {{ $group->is_single ? 'bi-ui-radios' : 'bi-ui-checks' }}"></i>
                                {{ $group->type_label }}
                            </span>
                        </div>
                        <span class="md-state {{ $group->is_active ? 'is-on' : 'is-off' }}">
                            <i class="bi {{ $group->is_active ? 'bi-broadcast' : 'bi-pause-circle' }}"></i>
                            {{ $group->is_active ? 'Đang bật' : 'Tạm ẩn' }}
                        </span>
                    </header>

                    <div class="md-card__meta">
                        <span><i class="bi bi-sliders2"></i> {{ $group->rule_label }}</span>
                        <span><i class="bi bi-list-ul"></i> {{ $group->modifiers_count }} tùy chọn</span>
                        <span><i class="bi bi-bag"></i> {{ $group->products_count }} món</span>
                        <span><i class="bi bi-sort-numeric-down"></i> Thứ tự {{ $group->sort_order }}</span>
                    </div>

                    <ul class="md-list">
                        @foreach ($group->modifiers->take(7) as $modifier)
                            <li class="{{ $modifier->is_active ? '' : 'is-off' }}">
                                <span class="md-list__name">
                                    {{ $modifier->name }}
                                    @if ($modifier->is_default)
                                        <i class="bi bi-star-fill md-list__star" title="Tùy chọn mặc định"></i>
                                    @endif
                                </span>
                                <span class="md-list__price">
                                    {{ (float) $modifier->price > 0 ? vnd($modifier->price) : 'Miễn phí' }}
                                </span>
                            </li>
                        @endforeach

                        @if ($group->modifiers_count > 7)
                            <li class="md-list__more">
                                <i class="bi bi-three-dots"></i>
                                và {{ $group->modifiers_count - 7 }} tùy chọn khác
                            </li>
                        @endif
                    </ul>

                    <footer class="md-card__foot">
                        <a class="btn btn-soft btn-sm" href="{{ route('admin.modifiers.edit', $group) }}">
                            <i class="bi bi-pencil me-1"></i> Chỉnh sửa
                        </a>

                        <form method="POST" action="{{ route('admin.modifiers.toggle', $group) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="is_active" value="{{ $group->is_active ? 0 : 1 }}">
                            <button class="btn btn-sm {{ $group->is_active ? 'btn-outline-secondary' : 'btn-outline-success' }}" type="submit">
                                <i class="bi {{ $group->is_active ? 'bi-pause-fill' : 'bi-play-fill' }} me-1"></i>
                                {{ $group->is_active ? 'Tạm ẩn' : 'Bật lại' }}
                            </button>
                        </form>

                        @if ($group->products_count > 0)
                            <button class="btn btn-sm btn-ghost md-delete md-delete--locked" type="button" disabled
                                    title="Nhóm đang gán cho {{ $group->products_count }} món — gỡ liên kết trước khi xóa">
                                <i class="bi bi-lock"></i>
                            </button>
                        @else
                            <button class="btn btn-sm btn-ghost md-delete" type="button"
                                    data-bs-toggle="modal" data-bs-target="#mdDeleteModal"
                                    data-delete-action="{{ route('admin.modifiers.destroy', $group) }}"
                                    data-delete-name="{{ $group->name }}"
                                    data-delete-count="{{ $group->modifiers_count }}"
                                    title="Xóa nhóm tùy chọn">
                                <i class="bi bi-trash3"></i>
                            </button>
                        @endif
                    </footer>
                </article>
            @endforeach
        </div>

        {{ $groups->links() }}
    @endif
</div>

<div class="modal fade" id="mdDeleteModal" tabindex="-1" aria-labelledby="mdDeleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content md-modal">
            <div class="modal-body">
                <div class="md-confirm__icon"><i class="bi bi-trash3"></i></div>
                <h2 class="md-confirm__title" id="mdDeleteTitle">Xóa nhóm tùy chọn?</h2>
                <p class="md-confirm__text">
                    Nhóm <strong data-delete-name>này</strong> và
                    <strong data-delete-count>các</strong> tùy chọn đi kèm sẽ bị xóa vĩnh viễn.
                    Lịch sử đơn hàng đã ghi nhận tùy chọn vẫn được giữ nguyên.
                </p>
                <form method="POST" data-delete-form>
                    @csrf @method('DELETE')
                    <div class="md-confirm__actions">
                        <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="bi bi-trash3 me-1"></i> Xóa nhóm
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
        var modal = document.getElementById('mdDeleteModal');

        if (modal) {
            modal.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                if (!button) return;

                modal.querySelector('[data-delete-form]').setAttribute('action', button.dataset.deleteAction);
                modal.querySelector('[data-delete-name]').textContent = button.dataset.deleteName || 'Này';
                modal.querySelector('[data-delete-count]').textContent = button.dataset.deleteCount || 'các';
            });
        }

        document.querySelectorAll('[data-auto-submit]').forEach(function (select) {
            select.addEventListener('change', function () {
                var form = select.closest('form');
                if (form) form.submit();
            });
        });
    })();
</script>
@endpush
