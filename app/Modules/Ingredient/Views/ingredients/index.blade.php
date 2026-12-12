@extends('layouts.pos')

@section('title', 'Nguyên liệu')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/ingredient.css') }}?v={{ filemtime(public_path('assets/css/ingredient.css')) }}">
@endpush

@section('content')
@php
    $hasFilters = $filters['q'] !== '' || $filters['group'] > 0 || $filters['state'] !== '' || $filters['sort'] !== 'name';

    $queryWithout = function (array $overrides = []) use ($filters) {
        $params = array_merge([
            'q' => $filters['q'] ?: null,
            'group' => $filters['group'] ?: null,
            'state' => $filters['state'] ?: null,
            'sort' => $filters['sort'] === 'name' ? null : $filters['sort'],
        ], $overrides);

        return array_filter($params, fn ($value) => $value !== null && $value !== '');
    };
@endphp

<div class="pos-page ig-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-box-seam"></i></span>
                Nguyên liệu
            </h1>
            <p class="pos-subtitle">
                Danh mục nguyên liệu pha chế (đường, sữa, trà, topping…) kèm đơn vị cơ sở và quy đổi
                gram / kg / bao / thùng. Tồn kho và giá tham chiếu luôn tính theo đơn vị cơ sở.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('admin.ingredients.groups.index') }}">
                <i class="bi bi-collection me-1"></i> Nhóm nguyên liệu
            </a>
            <a class="btn btn-soft" href="{{ route('admin.ingredients.units.index') }}">
                <i class="bi bi-rulers me-1"></i> Đơn vị tính
            </a>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap ms-auto">
            <a class="btn btn-brand" href="{{ route('admin.ingredients.import') }}">
                <i class="bi bi-filetype-csv me-1"></i> Nhập CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.ingredients.export', array_filter(request()->query(), fn ($value) => $value !== '' && $value !== null)) }}">
                <i class="bi bi-download me-1"></i> Xuất CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.ingredients.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Thêm nguyên liệu
            </a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show ig-flash" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show ig-flash" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-box-seam"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['total'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Tổng nguyên liệu</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-toggle-on"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['active'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Đang sử dụng</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-collection"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['groups'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Nhóm nguyên liệu</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-cash-stack"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($stats['value']) }}</div>
                <div class="stat-card__label">Giá trị tồn kho (tạm tính)</div>
            </div>
        </div>
    </div>

    <section class="ig-panel">
        <form class="ig-filters" method="GET" action="{{ route('admin.ingredients.index') }}">
            <div class="ig-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                       placeholder="Tìm theo tên hoặc mã nguyên liệu…" aria-label="Tìm nguyên liệu">
                @if ($filters['q'] !== '')
                    <a href="{{ route('admin.ingredients.index', $queryWithout(['q' => null])) }}"
                       class="ig-search__clear" title="Xóa từ khóa"><i class="bi bi-x-lg"></i></a>
                @endif
            </div>

            <select name="group" class="form-select ig-select" aria-label="Nhóm nguyên liệu" data-auto-submit>
                <option value="">Mọi nhóm</option>
                @foreach ($groups as $group)
                    <option value="{{ $group->id }}" @selected($filters['group'] === $group->id)>{{ $group->name }}</option>
                @endforeach
            </select>

            <select name="state" class="form-select ig-select" aria-label="Trạng thái" data-auto-submit>
                <option value="">Mọi trạng thái</option>
                <option value="active" @selected($filters['state'] === 'active')>Đang sử dụng</option>
                <option value="inactive" @selected($filters['state'] === 'inactive')>Tạm ẩn</option>
                <option value="out" @selected($filters['state'] === 'out')>Hết tồn kho</option>
            </select>

            <select name="sort" class="form-select ig-select" aria-label="Sắp xếp" data-auto-submit>
                <option value="name" @selected($filters['sort'] === 'name')>Tên A → Z</option>
                <option value="code" @selected($filters['sort'] === 'code')>Mã nguyên liệu</option>
                <option value="stock" @selected($filters['sort'] === 'stock')>Tồn kho nhiều nhất</option>
                <option value="price" @selected($filters['sort'] === 'price')>Giá cao nhất</option>
                <option value="newest" @selected($filters['sort'] === 'newest')>Mới tạo gần đây</option>
            </select>

            <button class="btn btn-soft" type="submit"><i class="bi bi-funnel me-1"></i> Lọc</button>

            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('admin.ingredients.index') }}">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Đặt lại
                </a>
            @endif
        </form>

        <div class="ig-result-line">
            <span>{{ $ingredients->total() }} nguyên liệu</span>
            @if ($hasFilters)<span>•</span><span>đang áp dụng bộ lọc</span>@endif
        </div>
    </section>

    @if ($ingredients->isEmpty())
        <section class="ig-panel ig-empty">
            <div class="ig-empty__icon"><i class="bi bi-box-seam"></i></div>
            <h2>Chưa có nguyên liệu nào</h2>
            <p>
                @if ($hasFilters)
                    Không tìm thấy nguyên liệu phù hợp với bộ lọc hiện tại.
                @else
                    Thêm nguyên liệu đầu tiên để bắt đầu quản lý định lượng và tồn kho pha chế.
                @endif
            </p>
            @if ($hasFilters)
                <a class="btn btn-soft" href="{{ route('admin.ingredients.index') }}">Xóa bộ lọc</a>
            @else
                <a class="btn btn-brand" href="{{ route('admin.ingredients.create') }}">
                    <i class="bi bi-plus-lg me-1"></i> Thêm nguyên liệu
                </a>
            @endif
        </section>
    @else
        <div class="ig-table-wrap">
            <div class="table-responsive">
                <table class="ig-table">
                    <thead>
                        <tr>
                            <th>Nguyên liệu</th>
                            <th>Nhóm</th>
                            <th>Tồn kho</th>
                            <th>Giá tham chiếu</th>
                            <th>Quy đổi đơn vị</th>
                            <th>Trạng thái</th>
                            <th class="text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($ingredients as $ingredient)
                            @php
                                $display = $ingredient->display_stock;
                                $conversions = $ingredient->conversions
                                    ->reject(fn ($conversion) => (int) $conversion->unit_id === (int) $ingredient->unit_id)
                                    ->sortByDesc('is_default');
                                $zeroStock = (float) $ingredient->stock_quantity <= 0;
                            @endphp
                            <tr class="{{ $ingredient->is_active ? '' : 'is-off' }}">
                                <td>
                                    <div class="ig-name">{{ $ingredient->name }}</div>
                                    <span class="ig-code">{{ $ingredient->code }}</span>
                                </td>
                                <td>
                                    @if ($ingredient->group)
                                        <span class="ig-group-chip">
                                            <i class="bi bi-collection"></i>{{ $ingredient->group->name }}
                                        </span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="ig-stock {{ $zeroStock ? 'is-zero' : '' }}">
                                        {{ $display['quantity'] }} {{ $display['unit'] }}
                                        @if (! $display['is_base'])
                                            <small>{{ $display['base_label'] }}</small>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="ig-price">{{ $ingredient->price_label }}</div>
                                </td>
                                <td>
                                    <div class="ig-conv">
                                        @forelse ($conversions->take(2) as $conversion)
                                            <span class="ig-conv__chip {{ $conversion->is_default ? 'is-default' : '' }}">
                                                @if ($conversion->is_default)<i class="bi bi-star-fill"></i>@endif
                                                1 {{ $conversion->unit?->symbol }} = {{ $conversion->factor_label }} {{ $ingredient->unit_symbol }}
                                            </span>
                                        @empty
                                            <span class="text-muted">Chỉ đơn vị cơ sở</span>
                                        @endforelse
                                        @if ($conversions->count() > 2)
                                            <span class="ig-conv__more">+{{ $conversions->count() - 2 }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <span class="ig-state {{ $ingredient->is_active ? 'is-on' : 'is-off' }}">
                                        <i class="bi {{ $ingredient->is_active ? 'bi-broadcast' : 'bi-pause-circle' }}"></i>
                                        {{ $ingredient->is_active ? 'Đang dùng' : 'Tạm ẩn' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="ig-actions">
                                        <a class="btn btn-sm btn-soft" href="{{ route('admin.ingredients.edit', $ingredient) }}">
                                            <i class="bi bi-pencil"></i>
                                        </a>

                                        <form method="POST" action="{{ route('admin.ingredients.status', $ingredient) }}">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="is_active" value="{{ $ingredient->is_active ? 0 : 1 }}">
                                            <button class="btn btn-sm {{ $ingredient->is_active ? 'btn-outline-secondary' : 'btn-outline-success' }}"
                                                    type="submit"
                                                    title="{{ $ingredient->is_active ? 'Tạm ẩn nguyên liệu' : 'Bật lại nguyên liệu' }}">
                                                <i class="bi {{ $ingredient->is_active ? 'bi-pause-fill' : 'bi-play-fill' }}"></i>
                                            </button>
                                        </form>

                                        <button class="btn btn-sm btn-ghost ig-delete" type="button"
                                                data-bs-toggle="modal" data-bs-target="#igDeleteModal"
                                                data-delete-action="{{ route('admin.ingredients.destroy', $ingredient) }}"
                                                data-delete-name="{{ $ingredient->name }}"
                                                data-delete-code="{{ $ingredient->code }}"
                                                title="Xóa nguyên liệu">
                                            <i class="bi bi-trash3"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{ $ingredients->links() }}
    @endif
</div>

<div class="modal fade" id="igDeleteModal" tabindex="-1" aria-labelledby="igDeleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ig-modal">
            <div class="modal-body">
                <div class="ig-confirm__icon"><i class="bi bi-trash3"></i></div>
                <h2 class="ig-confirm__title" id="igDeleteTitle">Xóa nguyên liệu?</h2>
                <p class="ig-confirm__text">
                    <strong data-delete-name>Nguyên liệu này</strong>
                    (<span data-delete-code></span>) và toàn bộ dòng quy đổi đơn vị sẽ bị xóa vĩnh viễn.
                    Nguyên liệu đang dùng trong công thức hoặc còn tồn kho sẽ không xóa được.
                </p>
                <form method="POST" data-delete-form>
                    @csrf @method('DELETE')
                    <div class="ig-confirm__actions">
                        <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="bi bi-trash3 me-1"></i> Xóa nguyên liệu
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
        var modal = document.getElementById('igDeleteModal');

        if (modal) {
            modal.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                if (!button) return;

                modal.querySelector('[data-delete-form]').setAttribute('action', button.dataset.deleteAction);
                modal.querySelector('[data-delete-name]').textContent = button.dataset.deleteName || 'Nguyên liệu này';
                modal.querySelector('[data-delete-code]').textContent = button.dataset.deleteCode || '';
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
