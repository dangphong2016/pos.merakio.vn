@extends('layouts.pos')

@section('title', 'Công thức pha chế')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/recipe.css') }}?v={{ filemtime(public_path('assets/css/recipe.css')) }}">
@endpush

@section('content')
@php
    $queryWithout = function (array $overrides = []) use ($filters) {
        $params = array_merge([
            'q' => $filters['q'] ?: null,
            'category' => $filters['category'] ?: null,
        ], $overrides);

        return array_filter($params, fn ($value) => $value !== null && $value !== '');
    };
@endphp

<div class="pos-page rc-page">
    <div class="pos-page__head rc-head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-journal-richtext"></i></span>
                Công thức pha chế
                <span class="rc-readonly"><i class="bi bi-eye"></i> Chỉ xem</span>
            </h1>
            <p class="pos-subtitle">
                Tra cứu công thức theo luồng: sản phẩm → biến thể &amp; công thức → nguyên liệu, định lượng và ghi chú pha chế.
                Trang này không có tạo, sửa hay xoá.
            </p>
        </div>
        <div class="rc-head__actions">
            <button type="button" class="btn btn-soft" id="rcPrint">
                <i class="bi bi-printer me-1"></i> In công thức
            </button>
        </div>
    </div>

    <div class="rc-stats">
        <div class="rc-stat">
            <span class="rc-stat__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-cup-straw"></i></span>
            <div>
                <div class="rc-stat__value">{{ number_format($stats['products'], 0, ',', '.') }}</div>
                <div class="rc-stat__label">Sản phẩm pha chế</div>
            </div>
        </div>
        <div class="rc-stat">
            <span class="rc-stat__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-layers"></i></span>
            <div>
                <div class="rc-stat__value">{{ number_format($stats['variants'], 0, ',', '.') }}</div>
                <div class="rc-stat__label">Biến thể</div>
            </div>
        </div>
        <div class="rc-stat">
            <span class="rc-stat__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-basket"></i></span>
            <div>
                <div class="rc-stat__value">{{ number_format($stats['ingredients'], 0, ',', '.') }}</div>
                <div class="rc-stat__label">Nguyên liệu khác nhau</div>
            </div>
        </div>
        <div class="rc-stat">
            <span class="rc-stat__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-list-check"></i></span>
            <div>
                <div class="rc-stat__value">{{ number_format($stats['lines'], 0, ',', '.') }}</div>
                <div class="rc-stat__label">Dòng định lượng</div>
            </div>
        </div>
    </div>

    <section class="rc-panel">
        <form class="rc-filters" method="GET" action="{{ route('recipe.index') }}">
            <div class="rc-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                       placeholder="Tìm theo tên hoặc mã sản phẩm…" aria-label="Tìm sản phẩm pha chế">
                @if ($filters['q'] !== '')
                    <a href="{{ route('recipe.index', $queryWithout(['q' => null])) }}"
                       class="rc-search__clear" title="Xoá từ khoá"><i class="bi bi-x-lg"></i></a>
                @endif
            </div>

            <select name="category" class="form-select rc-select" aria-label="Danh mục" data-auto-submit>
                <option value="">Mọi danh mục</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected($filters['category'] === $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>

            <button class="btn btn-soft" type="submit"><i class="bi bi-funnel me-1"></i> Lọc</button>

            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('recipe.index') }}">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Đặt lại
                </a>
            @endif
        </form>

        <div class="rc-result-line">
            @if ($hasFilters)
                <span><strong>{{ $products->count() }}</strong> sản phẩm khớp bộ lọc</span>
            @else
                <span><strong>{{ $products->count() }}</strong> sản phẩm pha chế</span>
            @endif
            <span class="rc-result-hint"><i class="bi bi-hand-index-thumb"></i> Bấm vào sản phẩm để xem biến thể &amp; công thức</span>
        </div>
    </section>

    @if ($products->isEmpty())
        <section class="rc-panel rc-empty">
            <div class="rc-empty__icon"><i class="bi bi-journal-x"></i></div>
            <h2>Không có công thức pha chế nào</h2>
            <p>
                @if ($hasFilters)
                    Không tìm thấy sản phẩm pha chế phù hợp với bộ lọc hiện tại.
                @else
                    Chưa có sản phẩm nào được khai báo dạng pha chế (recipe).
                @endif
            </p>
            @if ($hasFilters)
                <a class="btn btn-soft" href="{{ route('recipe.index') }}">Xoá bộ lọc</a>
            @elseif (auth()->user()?->isAdmin())
                <a class="btn btn-brand" href="{{ route('admin.products.index') }}">
                    <i class="bi bi-cup-straw me-1"></i> Quản lý sản phẩm
                </a>
            @endif
        </section>
    @else
        <div class="rc-list">
            @foreach ($products as $product)
                @php
                    $variantCount = $product->variants->count();
                    $lineCount = $product->variants->sum(fn ($variant) => $variant->recipes->count());
                    $isOpen = $filters['product'] === $product->id
                        || ($products->count() <= 2 && ! $hasFilters);
                @endphp
                <details class="rc-card" id="rc-product-{{ $product->id }}" @if ($isOpen) open @endif>
                    <summary class="rc-card__head">
                        <span class="rc-thumb{{ $product->is_active ? '' : ' is-off' }}">
                            @if ($product->image_url)
                                <img src="{{ $product->image_url }}" alt="" loading="lazy" x-on:error="$el.remove()">
                            @else
                                <i class="bi {{ $product->type_icon }}"></i>
                            @endif
                        </span>

                        <span class="rc-card__title">
                            <span class="rc-card__name">{{ $product->name }}</span>
                            <span class="rc-card__meta">
                                <span class="rc-code">{{ $product->code }}</span>
                                @if ($product->category)
                                    <span class="rc-chip rc-chip--category"><i class="bi bi-collection"></i>{{ $product->category->name }}</span>
                                @endif
                                @unless ($product->is_active)
                                    <span class="rc-chip rc-chip--off"><i class="bi bi-pause-circle"></i>Tạm ẩn</span>
                                @endunless
                            </span>
                        </span>

                        <span class="rc-card__counts">
                            <span class="rc-count"><i class="bi bi-layers"></i>{{ number_format($variantCount, 0, ',', '.') }} biến thể</span>
                            <span class="rc-count"><i class="bi bi-basket"></i>{{ number_format($lineCount, 0, ',', '.') }} nguyên liệu</span>
                        </span>

                        <i class="bi bi-chevron-down rc-card__caret" aria-hidden="true"></i>
                    </summary>

                    <div class="rc-card__body">
                        @forelse ($product->variants as $variant)
                            <section class="rc-variant">
                                <header class="rc-variant__head">
                                    <div class="rc-variant__title">
                                        <span class="rc-variant__badge">{{ mb_substr($variant->name, 0, 1) }}</span>
                                        <div>
                                            <div class="rc-variant__name">{{ $variant->name }}</div>
                                            <div class="rc-variant__price">{{ $variant->price_label }}</div>
                                        </div>
                                    </div>
                                    <div class="rc-variant__meta">
                                        @unless ($variant->is_active)
                                            <span class="rc-chip rc-chip--off"><i class="bi bi-pause-circle"></i>Tạm ẩn</span>
                                        @endunless
                                        <span class="rc-chip"><i class="bi bi-basket"></i>{{ number_format($variant->recipes->count(), 0, ',', '.') }} nguyên liệu</span>
                                    </div>
                                </header>

                                @if (trim((string) $variant->recipe_note) !== '')
                                    <div class="rc-note">
                                        <i class="bi bi-sticky" aria-hidden="true"></i>
                                        <div>
                                            <strong>Ghi chú công thức</strong>
                                            <p>{!! nl2br(e($variant->recipe_note)) !!}</p>
                                        </div>
                                    </div>
                                @endif

                                @if ($variant->recipes->isEmpty())
                                    <div class="rc-empty-variant">
                                        <i class="bi bi-info-circle"></i> Biến thể này chưa khai báo nguyên liệu.
                                    </div>
                                @else
                                    <div class="rc-table-wrap">
                                        <table class="rc-table">
                                            <thead>
                                                <tr>
                                                    <th class="rc-col-index">#</th>
                                                    <th>Nguyên liệu</th>
                                                    <th class="text-end">Định lượng</th>
                                                    <th class="rc-col-base">Quy đổi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($variant->recipes as $index => $recipe)
                                                    @php
                                                        $ingredient = $recipe->ingredient;
                                                        $baseUnit = $ingredient?->baseUnit;
                                                        $showBase = $baseUnit
                                                            && (int) $recipe->unit_id !== (int) $ingredient->unit_id
                                                            && (string) $baseUnit->symbol !== '';
                                                    @endphp
                                                    <tr>
                                                        <td class="rc-col-index">{{ $index + 1 }}</td>
                                                        <td>
                                                            <div class="rc-ing__name">{{ $ingredient?->name ?? 'Nguyên liệu đã xoá' }}</div>
                                                            <div class="rc-ing__sub">
                                                                @if ($ingredient?->code)
                                                                    <span>{{ $ingredient->code }}</span>
                                                                @endif
                                                                @if ($ingredient?->group?->name)
                                                                    <span class="rc-dot">•</span><span>{{ $ingredient->group->name }}</span>
                                                                @endif
                                                            </div>
                                                        </td>
                                                        <td class="text-end">
                                                            <span class="rc-qty">{{ $recipe->quantity_label }}</span>
                                                        </td>
                                                        <td class="rc-col-base">
                                                            @if ($showBase)
                                                                <span class="rc-qty-base">{{ \App\Modules\Ingredient\Models\Ingredient::formatQuantity($recipe->base_quantity, 4) }} {{ $baseUnit->symbol }}</span>
                                                            @else
                                                                <span class="text-muted">—</span>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endif
                            </section>
                        @empty
                            <div class="rc-empty-variant">
                                <i class="bi bi-info-circle"></i> Sản phẩm chưa có biến thể nào.
                            </div>
                        @endforelse
                    </div>
                </details>
            @endforeach
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    (function () {
        document.querySelectorAll('[data-auto-submit]').forEach(function (select) {
            select.addEventListener('change', function () {
                var form = select.closest('form');
                if (form) form.submit();
            });
        });

        var printBtn = document.getElementById('rcPrint');
        if (printBtn) {
            printBtn.addEventListener('click', function () {
                document.querySelectorAll('details.rc-card').forEach(function (card) {
                    card.open = true;
                });
                window.print();
            });
        }
    })();
</script>
@endpush
