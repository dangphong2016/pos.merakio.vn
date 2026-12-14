@extends('layouts.pos')

@section('title', 'Tồn kho')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}?v={{ filemtime(public_path('assets/css/stock.css')) }}">
@endpush

@section('content')
@php
    $hasFilters = $filters['q'] !== '' || $filters['state'] !== '' || $filters['sort'] !== 'name';
    $totalResults = $ingredients->total() + $products->total();

    $activeParams = array_filter([
        'q' => $filters['q'] !== '' ? $filters['q'] : null,
        'state' => $filters['state'] !== '' ? $filters['state'] : null,
        'sort' => $filters['sort'] !== 'name' ? $filters['sort'] : null,
    ], fn ($value) => $value !== null);

    $stateLabels = ['low' => 'Sắp hết', 'out' => 'Đã hết'];
    $sortLabels = [
        'stock_asc' => 'Tồn ít nhất',
        'stock_desc' => 'Tồn nhiều nhất',
        'value' => 'Giá trị cao nhất',
    ];

    $ingredientState = function ($ingredient) {
        if ((float) $ingredient->stock_quantity <= 0) {
            return 'out';
        }

        return (float) $ingredient->low_stock_threshold > 0
            && (float) $ingredient->stock_quantity <= (float) $ingredient->low_stock_threshold
                ? 'low' : 'ok';
    };

    $productState = function ($product) {
        if ((float) $product->stock_quantity <= 0) {
            return 'out';
        }

        return (float) $product->low_stock_threshold > 0
            && (float) $product->stock_quantity <= (float) $product->low_stock_threshold
                ? 'low' : 'ok';
    };
@endphp

<div class="pos-page st-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-boxes"></i></span>
                Tồn kho
            </h1>
            <p class="pos-subtitle">
                Nguyên liệu tính theo đơn vị cơ sở (g, ml...), sản phẩm bán trực tiếp tính theo phần.
                Mọi thay đổi đi qua phiếu nhập / xuất, bán hàng, hoàn trả hoặc điều chỉnh kiểm kê.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            @if ($warehouse)
                <span class="st-count-chip"><i class="bi bi-building"></i>{{ $warehouse->name }}</span>
            @endif
            <a class="btn btn-soft" href="{{ route('admin.stock.movements.index') }}">
                <i class="bi bi-journal-text me-1"></i> Nhật ký kho
            </a>
            <a class="btn btn-soft" href="{{ route('admin.stock.issues.create') }}">
                <i class="bi bi-box-arrow-up me-1"></i> Xuất kho
            </a>
            <a class="btn btn-brand" href="{{ route('admin.stock.export', array_filter(request()->query(), fn ($value) => $value !== '' && $value !== null)) }}">
                <i class="bi bi-download me-1"></i> Xuất CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.stock.receipts.create') }}">
                <i class="bi bi-box-arrow-in-down me-1"></i> Nhập kho
            </a>
        </div>
    </div>

    @foreach (['success' => 'check-circle-fill', 'warning' => 'exclamation-triangle-fill', 'error' => 'x-octagon-fill'] as $flash => $icon)
        @if (session($flash))
            <div class="alert alert-{{ $flash === 'error' ? 'danger' : ($flash === 'warning' ? 'warning' : 'success') }} alert-dismissible fade show st-flash" role="alert">
                <i class="bi bi-{{ $icon }} me-2"></i>{{ session($flash) }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
            </div>
        @endif
    @endforeach

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-box-seam"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['ingredients'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Nguyên liệu</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-box2-heart"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['products'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Sản phẩm direct</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-exclamation-triangle"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['low'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Sắp hết (chạm ngưỡng)</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-red-soft);color:var(--pos-red)"><i class="bi bi-x-octagon"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['out'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Đã hết hàng</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-cash-stack"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($stats['value']) }}</div>
                <div class="stat-card__label">Giá trị nguyên liệu</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-surface-2);color:var(--pos-ink)"><i class="bi bi-cash-coin"></i></div>
            <div>
                <div class="stat-card__value">{{ vnd_short($stats['product_value']) }}</div>
                <div class="stat-card__label">Giá trị SP direct</div>
            </div>
        </div>
    </div>

    <section class="st-panel st-filter-panel">
        <form class="st-filters" method="GET" action="{{ route('admin.stock.inventory') }}" data-stock-filter>
            <div class="st-filter-row">
                <div class="st-search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                           placeholder="Tìm theo tên hoặc mã hàng hóa…" aria-label="Tìm hàng hóa"
                           data-filter-search autocomplete="off">
                    <button type="button" class="st-search__clear" data-filter-clear
                            aria-label="Xóa từ khóa" @if ($filters['q'] === '') hidden @endif>
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>

                <div class="st-seg" role="radiogroup" aria-label="Tình trạng tồn kho">
                    <label class="st-seg__item">
                        <input type="radio" name="state" value="" data-auto-submit
                               @checked($filters['state'] === '')>
                        <span>Tất cả</span>
                    </label>
                    <label class="st-seg__item st-seg__item--low">
                        <input type="radio" name="state" value="low" data-auto-submit
                               @checked($filters['state'] === 'low')>
                        <span><i class="bi bi-exclamation-triangle"></i> Sắp hết
                            <em class="st-seg__count">{{ number_format($stats['low'], 0, ',', '.') }}</em></span>
                    </label>
                    <label class="st-seg__item st-seg__item--out">
                        <input type="radio" name="state" value="out" data-auto-submit
                               @checked($filters['state'] === 'out')>
                        <span><i class="bi bi-x-octagon"></i> Đã hết
                            <em class="st-seg__count">{{ number_format($stats['out'], 0, ',', '.') }}</em></span>
                    </label>
                </div>

                <div class="st-sort">
                    <i class="bi bi-sort-down" aria-hidden="true"></i>
                    <select name="sort" class="form-select" data-auto-submit data-default-value="name"
                            aria-label="Sắp xếp danh sách">
                        <option value="name" @selected($filters['sort'] === 'name')>Tên A → Z</option>
                        <option value="stock_asc" @selected($filters['sort'] === 'stock_asc')>Tồn ít nhất</option>
                        <option value="stock_desc" @selected($filters['sort'] === 'stock_desc')>Tồn nhiều nhất</option>
                        <option value="value" @selected($filters['sort'] === 'value')>Giá trị cao nhất</option>
                    </select>
                </div>

                <button class="btn btn-brand st-filter-submit" type="submit">
                    <i class="bi bi-funnel me-1"></i> Lọc
                </button>
            </div>

            <div class="st-filter-meta">
                <span class="st-result-count" aria-live="polite">
                    <i class="bi bi-collection"></i>
                    Tìm thấy <strong>{{ number_format($totalResults, 0, ',', '.') }}</strong> mục
                </span>

                @if ($hasFilters)
                    <span class="st-chips">
                        <span class="st-chips__label">Đang lọc:</span>

                        @if ($filters['q'] !== '')
                            <a class="st-chip" href="{{ route('admin.stock.inventory', array_diff_key($activeParams, ['q' => true])) }}"
                               title="Bỏ từ khóa">
                                <i class="bi bi-search"></i> “{{ \Illuminate\Support\Str::limit($filters['q'], 28) }}”
                                <span class="st-chip__x"><i class="bi bi-x"></i></span>
                            </a>
                        @endif

                        @if ($filters['state'] !== '')
                            <a class="st-chip st-chip--{{ $filters['state'] }}"
                               href="{{ route('admin.stock.inventory', array_diff_key($activeParams, ['state' => true])) }}"
                               title="Bỏ lọc tình trạng">
                                <i class="bi bi-{{ $filters['state'] === 'low' ? 'exclamation-triangle' : 'x-octagon' }}"></i>
                                {{ $stateLabels[$filters['state']] ?? $filters['state'] }}
                                <span class="st-chip__x"><i class="bi bi-x"></i></span>
                            </a>
                        @endif

                        @if ($filters['sort'] !== 'name')
                            <a class="st-chip st-chip--muted"
                               href="{{ route('admin.stock.inventory', array_diff_key($activeParams, ['sort' => true])) }}"
                               title="Bỏ sắp xếp tùy chỉnh">
                                <i class="bi bi-sort-down"></i>
                                {{ $sortLabels[$filters['sort']] ?? $filters['sort'] }}
                                <span class="st-chip__x"><i class="bi bi-x"></i></span>
                            </a>
                        @endif

                        <a class="st-reset-link" href="{{ route('admin.stock.inventory') }}">
                            <i class="bi bi-arrow-counterclockwise"></i> Đặt lại
                        </a>
                    </span>
                @endif
            </div>
        </form>
    </section>

    {{-- Nguyên liệu --}}
    <section class="st-panel">
        <div class="st-panel__head">
            <div>
                <h2 class="st-panel__title"><i class="bi bi-box-seam text-warning"></i> Nguyên liệu</h2>
                <p class="st-panel__sub">Tồn kho luôn quy về đơn vị cơ sở; đơn vị hiển thị mặc định nằm trong ngoặc.</p>
            </div>
            <span class="st-count-chip">{{ number_format($ingredients->total(), 0, ',', '.') }} mặt hàng</span>
        </div>

        @if ($ingredients->isEmpty())
            <div class="st-empty">
                <div class="st-empty__icon"><i class="bi bi-box-seam"></i></div>
                <h2>Không có nguyên liệu phù hợp</h2>
                <p>Thử xóa bộ lọc hoặc thêm nguyên liệu trong module Kho nguyên liệu.</p>
                @if ($hasFilters)
                    <a class="btn btn-soft mt-3" href="{{ route('admin.stock.inventory') }}">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Xóa bộ lọc
                    </a>
                @endif
            </div>
        @else
            <div class="st-table-wrap">
                <div class="table-responsive">
                    <table class="st-table">
                        <thead>
                            <tr>
                                <th>Nguyên liệu</th>
                                <th>Nhóm</th>
                                <th class="text-end">Tồn kho</th>
                                <th class="text-end">Ngưỡng</th>
                                <th class="text-end">Giá trị</th>
                                <th>Tình trạng</th>
                                <th class="text-end">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($ingredients as $ingredient)
                                @php
                                    $state = $ingredientState($ingredient);
                                    $display = $ingredient->display_stock;
                                @endphp
                                <tr>
                                    <td>
                                        <div class="st-name">{{ $ingredient->name }}</div>
                                        <span class="st-code">{{ $ingredient->code }}</span>
                                    </td>
                                    <td class="st-muted">{{ $ingredient->group?->name ?? '—' }}</td>
                                    <td class="text-end">
                                        <div class="st-stock {{ $state === 'out' ? 'is-out' : ($state === 'low' ? 'is-low' : '') }}">
                                            {{ $display['quantity'] }} {{ $display['unit'] }}
                                            @if (! $display['is_base'])
                                                <small>{{ $display['base_label'] }}</small>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="text-end st-muted">
                                        {{ $ingredient->low_stock_threshold > 0 ? \App\Modules\Ingredient\Models\Ingredient::formatQuantity($ingredient->low_stock_threshold) : '—' }}
                                    </td>
                                    <td class="text-end st-money">{{ vnd_short($ingredient->stock_value) }}</td>
                                    <td>
                                        @if ($state === 'out')
                                            <span class="st-badge st-badge--out"><i class="bi bi-x-circle"></i> Hết hàng</span>
                                        @elseif ($state === 'low')
                                            <span class="st-badge st-badge--low"><i class="bi bi-exclamation-triangle"></i> Sắp hết</span>
                                        @else
                                            <span class="st-badge st-badge--ok"><i class="bi bi-check-circle"></i> Đủ hàng</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="st-actions">
                                            <a class="btn btn-sm btn-soft" title="Xem biến động kho"
                                               href="{{ route('admin.stock.movements.index', ['item_type' => 'ingredient', 'item_id' => $ingredient->id]) }}">
                                                <i class="bi bi-journal-text"></i>
                                            </a>
                                            <button class="btn btn-sm btn-soft" type="button"
                                                    title="Điều chỉnh tồn kho"
                                                    data-bs-toggle="modal" data-bs-target="#stAdjustModal"
                                                    data-item-type="ingredient"
                                                    data-item-id="{{ $ingredient->id }}"
                                                    data-item-name="{{ $ingredient->name }}"
                                                    data-unit="{{ $ingredient->unitSymbol }}"
                                                    data-current="{{ (float) $ingredient->stock_quantity }}">
                                                <i class="bi bi-sliders"></i>
                                            </button>
                                            <button class="btn btn-sm btn-ghost" type="button"
                                                    title="Đặt ngưỡng cảnh báo"
                                                    data-bs-toggle="modal" data-bs-target="#stThresholdModal"
                                                    data-item-type="ingredient"
                                                    data-item-id="{{ $ingredient->id }}"
                                                    data-item-name="{{ $ingredient->name }}"
                                                    data-unit="{{ $ingredient->unitSymbol }}"
                                                    data-threshold="{{ (float) $ingredient->low_stock_threshold }}">
                                                <i class="bi bi-bell"></i>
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
    </section>

    {{-- Sản phẩm direct --}}
    <section class="st-panel">
        <div class="st-panel__head">
            <div>
                <h2 class="st-panel__title"><i class="bi bi-box2-heart" style="color:var(--pos-violet)"></i> Sản phẩm bán trực tiếp</h2>
                <p class="st-panel__sub">Chỉ sản phẩm type = direct mới quản lý tồn kho; món pha chế trừ nguyên liệu theo công thức.</p>
            </div>
            <span class="st-count-chip">{{ number_format($products->total(), 0, ',', '.') }} sản phẩm</span>
        </div>

        @if ($products->isEmpty())
            <div class="st-empty">
                <div class="st-empty__icon"><i class="bi bi-box2-heart"></i></div>
                <h2>Không có sản phẩm direct phù hợp</h2>
                <p>Sản phẩm bán trực tiếp (lon, chai, bánh…) sẽ xuất hiện ở đây sau khi khai báo trong Thực đơn.</p>
                @if ($hasFilters)
                    <a class="btn btn-soft mt-3" href="{{ route('admin.stock.inventory') }}">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Xóa bộ lọc
                    </a>
                @endif
            </div>
        @else
            <div class="st-table-wrap">
                <div class="table-responsive">
                    <table class="st-table">
                        <thead>
                            <tr>
                                <th>Sản phẩm</th>
                                <th>Danh mục</th>
                                <th class="text-end">Tồn kho</th>
                                <th class="text-end">Ngưỡng</th>
                                <th class="text-end">Giá vốn gần nhất</th>
                                <th>Tình trạng</th>
                                <th class="text-end">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($products as $product)
                                @php $state = $productState($product); @endphp
                                <tr>
                                    <td>
                                        <div class="st-name">{{ $product->name }}</div>
                                        <span class="st-code">{{ $product->code }}</span>
                                    </td>
                                    <td class="st-muted">{{ $product->category?->name ?? '—' }}</td>
                                    <td class="text-end">
                                        <div class="st-stock {{ $state === 'out' ? 'is-out' : ($state === 'low' ? 'is-low' : '') }}">
                                            {{ \App\Modules\Ingredient\Models\Ingredient::formatQuantity($product->stock_quantity) }} phần
                                        </div>
                                    </td>
                                    <td class="text-end st-muted">
                                        {{ $product->low_stock_threshold > 0 ? \App\Modules\Ingredient\Models\Ingredient::formatQuantity($product->low_stock_threshold) : '—' }}
                                    </td>
                                    <td class="text-end st-money">
                                        {{ isset($productCosts[$product->id]) && $productCosts[$product->id] > 0 ? vnd($productCosts[$product->id]) : '—' }}
                                    </td>
                                    <td>
                                        @if ($state === 'out')
                                            <span class="st-badge st-badge--out"><i class="bi bi-x-circle"></i> Hết hàng</span>
                                        @elseif ($state === 'low')
                                            <span class="st-badge st-badge--low"><i class="bi bi-exclamation-triangle"></i> Sắp hết</span>
                                        @else
                                            <span class="st-badge st-badge--ok"><i class="bi bi-check-circle"></i> Đủ hàng</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="st-actions">
                                            <a class="btn btn-sm btn-soft" title="Xem biến động kho"
                                               href="{{ route('admin.stock.movements.index', ['item_type' => 'product', 'item_id' => $product->id]) }}">
                                                <i class="bi bi-journal-text"></i>
                                            </a>
                                            <button class="btn btn-sm btn-soft" type="button"
                                                    title="Điều chỉnh tồn kho"
                                                    data-bs-toggle="modal" data-bs-target="#stAdjustModal"
                                                    data-item-type="product"
                                                    data-item-id="{{ $product->id }}"
                                                    data-item-name="{{ $product->name }}"
                                                    data-unit="phần"
                                                    data-current="{{ (float) $product->stock_quantity }}">
                                                <i class="bi bi-sliders"></i>
                                            </button>
                                            <button class="btn btn-sm btn-ghost" type="button"
                                                    title="Đặt ngưỡng cảnh báo"
                                                    data-bs-toggle="modal" data-bs-target="#stThresholdModal"
                                                    data-item-type="product"
                                                    data-item-id="{{ $product->id }}"
                                                    data-item-name="{{ $product->name }}"
                                                    data-unit="phần"
                                                    data-threshold="{{ (float) $product->low_stock_threshold }}">
                                                <i class="bi bi-bell"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{ $products->links() }}
        @endif
    </section>
</div>

{{-- Modal điều chỉnh tồn --}}
<div class="modal fade" id="stAdjustModal" tabindex="-1" aria-labelledby="stAdjustTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('admin.stock.adjust') }}" data-adjust-form>
                @csrf
                <input type="hidden" name="item_type" data-adjust-type>
                <input type="hidden" name="item_id" data-adjust-id>

                <div class="modal-header">
                    <h2 class="modal-title fs-6" id="stAdjustTitle">Điều chỉnh tồn kho</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3"><strong data-adjust-name>—</strong></p>
                    <div class="st-field mb-3">
                        <label for="stAdjustNew">Tồn kho thực tế <span class="st-req">*</span></label>
                        <div class="input-group">
                            <input id="stAdjustNew" type="number" name="new_quantity" class="form-control"
                                   min="0" step="0.01" required>
                            <span class="input-group-text" data-adjust-unit>—</span>
                        </div>
                        <div class="st-help">Hệ thống tự tính chênh lệch so với tồn hiện tại: <span data-adjust-current>0</span></div>
                    </div>
                    <div class="st-field">
                        <label for="stAdjustReason">Lý do điều chỉnh <span class="st-req">*</span></label>
                        <input id="stAdjustReason" type="text" name="reason" class="form-control" maxlength="255"
                               placeholder="VD: Kiểm kê cuối ngày, sai số nhập liệu…" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-brand"><i class="bi bi-check2 me-1"></i> Lưu điều chỉnh</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal ngưỡng cảnh báo --}}
<div class="modal fade" id="stThresholdModal" tabindex="-1" aria-labelledby="stThresholdTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('admin.stock.threshold') }}" data-threshold-form>
                @csrf
                <input type="hidden" name="item_type" data-threshold-type>
                <input type="hidden" name="item_id" data-threshold-id>

                <div class="modal-header">
                    <h2 class="modal-title fs-6" id="stThresholdTitle">Ngưỡng cảnh báo tồn kho</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3"><strong data-threshold-name>—</strong></p>
                    <div class="st-field">
                        <label for="stThresholdValue">Cảnh báo khi tồn ≤ <span class="st-req">*</span></label>
                        <div class="input-group">
                            <input id="stThresholdValue" type="number" name="threshold" class="form-control"
                                   min="0" step="0.01" required>
                            <span class="input-group-text" data-threshold-unit>—</span>
                        </div>
                        <div class="st-help">Đặt 0 để tắt cảnh báo cho mặt hàng này.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-brand"><i class="bi bi-bell me-1"></i> Lưu ngưỡng</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/stock-filters.js') }}?v={{ filemtime(public_path('assets/js/stock-filters.js')) }}"></script>
<script>
    (function () {
        var adjustModal = document.getElementById('stAdjustModal');
        if (adjustModal) {
            adjustModal.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                if (!button) return;

                adjustModal.querySelector('[data-adjust-type]').value = button.dataset.itemType;
                adjustModal.querySelector('[data-adjust-id]').value = button.dataset.itemId;
                adjustModal.querySelector('[data-adjust-name]').textContent = button.dataset.itemName;
                adjustModal.querySelector('[data-adjust-unit]').textContent = button.dataset.unit;
                adjustModal.querySelector('[data-adjust-current]').textContent = button.dataset.current + ' ' + button.dataset.unit;

                var input = adjustModal.querySelector('[data-adjust-form] input[name="new_quantity"]');
                input.value = button.dataset.current;
                input.max = 999999999;
            });
        }

        var thresholdModal = document.getElementById('stThresholdModal');
        if (thresholdModal) {
            thresholdModal.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                if (!button) return;

                thresholdModal.querySelector('[data-threshold-type]').value = button.dataset.itemType;
                thresholdModal.querySelector('[data-threshold-id]').value = button.dataset.itemId;
                thresholdModal.querySelector('[data-threshold-name]').textContent = button.dataset.itemName;
                thresholdModal.querySelector('[data-threshold-unit]').textContent = button.dataset.unit;
                thresholdModal.querySelector('[data-threshold-form] input[name="threshold"]').value = button.dataset.threshold;
            });
        }
    })();
</script>
@endpush
