@extends('layouts.pos')

@section('title', 'Sản phẩm')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/product.css') }}?v={{ filemtime(public_path('assets/css/product.css')) }}">
@endpush

@section('content')
@php
    $hasFilters = $filters['q'] !== '' || $filters['category'] > 0 || $filters['type'] !== ''
        || $filters['state'] !== '' || $filters['sort'] !== 'newest';

    $queryWithout = function (array $overrides = []) use ($filters) {
        $params = array_merge([
            'q' => $filters['q'] ?: null,
            'category' => $filters['category'] ?: null,
            'type' => $filters['type'] ?: null,
            'state' => $filters['state'] ?: null,
            'sort' => $filters['sort'] === 'newest' ? null : $filters['sort'],
        ], $overrides);

        return array_filter($params, fn ($value) => $value !== null && $value !== '');
    };
@endphp

<div class="pos-page pd-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-cup-straw"></i></span>
                Sản phẩm &amp; thực đơn
            </h1>
            <p class="pos-subtitle">
                Quản lý món bán trên app POS: thông tin sản phẩm, biến thể kèm giá bán (sửa giá nhanh ngay tại đây),
                công thức pha chế định lượng nguyên liệu và nhóm tùy chọn đi kèm.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            @if (! empty($catalogHealth))
                <span class="chip {{ $catalogHealth['ok'] ? 'chip--green' : 'chip--danger' }}"
                      title="{{ $catalogHealth['ok'] ? 'Số món đang bán được trên menu POS' : $catalogHealth['summary'] }}">
                    <i class="bi bi-grid-3x3-gap"></i> Menu POS: {{ number_format($catalogHealth['counts']['priced'], 0, ',', '.') }} món
                </span>
            @endif
            <a class="btn btn-soft" href="{{ route('admin.products.categories.index') }}">
                <i class="bi bi-collection me-1"></i> Danh mục món
            </a>
            <a class="btn btn-brand" href="{{ route('admin.products.import') }}">
                <i class="bi bi-filetype-csv me-1"></i> Nhập CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.products.export', array_filter(request()->query(), fn ($value) => $value !== '' && $value !== null)) }}">
                <i class="bi bi-download me-1"></i> Xuất CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.products.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Thêm sản phẩm
            </a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show pd-flash" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show pd-flash" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    @include('product::partials.catalog-alert')

    @if ($stats['no_variant'] > 0)
        <div class="alert alert-warning d-flex align-items-start gap-2 pd-flash" role="alert">
            <i class="bi bi-exclamation-triangle-fill mt-1"></i>
            <div>
                <strong>{{ $stats['no_variant'] }} sản phẩm chưa có biến thể</strong> nên sẽ không hiện trên menu bán hàng.
                <a href="{{ route('admin.products.index', ['state' => 'no_variant']) }}" class="alert-link">Xem danh sách</a>.
            </div>
        </div>
    @endif

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-cup-straw"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['total'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Tổng sản phẩm</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-toggle-on"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['active'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Đang bán</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-beaker"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['recipe'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Món có công thức</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-collection"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($stats['categories'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Danh mục món</div>
            </div>
        </div>
    </div>

    <section class="pd-panel">
        <form class="pd-filters" method="GET" action="{{ route('admin.products.index') }}">
            <div class="pd-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                       placeholder="Tìm theo tên hoặc mã sản phẩm…" aria-label="Tìm sản phẩm">
                @if ($filters['q'] !== '')
                    <a href="{{ route('admin.products.index', $queryWithout(['q' => null])) }}"
                       class="pd-search__clear" title="Xóa từ khóa"><i class="bi bi-x-lg"></i></a>
                @endif
            </div>

            <select name="category" class="form-select pd-select" aria-label="Danh mục" data-auto-submit>
                <option value="">Mọi danh mục</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected($filters['category'] === $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>

            <select name="type" class="form-select pd-select" aria-label="Dạng sản phẩm" data-auto-submit>
                <option value="">Mọi dạng</option>
                @foreach ($typeOptions as $value => $option)
                    <option value="{{ $value }}" @selected($filters['type'] === $value)>{{ $option['label'] }}</option>
                @endforeach
            </select>

            <select name="state" class="form-select pd-select" aria-label="Trạng thái" data-auto-submit>
                <option value="">Mọi trạng thái</option>
                <option value="active" @selected($filters['state'] === 'active')>Đang bán</option>
                <option value="inactive" @selected($filters['state'] === 'inactive')>Tạm ẩn</option>
                <option value="no_variant" @selected($filters['state'] === 'no_variant')>Chưa có biến thể</option>
                <option value="archived" @selected($filters['state'] === 'archived')>Đã lưu trữ</option>
            </select>

            <select name="sort" class="form-select pd-select" aria-label="Sắp xếp" data-auto-submit>
                <option value="newest" @selected($filters['sort'] === 'newest')>Mới tạo gần đây</option>
                <option value="order" @selected($filters['sort'] === 'order')>Thứ tự hiển thị</option>
                <option value="name" @selected($filters['sort'] === 'name')>Tên A → Z</option>
                <option value="code" @selected($filters['sort'] === 'code')>Mã sản phẩm</option>
                <option value="variants" @selected($filters['sort'] === 'variants')>Nhiều biến thể nhất</option>
            </select>

            <button class="btn btn-soft" type="submit"><i class="bi bi-funnel me-1"></i> Lọc</button>

            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('admin.products.index') }}">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Đặt lại
                </a>
            @endif
        </form>

        <div class="pd-result-line">
            <span>{{ $products->total() }} sản phẩm</span>
            @if ($hasFilters)<span>•</span><span>đang áp dụng bộ lọc</span>@endif
            @if (! $archived && $stats['archived'] > 0)
                <span>•</span>
                <a class="pd-archive-link" href="{{ route('admin.products.index', ['state' => 'archived']) }}">
                    <i class="bi bi-archive"></i> {{ number_format($stats['archived'], 0, ',', '.') }} đã lưu trữ
                </a>
            @endif
        </div>
    </section>

    @if ($products->isEmpty())
        <section class="pd-panel pd-empty">
            <div class="pd-empty__icon"><i class="bi bi-cup-straw"></i></div>
            <h2>Chưa có sản phẩm nào</h2>
            <p>
                @if ($hasFilters)
                    Không tìm thấy sản phẩm phù hợp với bộ lọc hiện tại.
                @else
                    Thêm món đầu tiên để bắt đầu xây menu cho app POS.
                @endif
            </p>
            @if ($hasFilters)
                <a class="btn btn-soft" href="{{ route('admin.products.index') }}">Xóa bộ lọc</a>
            @else
                <a class="btn btn-brand" href="{{ route('admin.products.create') }}">
                    <i class="bi bi-plus-lg me-1"></i> Thêm sản phẩm
                </a>
            @endif
        </section>
    @else
        <div class="pd-table-wrap">
            <div class="table-responsive">
                <table class="pd-table">
                    <thead>
                        <tr>
                            <th>Sản phẩm</th>
                            <th>Danh mục</th>
                            <th>Dạng</th>
                            <th>Biến thể &amp; giá bán</th>
                            <th>Công thức</th>
                            <th>Trạng thái</th>
                            <th class="text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($products as $product)
                            @php
                                $orderCount = (int) ($orderRefs[$product->id] ?? 0);
                                $openOrderCount = (int) ($openRefs[$product->id] ?? 0);
                                $variantPayload = $product->variants->map(fn ($variant) => [
                                    'id' => $variant->id,
                                    'name' => $variant->name,
                                    'price' => (float) $variant->price,
                                    'price_label' => vnd($variant->price),
                                    'active' => (bool) $variant->is_active,
                                    'url' => route('admin.products.variants.price', [$product, $variant]),
                                ])->values();
                            @endphp
                            <tr class="{{ $product->is_active && ! $archived ? '' : 'is-off' }}">
                                <td>
                                    <div class="pd-product">
                                        <div class="pd-thumb">
                                            @if ($product->image_url)
                                                <img src="{{ $product->image_url }}" alt="{{ $product->name }}" loading="lazy"
                                                     x-on:error="$el.remove()">
                                            @else
                                                <i class="bi {{ $product->type_icon }}"></i>
                                            @endif
                                        </div>
                                        <div class="pd-product__body">
                                            <div class="pd-name">{{ $product->name }}</div>
                                            <span class="pd-code">{{ $product->code }}</span>
                                            @if ($orderCount > 0)
                                                <span class="pd-orders-badge" title="{{ number_format($orderCount, 0, ',', '.') }} đơn hàng đã bán sản phẩm này">
                                                    <i class="bi bi-receipt"></i>{{ number_format($orderCount, 0, ',', '.') }} đơn
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    @if ($product->category)
                                        <span class="pd-chip pd-chip--category">
                                            <i class="bi bi-collection"></i>{{ $product->category->name }}
                                        </span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="pd-chip pd-chip--type pd-type--{{ $product->type }}">
                                        <i class="bi {{ $product->type_icon }}"></i>{{ $product->type_short_label }}
                                    </span>
                                </td>
                                <td class="pd-variants-cell">
                                    @if ($product->variants_count === 0)
                                        <span class="pd-warn-chip"><i class="bi bi-exclamation-triangle"></i>Chưa có</span>
                                    @elseif ($archived)
                                        <div class="pd-vrow-list">
                                            @foreach ($product->variants as $variant)
                                                <div class="pd-vrow is-archived">
                                                    <span class="pd-vrow__name" title="{{ $variant->name }}">{{ $variant->name }}</span>
                                                    <span class="pd-vrow__static">{{ $variant->price_label }}</span>
                                                </div>
                                            @endforeach
                                        </div>
                                    @else
                                        <div class="pd-vrow-list" x-data="pdPriceEditor({{ Illuminate\Support\Js::from($variantPayload) }})">
                                            <template x-for="variant in variants" :key="variant.id">
                                                <div class="pd-vrow" x-bind:class="{ 'is-off': ! variant.active }">
                                                    <span class="pd-vrow__name" x-text="variant.name" x-bind:title="variant.name"></span>
                                                    <div class="pd-vrow__edit">
                                                        <input type="text" class="pd-vrow__price"
                                                               inputmode="numeric" autocomplete="off"
                                                               x-bind:value="priceDisplay(variant)"
                                                               x-bind:disabled="variant.saving"
                                                               x-on:input="onPriceInput(variant, $event)"
                                                               x-on:focus="$event.target.select()"
                                                               x-on:keydown.enter.prevent="save(variant)"
                                                               x-bind:title="'Giá hiện tại: ' + variant.price_label">
                                                        <span class="pd-vrow__unit">₫</span>
                                                        <button type="button" class="pd-vrow__save"
                                                                x-bind:class="{ 'is-dirty': isDirty(variant), 'is-done': variant.saved }"
                                                                x-bind:disabled="! isDirty(variant) || variant.saving"
                                                                x-on:click="save(variant)"
                                                                x-bind:title="variant.saved ? 'Đã lưu' : 'Lưu giá mới'">
                                                            <i class="bi" x-bind:class="variant.saving ? 'spinner-border spinner-border-sm' : (variant.saved ? 'bi-check-lg' : 'bi-arrow-clockwise')"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    @if ($product->is_recipe || $product->recipes_count > 0)
                                        <span class="pd-count"><i class="bi bi-beaker"></i>{{ number_format($product->recipes_count, 0, ',', '.') }} NL</span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($archived)
                                        <span class="pd-state is-off">
                                            <i class="bi bi-archive"></i> Đã lưu trữ
                                        </span>
                                    @else
                                        <span class="pd-state {{ $product->is_active ? 'is-on' : 'is-off' }}">
                                            <i class="bi {{ $product->is_active ? 'bi-broadcast' : 'bi-pause-circle' }}"></i>
                                            {{ $product->is_active ? 'Đang bán' : 'Tạm ẩn' }}
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <div class="pd-actions">
                                        @if ($archived)
                                            <form method="POST" action="{{ route('admin.products.restore', $product->id) }}">
                                                @csrf @method('PATCH')
                                                <button class="btn btn-sm btn-outline-success" type="submit"
                                                        title="Khôi phục sản phẩm về menu">
                                                    <i class="bi bi-arrow-counterclockwise"></i> Khôi phục
                                                </button>
                                            </form>
                                        @else
                                            <a class="btn btn-sm btn-soft" href="{{ route('admin.products.edit', $product) }}"
                                               title="Chỉnh sửa sản phẩm">
                                                <i class="bi bi-pencil"></i>
                                            </a>

                                            <form method="POST" action="{{ route('admin.products.status', $product) }}">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="is_active" value="{{ $product->is_active ? 0 : 1 }}">
                                                <button class="btn btn-sm {{ $product->is_active ? 'btn-outline-secondary' : 'btn-outline-success' }}"
                                                        type="submit"
                                                        title="{{ $product->is_active ? 'Tạm ẩn sản phẩm' : 'Bật bán lại' }}">
                                                    <i class="bi {{ $product->is_active ? 'bi-pause-fill' : 'bi-play-fill' }}"></i>
                                                </button>
                                            </form>

                                            <button class="btn btn-sm btn-ghost pd-delete" type="button"
                                                    data-bs-toggle="modal" data-bs-target="#pdDeleteModal"
                                                    data-delete-action="{{ route('admin.products.destroy', $product) }}"
                                                    data-delete-name="{{ $product->name }}"
                                                    data-delete-code="{{ $product->code }}"
                                                    data-delete-variants="{{ $product->variants_count }}"
                                                    data-delete-orders="{{ $orderCount }}"
                                                    @disabled($openOrderCount > 0)
                                                    title="{{ $openOrderCount > 0 ? 'Đang có '.$openOrderCount.' đơn chưa thanh toán — không thể lưu trữ' : 'Lưu trữ sản phẩm' }}">
                                                <i class="bi bi-{{ $openOrderCount > 0 ? 'lock' : 'archive' }}"></i>
                                            </button>
                                        @endif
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
</div>

<div class="modal fade" id="pdDeleteModal" tabindex="-1" aria-labelledby="pdDeleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content pd-modal">
            <div class="modal-body">
                <div class="pd-confirm__icon"><i class="bi bi-archive"></i></div>
                <h2 class="pd-confirm__title" id="pdDeleteTitle">Lưu trữ sản phẩm?</h2>
                <p class="pd-confirm__text">
                    <strong data-delete-name>Sản phẩm này</strong>
                    (<span data-delete-code></span>) cùng <span data-delete-variants>0</span> biến thể sẽ được
                    <strong>lưu trữ</strong> — ẩn khỏi menu nhưng <strong>không xóa vĩnh viễn</strong> để bảo toàn
                    dữ liệu của <span data-delete-orders>0</span> đơn hàng cũ. Có thể khôi phục bất cứ lúc nào.
                </p>
                <form method="POST" data-delete-form>
                    @csrf @method('DELETE')
                    <div class="pd-confirm__actions">
                        <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-warning">
                            <i class="bi bi-archive me-1"></i> Lưu trữ sản phẩm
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
    function pdPriceEditor(initial) {
        return {
            variants: (initial || []).map(function (variant) {
                return Object.assign({}, variant, {
                    price: Number(variant.price),
                    original: Number(variant.price),
                    saving: false,
                    saved: false,
                });
            }),

            isDirty: function (variant) {
                return Number(variant.price) !== Number(variant.original);
            },

            formatPrice: function (value) {
                var number = Math.max(0, Math.round(Number(value) || 0));

                return new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 0 }).format(number);
            },

            priceDisplay: function (variant) {
                return this.formatPrice(variant.price);
            },

            onPriceInput: function (variant, event) {
                var digits = String(event.target.value == null ? '' : event.target.value)
                    .replace(/[^\d]/g, '')
                    .slice(0, 12);

                variant.price = digits === '' ? 0 : parseInt(digits, 10);
                event.target.value = this.formatPrice(variant.price);
            },

            save: function (variant) {
                if (!variant || variant.saving || !this.isDirty(variant)) {
                    return;
                }

                var price = Number(variant.price);

                if (!isFinite(price) || price < 0) {
                    if (window.posToast) window.posToast('Giá bán không hợp lệ.', 'error');
                    variant.price = variant.original;
                    return;
                }

                variant.saving = true;
                variant.saved = false;

                fetch(variant.url, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': window.POS.csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ price: price }),
                })
                    .then(function (response) {
                        return response.json().catch(function () { return {}; }).then(function (data) {
                            if (!response.ok || !data.ok) {
                                var message = data.message || 'Không lưu được giá mới.';
                                if (data.errors && data.errors.price) message = data.errors.price[0];
                                throw new Error(message);
                            }
                            return data;
                        });
                    })
                    .then(function (data) {
                        variant.price = Number(data.price);
                        variant.original = Number(data.price);
                        variant.price_label = data.price_label;
                        variant.saved = true;

                        if (window.posToast) {
                            window.posToast('Đã cập nhật giá "' + variant.name + '" → ' + data.price_label);
                        }

                        setTimeout(function () { variant.saved = false; }, 2200);
                    })
                    .catch(function (error) {
                        variant.price = variant.original;
                        if (window.posToast) window.posToast(error.message || 'Lỗi kết nối, thử lại.', 'error');
                    })
                    .finally(function () {
                        variant.saving = false;
                    });
            },
        };
    }
</script>
<script>
    (function () {
        var modal = document.getElementById('pdDeleteModal');

        if (modal) {
            modal.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                if (!button) return;

                modal.querySelector('[data-delete-form]').setAttribute('action', button.dataset.deleteAction);
                modal.querySelector('[data-delete-name]').textContent = button.dataset.deleteName || 'Sản phẩm này';
                modal.querySelector('[data-delete-code]').textContent = button.dataset.deleteCode || '';
                modal.querySelector('[data-delete-variants]').textContent = button.dataset.deleteVariants || '0';
                modal.querySelector('[data-delete-orders]').textContent = button.dataset.deleteOrders || '0';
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
