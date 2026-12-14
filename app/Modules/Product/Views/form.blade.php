@extends('layouts.pos')

@section('title', $product->exists ? 'Sửa sản phẩm '.$product->name : 'Thêm sản phẩm')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/product.css') }}?v={{ filemtime(public_path('assets/css/product.css')) }}">
@endpush

@php
    $isEdit = $product->exists;

    // Giữ dữ liệu người dùng vừa nhập khi validate lỗi; ảnh cũ lấy từ DB theo id.
    $oldVariants = old('variants');
    $sourceRows = is_array($oldVariants) && $oldVariants !== [] ? $oldVariants : $variantRows;

    $initialVariants = [];

    foreach ($sourceRows as $index => $row) {
        $base = $variantRows[$index] ?? [];
        $recipes = $row['recipes'] ?? $base['recipes'] ?? [];

        $initialVariants[] = [
            'id' => isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : ($base['id'] ?? null),
            'name' => (string) ($row['name'] ?? $base['name'] ?? ''),
            'price' => (float) ($row['price'] ?? $base['price'] ?? 0),
            'is_active' => array_key_exists('is_active', $row)
                ? (bool) (int) $row['is_active']
                : (bool) ($base['is_active'] ?? true),
            'recipe_note' => (string) ($row['recipe_note'] ?? $base['recipe_note'] ?? ''),
            'remove_image' => ! empty($row['remove_image']),
            'image_url' => $base['image_url'] ?? null,
            'recipes' => array_values(array_map(fn ($recipe) => [
                'ingredient_id' => (int) ($recipe['ingredient_id'] ?? 0),
                'unit_id' => (int) ($recipe['unit_id'] ?? 0),
                'quantity' => (float) ($recipe['quantity'] ?? 0),
            ], is_array($recipes) ? $recipes : [])),
        ];
    }

    if ($initialVariants === []) {
        $initialVariants[] = [
            'id' => null,
            'name' => '',
            'price' => 0,
            'is_active' => true,
            'recipe_note' => '',
            'remove_image' => false,
            'image_url' => null,
            'recipes' => [],
        ];
    }

    // Có lỗi validate ở biến thể thì mở rộng tất cả để người dùng thấy ngay ô sai.
    $hasVariantErrors = collect($errors->getBag('default')->keys())
        ->contains(fn ($key) => str_starts_with($key, 'variants.'));

    $initial = [
        'code' => old('code', $product->code),
        'name' => old('name', $product->name),
        'product_category_id' => (int) old('product_category_id', $product->product_category_id),
        'type' => old('type', $product->type),
        'description' => old('description', $product->description),
        'sort_order' => (int) old('sort_order', $product->sort_order),
        'is_active' => (bool) (int) old('is_active', $product->is_active),
        'remove_image' => (bool) (int) old('remove_image', 0),
        'image_url' => $product->image_url,
        'variants' => $initialVariants,
        'variant_error' => $hasVariantErrors,
        'modifier_ids' => array_map('intval', (array) old('modifier_groups', $selectedModifierIds)),
    ];

    // Danh sách đơn vị dùng cho select động; render sẵn để x-model đồng bộ ngay khi Alpine khởi tạo.
    $allUnits = collect($ingredients)
        ->flatMap(fn (array $item) => $item['units'])
        ->unique('id')
        ->sortBy('id')
        ->values();
@endphp

@section('content')
<div class="pos-page pd-page" x-data="productForm(@js($initial), @js($ingredients), @js($modifierGroups), @js($isEdit))" x-cloak>
    <a class="pd-back" href="{{ route('admin.products.index') }}">
        <i class="bi bi-arrow-left"></i> Danh sách sản phẩm
    </a>

    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-cup-straw"></i></span>
                {{ $isEdit ? 'Chỉnh sửa sản phẩm' : 'Thêm sản phẩm mới' }}
            </h1>
            <p class="pos-subtitle">
                @if ($isEdit)
                    {{ $product->name }} · {{ $product->code }} · {{ $product->variants->count() }} biến thể
                @else
                    Khai báo thông tin món, biến thể và công thức pha chế để hiển thị trên menu POS.
                @endif
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-soft" href="{{ route('admin.products.index') }}">Hủy</a>
            <button class="btn btn-brand" type="submit" form="pdForm">
                <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo sản phẩm' }}
            </button>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger pd-flash" role="alert">
            <div class="d-flex align-items-start gap-2">
                <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                <div>
                    <strong>Có {{ $errors->count() }} thông tin cần kiểm tra lại</strong>
                    <ul class="mb-0 mt-1 ps-3">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    <form id="pdForm" method="POST" enctype="multipart/form-data"
          action="{{ $isEdit ? route('admin.products.update', $product) : route('admin.products.store') }}">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <div class="pd-form-grid">
            <div class="pd-form-main">
                {{-- 1. Thông tin sản phẩm --}}
                <section class="pd-section">
                    <header class="pd-section__head">
                        <span class="pd-section__step"><i class="bi bi-tag"></i></span>
                        <div>
                            <h2 class="pd-section__title">Thông tin sản phẩm</h2>
                            <p class="pd-section__sub">Mã, tên và danh mục dùng để hiển thị món trên menu POS.</p>
                        </div>
                    </header>

                    <div class="pd-field-grid">
                        <div class="pd-field">
                            <label class="pd-label" for="pdCode">Mã sản phẩm <span class="pd-req">*</span></label>
                            <input id="pdCode" type="text" name="code" x-model="code"
                                   class="form-control @error('code') is-invalid @enderror"
                                   maxlength="50" placeholder="VD: SP016" autocomplete="off">
                            <div class="pd-help">Để trống để hệ thống tự sinh mã.</div>
                            @error('code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="pd-field">
                            <label class="pd-label" for="pdName">Tên sản phẩm <span class="pd-req">*</span></label>
                            <input id="pdName" type="text" name="name" x-model="name"
                                   class="form-control @error('name') is-invalid @enderror"
                                   maxlength="150" placeholder="VD: Trà sữa trân châu" autocomplete="off">
                            @error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="pd-field-grid">
                        <div class="pd-field">
                            <label class="pd-label" for="pdCategory">Danh mục món <span class="pd-req">*</span></label>
                            <select id="pdCategory" name="product_category_id" x-model.number="product_category_id"
                                    class="form-select @error('product_category_id') is-invalid @enderror">
                                <option value="0">— Chọn danh mục —</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                @endforeach
                            </select>
                            <div class="pd-help">
                                Chưa có danh mục phù hợp?
                                <a href="{{ route('admin.products.categories.create') }}" target="_blank">Tạo danh mục mới</a>.
                            </div>
                            @error('product_category_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="pd-field">
                            <span class="pd-label">Trạng thái bán</span>
                            <label class="pd-switch">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" name="is_active" value="1" x-model="is_active">
                                <span class="pd-switch__track"><span class="pd-switch__thumb"></span></span>
                                <span class="pd-switch__text" x-text="is_active ? 'Đang bán' : 'Tạm ẩn'"></span>
                            </label>
                            <div class="pd-help">Món tạm ẩn sẽ không hiện trên menu bán hàng và menu QR.</div>
                        </div>
                    </div>

                    <div class="pd-field">
                        <span class="pd-label">Dạng sản phẩm <span class="pd-req">*</span></span>
                        <div class="pd-type-grid">
                            <template x-for="(option, key) in typeOptions" :key="key">
                                <label class="pd-type-card" :class="{ 'is-active': type === key }">
                                    <input type="radio" name="type" :value="key" x-model="type">
                                    <span class="pd-type-card__icon"><i class="bi" :class="option.icon"></i></span>
                                    <span class="pd-type-card__body">
                                        <strong x-text="option.label"></strong>
                                        <small x-text="option.hint"></small>
                                    </span>
                                </label>
                            </template>
                        </div>
                        @error('type')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>

                    <div class="pd-field-grid">
                        <div class="pd-field">
                            <label class="pd-label" for="pdDesc">Mô tả</label>
                            <textarea id="pdDesc" name="description" x-model="description" rows="3"
                                      class="form-control @error('description') is-invalid @enderror"
                                      maxlength="2000"
                                      placeholder="Mô tả ngắn hiển thị trên menu (tuỳ chọn)…"></textarea>
                            @error('description')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="pd-field">
                            <label class="pd-label" for="pdSort">Thứ tự hiển thị</label>
                            <input id="pdSort" type="number" name="sort_order" x-model.number="sort_order"
                                   class="form-control @error('sort_order') is-invalid @enderror"
                                   min="0" max="9999" step="1">
                            <div class="pd-help">Số nhỏ hiển thị trước trong danh mục.</div>
                            @error('sort_order')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="pd-field">
                        <span class="pd-label">Ảnh sản phẩm</span>
                        <div class="pd-image-field">
                            <div class="pd-image-preview">
                                <template x-if="imagePreview || (imageUrl && !removeImage)">
                                    <img :src="imagePreview || imageUrl" alt="Ảnh sản phẩm">
                                </template>
                                <template x-if="!(imagePreview || (imageUrl && !removeImage))">
                                    <span class="pd-image-placeholder"><i class="bi bi-image"></i></span>
                                </template>
                            </div>
                            <div class="pd-image-controls">
                                <input x-ref="productImageInput" type="file" name="image"
                                       accept="image/jpeg,image/png,image/webp"
                                       class="form-control form-control-sm @error('image') is-invalid @enderror"
                                       x-on:change="pickProductImage($event)">
                                <div class="pd-help">JPG / PNG / WEBP, tối đa 4MB.</div>
                                <button type="button" class="btn btn-sm btn-ghost pd-image-remove"
                                        x-show="imagePreview || (imageUrl && !removeImage)"
                                        x-on:click="clearProductImage()">
                                    <i class="bi bi-x-circle me-1"></i> Xóa ảnh
                                </button>
                                <input type="hidden" name="remove_image" :value="removeImage ? 1 : 0">
                            </div>
                        </div>
                        @error('image')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                </section>

                {{-- 2. Biến thể + công thức --}}
                <section class="pd-section">
                    <header class="pd-section__head pd-section__head--split">
                        <div class="d-flex align-items-start gap-3">
                            <span class="pd-section__step"><i class="bi bi-layers"></i></span>
                            <div>
                                <h2 class="pd-section__title">Biến thể &amp; công thức</h2>
                                <p class="pd-section__sub">
                                    Mỗi sản phẩm cần ít nhất một biến thể (size M, S, L…). Sản phẩm dạng pha chế
                                    khai báo định lượng nguyên liệu cho từng biến thể.
                                </p>
                            </div>
                        </div>
                        <div class="pd-variant-head-actions">
                            <button type="button" class="btn btn-ghost btn-sm" x-show="variants.length > 1"
                                    x-on:click="toggleAllVariants()">
                                <i class="bi" :class="allOpen() ? 'bi-arrows-collapse' : 'bi-arrows-expand'"></i>
                                <span x-text="allOpen() ? 'Thu gọn tất cả' : 'Mở rộng tất cả'"></span>
                            </button>
                            <button type="button" class="btn btn-soft btn-sm" x-on:click="addVariant()"
                                    :disabled="variants.length >= 30">
                                <i class="bi bi-plus-lg me-1"></i> Thêm biến thể
                            </button>
                        </div>
                    </header>

                    @error('variants')<div class="pd-error">{{ $message }}</div>@enderror

                    <div class="pd-variant-nav" x-show="variants.length > 1" x-cloak>
                        <div class="pd-variant-nav__scroll">
                            <template x-for="(variant, index) in variants" :key="'nav-' + variant.uid">
                                <button type="button" class="pd-variant-nav__chip"
                                        :class="navChipClasses(variant)"
                                        x-on:click="focusVariant(index)"
                                        :title="'Đi tới biến thể ' + (index + 1) + ': ' + (variant.name || 'chưa đặt tên')">
                                    <span class="pd-variant-nav__dot"></span>
                                    <span class="pd-variant-nav__name"
                                          x-text="(index + 1) + '. ' + (variant.name || 'Chưa đặt tên')"></span>
                                    <span class="pd-variant-nav__price"
                                          x-text="variant.price > 0 ? money(variant.price) : '—'"></span>
                                </button>
                            </template>
                        </div>
                        <span class="pd-variant-nav__count" x-text="variants.length + ' biến thể'"></span>
                    </div>

                    <div class="pd-variant-list">
                        <template x-for="(variant, index) in variants" :key="variant.uid">
                            <article class="pd-variant"
                                     :id="'pdVariant-' + variant.uid"
                                     :class="variantClasses(variant)"
                                     x-on:focusin="activeUid = variant.uid">
                                <header class="pd-variant__head">
                                    <button type="button" class="pd-variant__toggle"
                                            x-on:click="toggleVariant(index)"
                                            :aria-expanded="variant.open ? 'true' : 'false'"
                                            :title="variant.open ? 'Thu gọn biến thể' : 'Mở rộng biến thể'">
                                        <span class="pd-variant__badge"
                                              x-text="variantBadge(variant, index)"></span>
                                        <span class="pd-variant__title">
                                            <span class="pd-variant__no" x-text="'Biến thể ' + (index + 1)"></span>
                                            <span class="pd-variant__name"
                                                  x-text="variant.name || 'Chưa đặt tên'"></span>
                                        </span>
                                        <span class="pd-state" :class="variant.is_active ? 'is-on' : 'is-off'"
                                              x-text="variant.is_active ? 'Đang bán' : 'Tạm ẩn'"></span>
                                        <span class="pd-variant__caret">
                                            <i class="bi" :class="variant.open ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
                                        </span>
                                    </button>
                                    <div class="pd-variant__tools">
                                        <span class="pd-variant__price"
                                              x-text="variant.price > 0 ? money(variant.price) : 'Chưa có giá'"></span>
                                        <span class="pd-variant__cost"
                                              x-show="type === 'recipe' && variant.recipes.length > 0"
                                              :title="'Giá vốn tạm tính · ' + variant.recipes.length + ' nguyên liệu trong công thức'">
                                            <i class="bi bi-cash-stack"></i>
                                            <span x-text="money(recipeCost(variant))"></span>
                                            <span class="pd-variant__cost-sep">·</span>
                                            <span x-text="variant.recipes.length + ' NL'"></span>
                                        </span>
                                        <button type="button" class="pd-icon-btn" x-on:click="duplicateVariant(index)"
                                                :disabled="variants.length >= 30" title="Nhân bản biến thể">
                                            <i class="bi bi-copy"></i>
                                        </button>
                                        <button type="button" class="pd-icon-btn" x-on:click="removeVariant(index)"
                                                :disabled="variants.length <= 1" title="Xóa biến thể">
                                            <i class="bi bi-trash3"></i>
                                        </button>
                                    </div>
                                </header>

                                <input type="hidden" :name="'variants[' + index + '][id]'" :value="variant.id || ''">
                                <input type="hidden" :name="'variants[' + index + '][remove_image]'"
                                       :value="variant.removeImage ? 1 : 0">

                                <div class="pd-variant__body" x-show="variant.open">
                                <div class="pd-variant__grid">
                                    <div class="pd-field">
                                        <label class="pd-label">Tên biến thể <span class="pd-req">*</span></label>
                                        <input type="text" class="form-control" maxlength="100"
                                               :name="'variants[' + index + '][name]'"
                                               :data-variant-name="variant.uid"
                                               x-model="variant.name" placeholder="VD: Size M">
                                    </div>

                                    <div class="pd-field">
                                        <label class="pd-label">Giá bán <span class="pd-req">*</span></label>
                                        <div class="input-group pd-money-group">
                                            <input type="text" class="form-control pd-money" inputmode="numeric"
                                                   autocomplete="off" placeholder="0" maxlength="15"
                                                   x-init="$el.value = moneyInput(variant.price)"
                                                   x-on:input="onPriceInput(variant, $event)"
                                                   x-on:focus="$event.target.select()"
                                                   x-on:keydown.enter.prevent>
                                            <span class="input-group-text">đ</span>
                                        </div>
                                        <input type="hidden" :name="'variants[' + index + '][price]'"
                                               :value="variant.price">
                                        <div class="pd-help pd-money-hint"
                                             x-show="type === 'recipe' && variant.price > 0">
                                            <i class="bi bi-graph-up-arrow"></i>
                                            <span x-text="'Lãi gộp ' + money(variant.price - recipeCost(variant))
                                                + ' · ' + marginPercent(variant) + '%'"></span>
                                        </div>
                                    </div>

                                    <div class="pd-field">
                                        <span class="pd-label">Trạng thái</span>
                                        <label class="pd-switch pd-switch--sm">
                                            <input type="hidden" :name="'variants[' + index + '][is_active]'" value="0">
                                            <input type="checkbox" :name="'variants[' + index + '][is_active]'" value="1"
                                                   x-model="variant.is_active">
                                            <span class="pd-switch__track"><span class="pd-switch__thumb"></span></span>
                                            <span class="pd-switch__text" x-text="variant.is_active ? 'Đang bán' : 'Tạm ẩn'"></span>
                                        </label>
                                    </div>

                                    <div class="pd-field">
                                        <span class="pd-label">Ảnh biến thể</span>
                                        <div class="pd-variant__image">
                                            <div class="pd-thumb pd-thumb--lg">
                                                <template x-if="variant.imagePreview || (variant.image_url && !variant.removeImage)">
                                                    <img :src="variant.imagePreview || variant.image_url" alt="">
                                                </template>
                                                <template x-if="!(variant.imagePreview || (variant.image_url && !variant.removeImage))">
                                                    <i class="bi bi-image"></i>
                                                </template>
                                            </div>
                                            <div class="pd-variant__image-controls">
                                                <input type="file" accept="image/jpeg,image/png,image/webp"
                                                       class="pd-file-input"
                                                       :id="'pdVarImage' + index"
                                                       :name="'variants[' + index + '][image]'"
                                                       x-on:change="pickVariantImage(index, $event)">
                                                <label class="btn btn-sm btn-soft pd-file-btn"
                                                       :for="'pdVarImage' + index">
                                                    <i class="bi bi-upload me-1"></i>
                                                    <span x-text="(variant.imagePreview || (variant.image_url && !variant.removeImage)) ? 'Đổi ảnh' : 'Chọn ảnh'"></span>
                                                </label>
                                                <button type="button" class="btn btn-sm btn-ghost pd-image-remove"
                                                        x-show="variant.imagePreview || (variant.image_url && !variant.removeImage)"
                                                        x-on:click="clearVariantImage(index)">
                                                    <i class="bi bi-x-circle me-1"></i> Xóa ảnh
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="pd-recipes" x-show="type === 'recipe'">
                                    <header class="pd-recipes__head">
                                        <div>
                                            <h3><i class="bi bi-beaker me-1"></i> Công thức pha chế</h3>
                                            <p>Định lượng nguyên liệu cho riêng biến thể này. Gõ một phần tên hoặc mã để tìm nhanh nguyên liệu; hệ thống tự quy đổi về đơn vị cơ sở để trừ kho và tính giá vốn.</p>
                                        </div>
                                        <button type="button" class="btn btn-soft btn-sm" x-on:click="addRecipe(index)">
                                            <i class="bi bi-plus-lg me-1"></i> Thêm nguyên liệu
                                        </button>
                                    </header>

                                    <div class="pd-recipe-note">
                                        <label class="pd-label" :for="'pdRecipeNote' + index">
                                            <i class="bi bi-journal-text me-1"></i> Ghi chú công thức
                                        </label>
                                        <textarea class="form-control" rows="2" maxlength="2000"
                                                  :id="'pdRecipeNote' + index"
                                                  :name="'variants[' + index + '][recipe_note]'"
                                                  x-model="variant.recipe_note"
                                                  placeholder="VD: Ủ trà 20g/1L nước 90°C trong 15 phút; lắc 8 giây rồi mới cho đá…"></textarea>
                                        <div class="pd-help">
                                            Ghi chú riêng cho biến thể này: cách ủ trà, thứ tự cho nguyên liệu, mẹo pha chế…
                                        </div>
                                    </div>

                                    <div class="pd-recipe-head" aria-hidden="true">
                                        <span>Nguyên liệu (tìm theo tên/mã)</span>
                                        <span>Đơn vị</span>
                                        <span>Định lượng</span>
                                        <span class="text-end">Quy đổi</span>
                                        <span></span>
                                    </div>

                                    <template x-for="(recipe, rIndex) in variant.recipes" :key="recipe.uid">
                                        <div class="pd-recipe">
                                            <div class="pd-ingredient"
                                                 :class="{ 'is-open': recipe.pickerOpen }"
                                                 x-on:click.outside="closeIngredient(recipe)">
                                                <div class="pd-ingredient__field">
                                                    <i class="bi bi-search pd-ingredient__icon" aria-hidden="true"></i>
                                                    <input type="text" class="form-control pd-ingredient__input"
                                                           x-model="recipe.query"
                                                           x-on:focus="openIngredient(recipe, $el)"
                                                           x-on:click="openIngredient(recipe, $el)"
                                                           x-on:input="onIngredientSearch(recipe, $event)"
                                                           x-on:keydown.arrow-down.prevent="moveIngredientHighlight(recipe, 1, $el)"
                                                           x-on:keydown.arrow-up.prevent="moveIngredientHighlight(recipe, -1, $el)"
                                                           x-on:keydown.enter.prevent="chooseHighlightedIngredient(recipe)"
                                                           x-on:keydown.escape.prevent="closeIngredient(recipe)"
                                                           x-on:keydown.tab="closeIngredient(recipe)"
                                                           placeholder="Nhập tên hoặc mã nguyên liệu…"
                                                           autocomplete="off" spellcheck="false"
                                                           role="combobox" aria-autocomplete="list"
                                                           :aria-expanded="recipe.pickerOpen ? 'true' : 'false'">
                                                    <button type="button" class="pd-ingredient__clear"
                                                            x-show="recipe.query !== ''"
                                                            x-on:click="clearIngredient(recipe, $el)"
                                                            x-on:mousedown.prevent
                                                            tabindex="-1" title="Bỏ chọn nguyên liệu">
                                                        <i class="bi bi-x-lg"></i>
                                                    </button>
                                                </div>

                                                <input type="hidden"
                                                       :name="'variants[' + index + '][recipes][' + rIndex + '][ingredient_id]'"
                                                       :value="recipe.ingredient_id">

                                                <div class="pd-ingredient__menu" x-show="recipe.pickerOpen" x-cloak>
                                                    <div class="pd-ingredient__menu-head">
                                                        <span x-text="recipe.typing ? 'Kết quả tìm kiếm' : 'Chọn nguyên liệu'"></span>
                                                        <span x-text="recipe.resultTotal + ' nguyên liệu'"></span>
                                                    </div>

                                                    <template x-for="(item, optionIndex) in recipe.results" :key="item.id">
                                                        <button type="button" class="pd-ingredient__option"
                                                                :class="{ 'is-active': optionIndex === recipe.highlight, 'is-selected': Number(recipe.ingredient_id) === Number(item.id) }"
                                                                x-on:mousedown.prevent="chooseIngredient(recipe, item)"
                                                                x-on:mouseenter="recipe.highlight = optionIndex">
                                                            <span class="pd-ingredient__option-main">
                                                                <span class="pd-ingredient__option-name" x-text="item.name"></span>
                                                                <span class="pd-ingredient__option-code" x-text="item.code"></span>
                                                                <span class="pd-ingredient__option-off" x-show="! item.active">tạm ẩn</span>
                                                            </span>
                                                            <span class="pd-ingredient__option-meta">
                                                                <span x-text="item.unit_symbol"></span>
                                                                <template x-if="item.group">
                                                                    <span x-text="'· ' + item.group"></span>
                                                                </template>
                                                            </span>
                                                        </button>
                                                    </template>

                                                    <div class="pd-ingredient__empty" x-show="recipe.results.length === 0">
                                                        <i class="bi bi-search"></i>
                                                        <span x-show="recipe.typing && recipe.query !== ''"
                                                              x-text="'Không tìm thấy nguyên liệu khớp “' + recipe.query + '”.'"></span>
                                                        <span x-show="! recipe.typing || recipe.query === ''">
                                                            Chưa có nguyên liệu nào.
                                                            <a href="{{ route('admin.ingredients.create') }}" target="_blank">Tạo nguyên liệu</a>.
                                                        </span>
                                                    </div>

                                                    <div class="pd-ingredient__more"
                                                         x-show="recipe.results.length > 0 && recipe.resultTotal > recipe.results.length"
                                                         x-text="'Đang hiển thị ' + recipe.results.length + '/' + recipe.resultTotal + ' — nhập thêm để thu hẹp'"></div>
                                                </div>
                                            </div>

                                            <select class="form-select"
                                                    :name="'variants[' + index + '][recipes][' + rIndex + '][unit_id]'"
                                                    x-model.number="recipe.unit_id"
                                                    :disabled="!recipe.ingredient_id">
                                                <option value="0">— Đơn vị —</option>
                                                @foreach ($allUnits as $unit)
                                                    <option value="{{ $unit['id'] }}"
                                                            x-bind:disabled="!isUnitAllowed(recipe.ingredient_id, {{ $unit['id'] }})">
                                                        {{ $unit['name'] }} ({{ $unit['symbol'] }})
                                                    </option>
                                                @endforeach
                                            </select>

                                            <div class="input-group">
                                                <input type="number" class="form-control" min="0" step="any"
                                                       :name="'variants[' + index + '][recipes][' + rIndex + '][quantity]'"
                                                       x-model.number="recipe.quantity" placeholder="0">
                                                <span class="input-group-text" x-text="unitSymbol(recipe.ingredient_id, recipe.unit_id)"></span>
                                            </div>

                                            <div class="pd-recipe__base">
                                                <span x-text="baseQuantityText(recipe)"></span>
                                                <small x-show="baseQuantity(recipe) > 0"
                                                       x-text="baseUnitLabel(recipe.ingredient_id)"></small>
                                            </div>

                                            <button type="button" class="pd-icon-btn" x-on:click="removeRecipe(index, rIndex)"
                                                    title="Xóa nguyên liệu">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </div>
                                    </template>

                                    <div class="pd-recipes__empty" x-show="variant.recipes.length === 0">
                                        <i class="bi bi-inbox"></i>
                                        <span>Chưa có nguyên liệu. Bấm “Thêm nguyên liệu” để khai báo công thức.</span>
                                    </div>

                                    <footer class="pd-recipes__foot">
                                        <span><i class="bi bi-list-check me-1"></i><span x-text="variant.recipes.length"></span> nguyên liệu</span>
                                        <span><i class="bi bi-cash-coin me-1"></i>Giá vốn tạm tính:
                                            <strong x-text="money(recipeCost(variant))"></strong>
                                        </span>
                                    </footer>
                                </div>

                                <div class="pd-variant__foot" x-show="type !== 'recipe'">
                                    <i class="bi bi-info-circle me-1"></i>
                                    <span x-text="type === 'direct'
                                        ? 'Sản phẩm bán trực tiếp — không cần công thức, tồn kho quản lý theo số lượng nhập/bán.'
                                        : 'Sản phẩm không quản lý kho — không cần công thức pha chế.'"></span>
                                </div>
                                </div>{{-- /.pd-variant__body --}}
                            </article>
                        </template>
                    </div>
                </section>

                {{-- 3. Nhóm tùy chọn --}}
                <section class="pd-section">
                    <header class="pd-section__head">
                        <span class="pd-section__step"><i class="bi bi-sliders"></i></span>
                        <div>
                            <h2 class="pd-section__title">Nhóm tùy chọn</h2>
                            <p class="pd-section__sub">Topping, mức đường, mức đá… khách chọn khi gọi món (tuỳ chọn).</p>
                        </div>
                    </header>

                    @if (count($modifierGroups) === 0)
                        <div class="pd-empty-inline">
                            <i class="bi bi-sliders"></i>
                            Chưa có nhóm tùy chọn nào đang bật.
                            <a href="{{ route('admin.modifiers.create') }}" target="_blank">Tạo nhóm tùy chọn</a>.
                        </div>
                    @else
                        <div class="pd-mods">
                            <template x-for="group in modifierGroups" :key="group.id">
                                <label class="pd-mod" :class="{ 'is-checked': group.checked }">
                                    <input type="checkbox" name="modifier_groups[]" :value="group.id" x-model="group.checked">
                                    <span class="pd-mod__check"><i class="bi bi-check-lg"></i></span>
                                    <span class="pd-mod__body">
                                        <strong x-text="group.name"></strong>
                                        <small>
                                            <span x-text="group.type_label"></span> ·
                                            <span x-text="group.rule_label"></span> ·
                                            <span x-text="group.modifiers_count + ' lựa chọn'"></span>
                                            <template x-if="! group.active">
                                                <em> · tạm ẩn</em>
                                            </template>
                                        </small>
                                    </span>
                                </label>
                            </template>
                        </div>
                    @endif
                </section>
            </div>

            {{-- Aside --}}
            <aside class="pd-form-aside">
                <div class="pd-preview">
                    <div class="pd-preview__head">
                        <span class="pd-preview__label"><i class="bi bi-eye me-1"></i> Xem trước menu</span>
                        <span class="pd-state" :class="warnings.length ? 'is-off' : 'is-on'"
                              x-text="warnings.length ? 'Cần kiểm tra' : 'Hợp lệ'"></span>
                    </div>

                    <div class="pd-preview__media">
                        <template x-if="imagePreview || (imageUrl && !removeImage)">
                            <img :src="imagePreview || imageUrl" alt="">
                        </template>
                        <template x-if="!(imagePreview || (imageUrl && !removeImage))">
                            <span class="pd-preview__placeholder"><i class="bi" :class="typeIcon"></i></span>
                        </template>
                        <span class="pd-preview__type pd-type--badge" x-text="typeShortLabel"></span>
                    </div>

                    <div class="pd-preview__body">
                        <div class="pd-preview__name" x-text="name || 'Tên sản phẩm'"></div>
                        <div class="pd-preview__code" x-text="(code || 'SP---') + (categoryName ? ' · ' + categoryName : '')"></div>

                        <div class="pd-preview__stats">
                            <div class="pd-preview__stat">
                                <span>Số biến thể</span>
                                <strong x-text="variants.length"></strong>
                            </div>
                            <div class="pd-preview__stat">
                                <span>Giá bán</span>
                                <strong x-text="priceLabel"></strong>
                            </div>
                            <div class="pd-preview__stat">
                                <span>Giá vốn thấp nhất</span>
                                <strong x-text="money(minCost)"></strong>
                            </div>
                            <div class="pd-preview__stat">
                                <span>Lãi gộp / suất</span>
                                <strong x-text="money(margin)"></strong>
                            </div>
                        </div>

                        <ul class="pd-preview__list">
                            <template x-for="variant in variants" :key="variant.uid">
                                <li>
                                    <span class="pd-preview__item-name" x-text="variant.name || 'Biến thể mới'"></span>
                                    <span class="pd-preview__item-value">
                                        <span x-text="money(variant.price)"></span>
                                        <template x-if="type === 'recipe'">
                                            <small x-text="'· vốn ' + money(recipeCost(variant))"></small>
                                        </template>
                                    </span>
                                </li>
                            </template>
                        </ul>

                        <div class="pd-preview__warn" x-show="warnings.length > 0">
                            <template x-for="warning in warnings" :key="warning">
                                <div><i class="bi bi-exclamation-triangle me-1"></i><span x-text="warning"></span></div>
                            </template>
                        </div>
                    </div>
                </div>

                <div class="pd-tips">
                    <h3><i class="bi bi-lightbulb me-1"></i> Gợi ý khai báo</h3>
                    <ul>
                        <li><strong>Pha chế (recipe)</strong>: mỗi biến thể cần ít nhất một nguyên liệu và định lượng &gt; 0.</li>
                        <li>Chọn đơn vị đúng với nguyên liệu (g, ml, cái…); hệ thống tự quy đổi về đơn vị cơ sở.</li>
                        <li><strong>Bán trực tiếp</strong> dùng cho chai/lon/hộp nhập sẵn, không cần công thức.</li>
                        <li><strong>Không quản kho</strong> dùng cho trà đá, đá lẻ — không theo dõi tồn kho.</li>
                        <li>Giá vốn tạm tính = định lượng × giá tham chiếu nguyên liệu.</li>
                    </ul>
                </div>

                @if ($isEdit)
                    <div class="pd-danger">
                        <h3><i class="bi bi-exclamation-triangle me-1"></i> Vùng nguy hiểm</h3>
                        <p>Xóa sản phẩm sẽ xóa toàn bộ biến thể, công thức và ảnh — không thể hoàn tác.</p>
                        <button type="button" class="btn btn-outline-danger btn-sm"
                                data-bs-toggle="modal" data-bs-target="#pdFormDeleteModal">
                            <i class="bi bi-trash3 me-1"></i> Xóa sản phẩm
                        </button>
                    </div>
                @endif
            </aside>
        </div>

        <div class="pd-save-bar">
            <div class="pd-save-bar__info">
                <i class="bi bi-info-circle"></i>
                <span x-text="is_active ? 'Sản phẩm sẽ hiện trên menu ngay khi lưu (nếu biến thể đang bán).' : 'Sản phẩm đang tạm ẩn, không hiện trên menu.'"></span>
            </div>
            <div class="d-flex gap-2">
                <a class="btn btn-soft" href="{{ route('admin.products.index') }}">Hủy</a>
                <button class="btn btn-brand" type="submit">
                    <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo sản phẩm' }}
                </button>
            </div>
        </div>
    </form>
</div>

@if ($isEdit)
    <div class="modal fade" id="pdFormDeleteModal" tabindex="-1" aria-labelledby="pdFormDeleteTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content pd-modal">
                <div class="modal-body">
                    <div class="pd-confirm__icon"><i class="bi bi-trash3"></i></div>
                    <h2 class="pd-confirm__title" id="pdFormDeleteTitle">Xóa sản phẩm?</h2>
                    <p class="pd-confirm__text">
                        <strong>{{ $product->name }}</strong> ({{ $product->code }}) cùng
                        {{ $product->variants->count() }} biến thể, công thức pha chế và ảnh sẽ bị xóa vĩnh viễn.
                    </p>
                    <form method="POST" action="{{ route('admin.products.destroy', $product) }}">
                        @csrf @method('DELETE')
                        <div class="pd-confirm__actions">
                            <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                            <button type="submit" class="btn btn-danger">
                                <i class="bi bi-trash3 me-1"></i> Xóa sản phẩm
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection

@push('scripts')
<script>
    window.productForm = function (initial, ingredients, modifierGroups, isEdit) {
        var uid = 0;
        // Màu nhận diện ổn định cho từng biến thể (không đổi khi xóa/thêm biến thể khác).
        var colorSeq = 0;
        var RESULT_LIMIT = 60;

        // Chuẩn hoá tiếng Việt: bỏ dấu, đ→d, gộp khoảng trắng để gõ không dấu vẫn tìm được.
        var normalizeText = function (value) {
            return String(value == null ? '' : value)
                .toLowerCase()
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .replace(/đ/g, 'd')
                .replace(/\s+/g, ' ')
                .trim();
        };

        var ingredientMap = {};
        (ingredients || []).forEach(function (item) {
            item._search = normalizeText((item.name || '') + ' ' + (item.code || ''));
            ingredientMap[Number(item.id)] = item;
        });

        var ingredientLabel = function (id) {
            var ingredient = ingredientMap[Number(id)];
            if (!ingredient) return '';

            return ingredient.name + (ingredient.code ? ' (' + ingredient.code + ')' : '');
        };

        var selectedModifiers = (initial.modifier_ids || []).map(Number);

        var makeRecipe = function (recipe) {
            var ingredientId = Number(recipe.ingredient_id) || 0;

            return {
                uid: 'rcp-' + (++uid),
                ingredient_id: ingredientId,
                unit_id: Number(recipe.unit_id) || 0,
                quantity: Number(recipe.quantity) || 0,
                query: ingredientLabel(ingredientId),
                typing: false,
                pickerOpen: false,
                highlight: 0,
                results: [],
                resultTotal: 0,
            };
        };

        var makeVariant = function (variant) {
            return {
                uid: 'var-' + (++uid),
                color: colorSeq++,
                open: true,
                id: variant.id ? Number(variant.id) : null,
                name: variant.name || '',
                price: Number(variant.price) || 0,
                is_active: variant.is_active !== false,
                image_url: variant.image_url || null,
                imagePreview: null,
                removeImage: !!variant.remove_image,
                recipe_note: variant.recipe_note || '',
                recipes: (variant.recipes || []).map(makeRecipe),
            };
        };

        var variants = (initial.variants || []).map(makeVariant);

        if (variants.length === 0) {
            variants = [makeVariant({})];
        }

        // Nhiều biến thể: thu gọn bớt để không rối, chỉ giữ biến thể đầu mở sẵn.
        // Có lỗi validate ở biến thể thì mở hết để thấy ngay ô cần sửa.
        if (!initial.variant_error && variants.length > 2) {
            variants.forEach(function (variant, index) {
                variant.open = index === 0;
            });
        }

        return {
            isEdit: !!isEdit,
            activeUid: variants.length ? variants[0].uid : null,
            code: initial.code || '',
            name: initial.name || '',
            product_category_id: Number(initial.product_category_id) || 0,
            type: initial.type || 'recipe',
            description: initial.description || '',
            sort_order: Number(initial.sort_order) || 0,
            is_active: initial.is_active !== false,
            removeImage: !!initial.remove_image,
            imageUrl: initial.image_url || null,
            imagePreview: null,

            ingredients: ingredients || [],
            typeOptions: {
                recipe: @js($typeOptions['recipe']),
                direct: @js($typeOptions['direct']),
                none: @js($typeOptions['none']),
            },

            variants: variants,

            modifierGroups: (modifierGroups || []).map(function (group) {
                return {
                    id: Number(group.id),
                    name: group.name,
                    type_label: group.type_label,
                    rule_label: group.rule_label,
                    modifiers_count: Number(group.modifiers_count) || 0,
                    active: !!group.active,
                    checked: selectedModifiers.indexOf(Number(group.id)) !== -1,
                };
            }),

            /* ---------------------------------------------------- Ảnh */

            pickProductImage(event) {
                var file = event.target.files && event.target.files[0];
                if (!file) return;

                var self = this;
                var reader = new FileReader();
                reader.onload = function (e) {
                    self.imagePreview = e.target.result;
                    self.removeImage = false;
                };
                reader.readAsDataURL(file);
            },

            clearProductImage() {
                this.imagePreview = null;
                this.removeImage = true;

                if (this.$refs.productImageInput) {
                    this.$refs.productImageInput.value = '';
                }
            },

            pickVariantImage(index, event) {
                var file = event.target.files && event.target.files[0];
                var variant = this.variants[index];
                if (!file || !variant) return;

                var reader = new FileReader();
                reader.onload = function (e) {
                    variant.imagePreview = e.target.result;
                    variant.removeImage = false;
                };
                reader.readAsDataURL(file);
            },

            clearVariantImage(index) {
                var variant = this.variants[index];
                if (!variant) return;

                variant.imagePreview = null;
                variant.removeImage = true;

                var input = document.querySelector('input[name="variants[' + index + '][image]"]');
                if (input) input.value = '';
            },

            /* ------------------------------------------------- Biến thể */

            // Chữ trên badge màu: lấy chữ cái đầu (tối đa 2 từ) để nhìn là phân biệt được.
            variantBadge(variant, index) {
                var name = String(variant.name || '').trim();
                if (! name) return String(index + 1);

                var parts = name.split(/\s+/).filter(Boolean);
                if (parts.length === 1) {
                    return parts[0].slice(0, 2).toUpperCase();
                }

                return (parts[0].charAt(0) + parts[parts.length - 1].charAt(0)).toUpperCase();
            },

            // Alpine không trộn object trong mảng :class ổn định, nên trả về chuỗi class dựng sẵn.
            variantClasses(variant) {
                return [
                    'pd-accent-' + (variant.color % 6),
                    variant.open ? '' : 'is-collapsed',
                    variant.is_active ? '' : 'is-off',
                ].filter(Boolean).join(' ');
            },

            navChipClasses(variant) {
                return [
                    'pd-accent-' + (variant.color % 6),
                    variant.is_active ? '' : 'is-off',
                    this.activeUid === variant.uid ? 'is-active' : '',
                ].filter(Boolean).join(' ');
            },

            allOpen() {
                return this.variants.every(function (variant) { return variant.open; });
            },

            toggleVariant(index) {
                var variant = this.variants[index];
                if (! variant) return;

                variant.open = ! variant.open;
                this.activeUid = variant.uid;
            },

            toggleAllVariants() {
                var open = ! this.allOpen();

                this.variants.forEach(function (variant) {
                    variant.open = open;
                });
            },

            focusVariant(index) {
                var variant = this.variants[index];
                if (! variant) return;

                variant.open = true;
                this.activeUid = variant.uid;
                this.scrollToVariant(variant);
            },

            scrollToVariant(variant) {
                if (! variant) return;

                this.$nextTick(function () {
                    var element = document.getElementById('pdVariant-' + variant.uid);
                    if (element && element.scrollIntoView) {
                        element.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                });
            },

            focusVariantName(variant) {
                if (! variant) return;

                this.$nextTick(function () {
                    var input = document.querySelector('[data-variant-name="' + variant.uid + '"]');
                    if (input) {
                        input.focus();
                        if (input.select) input.select();
                    }
                });
            },

            addVariant() {
                if (this.variants.length >= 30) return;

                var variant = makeVariant({});
                variant.open = true;

                this.variants.push(variant);
                this.activeUid = variant.uid;
                this.scrollToVariant(variant);
                this.focusVariantName(variant);
            },

            duplicateVariant(index) {
                var source = this.variants[index];
                if (!source || this.variants.length >= 30) return;

                var copy = makeVariant({
                    name: (source.name + ' (bản sao)').slice(0, 100),
                    price: source.price,
                    is_active: source.is_active,
                    recipe_note: source.recipe_note,
                    recipes: (source.recipes || []).map(function (recipe) {
                        return {
                            ingredient_id: recipe.ingredient_id,
                            unit_id: recipe.unit_id,
                            quantity: recipe.quantity,
                        };
                    }),
                });

                copy.open = true;
                this.variants.splice(index + 1, 0, copy);
                this.activeUid = copy.uid;
                this.scrollToVariant(copy);
                this.focusVariantName(copy);
            },

            removeVariant(index) {
                if (this.variants.length <= 1) return;

                var removed = this.variants[index];
                this.variants.splice(index, 1);

                if (removed && this.activeUid === removed.uid) {
                    var next = this.variants[Math.min(index, this.variants.length - 1)];
                    this.activeUid = next ? next.uid : null;
                }
            },

            /* ------------------------------------------------- Giá bán */

            groupDigits(value) {
                var number = Math.round(Number(value) || 0);

                if (!number) return '';

                return new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 0 }).format(number);
            },

            moneyInput(value) {
                return this.groupDigits(value);
            },

            onPriceInput(variant, event) {
                var digits = String(event.target.value == null ? '' : event.target.value)
                    .replace(/[^\d]/g, '')
                    .slice(0, 12);

                variant.price = digits === '' ? 0 : parseInt(digits, 10);
                event.target.value = this.groupDigits(variant.price);
            },

            marginPercent(variant) {
                var price = Number(variant.price) || 0;
                if (price <= 0) return 0;

                return Math.round(((price - this.recipeCost(variant)) / price) * 100);
            },

            /* ------------------------------------------------- Công thức */

            ingredientLabel(id) {
                return ingredientLabel(id);
            },

            openIngredient(recipe, element) {
                // Mỗi lúc chỉ mở một danh sách nguyên liệu để tránh chồng menu.
                var self = this;

                this.variants.forEach(function (variant) {
                    (variant.recipes || []).forEach(function (other) {
                        if (other !== recipe && other.pickerOpen) self.closeIngredient(other);
                    });
                });

                recipe.pickerOpen = true;
                recipe.highlight = 0;

                if (!recipe.typing) {
                    this.buildIngredientResults(recipe);
                }

                // Danh sách dài: cuộn tới nguyên liệu đang chọn để thấy ngay.
                this.$nextTick(function () {
                    var wrap = element && element.closest ? element.closest('.pd-ingredient') : null;
                    var option = wrap ? wrap.querySelector('.pd-ingredient__option.is-selected') : null;

                    if (option && option.scrollIntoView) {
                        option.scrollIntoView({ block: 'nearest' });
                    }
                });
            },

            buildIngredientResults(recipe) {
                var query = recipe.typing ? normalizeText(recipe.query) : '';
                var list = [];

                if (query === '') {
                    list = this.ingredients.slice();
                } else {
                    this.ingredients.forEach(function (item) {
                        if (item._search.indexOf(query) !== -1) list.push(item);
                    });

                    // Ưu tiên nguyên liệu bắt đầu bằng từ khoá, sau đó theo tên A→Z.
                    list.sort(function (a, b) {
                        var aStart = a._search.indexOf(query) === 0 ? 0 : 1;
                        var bStart = b._search.indexOf(query) === 0 ? 0 : 1;

                        if (aStart !== bStart) return aStart - bStart;

                        return a.name.localeCompare(b.name, 'vi');
                    });
                }

                recipe.resultTotal = list.length;
                recipe.results = list.slice(0, RESULT_LIMIT);

                // Mở danh sách khi đã có lựa chọn: đặt sẵn highlight vào dòng đang chọn.
                recipe.highlight = 0;

                if (!recipe.typing && recipe.ingredient_id) {
                    var selectedId = Number(recipe.ingredient_id);
                    var selectedIndex = recipe.results.findIndex(function (item) {
                        return Number(item.id) === selectedId;
                    });

                    if (selectedIndex > -1) recipe.highlight = selectedIndex;
                }
            },

            onIngredientSearch(recipe, event) {
                recipe.query = event && event.target ? event.target.value : recipe.query;
                recipe.typing = true;
                recipe.pickerOpen = true;

                this.buildIngredientResults(recipe);
            },

            clearIngredient(recipe, element) {
                recipe.query = '';
                recipe.typing = true;
                recipe.ingredient_id = 0;
                recipe.unit_id = 0;
                recipe.pickerOpen = true;
                this.buildIngredientResults(recipe);

                // Giữ focus trong ô tìm kiếm để người dùng gõ tiếp ngay.
                if (element && element.closest) {
                    var input = element.closest('.pd-ingredient').querySelector('.pd-ingredient__input');
                    if (input) input.focus();
                }
            },

            closeIngredient(recipe) {
                recipe.pickerOpen = false;
                recipe.typing = false;
                recipe.query = ingredientLabel(recipe.ingredient_id);
                recipe.results = [];
                recipe.resultTotal = 0;
            },

            chooseIngredient(recipe, item) {
                if (!item) return;

                recipe.ingredient_id = Number(item.id);
                recipe.query = item.name + (item.code ? ' (' + item.code + ')' : '');
                recipe.typing = false;
                recipe.pickerOpen = false;
                recipe.highlight = 0;
                recipe.results = [];
                recipe.resultTotal = 0;

                this.onIngredientChange(recipe);
            },

            chooseHighlightedIngredient(recipe) {
                if (!recipe.pickerOpen) {
                    this.openIngredient(recipe);
                    return;
                }

                var item = recipe.results[recipe.highlight] || recipe.results[0];

                if (item) {
                    this.chooseIngredient(recipe, item);
                }
            },

            moveIngredientHighlight(recipe, delta, element) {
                if (!recipe.pickerOpen) {
                    this.openIngredient(recipe);
                    return;
                }

                if (!recipe.results.length) return;

                var total = recipe.results.length;
                recipe.highlight = (Number(recipe.highlight) + delta + total) % total;

                var index = recipe.highlight;

                this.$nextTick(function () {
                    var wrap = element && element.closest ? element.closest('.pd-ingredient') : null;
                    var option = wrap ? wrap.querySelectorAll('.pd-ingredient__option')[index] : null;

                    if (option && option.scrollIntoView) {
                        option.scrollIntoView({ block: 'nearest' });
                    }
                });
            },

            ingredient(id) {
                return ingredientMap[Number(id)] || null;
            },

            unitsFor(id) {
                var ingredient = this.ingredient(id);
                return ingredient ? ingredient.units : [];
            },

            isUnitAllowed(ingredientId, unitId) {
                return this.unitsFor(ingredientId).some(function (unit) {
                    return Number(unit.id) === Number(unitId);
                });
            },

            unitSymbol(ingredientId, unitId) {
                var ingredient = this.ingredient(ingredientId);
                if (!ingredient) return '';

                var unit = (ingredient.units || []).find(function (item) {
                    return Number(item.id) === Number(unitId);
                });

                return unit ? unit.symbol : '';
            },

            baseUnitLabel(ingredientId) {
                var ingredient = this.ingredient(ingredientId);
                return ingredient ? ingredient.unit_symbol : '';
            },

            baseQuantity(recipe) {
                var ingredient = this.ingredient(recipe.ingredient_id);
                if (!ingredient) return 0;

                var factor = 1;

                if (Number(recipe.unit_id) !== Number(ingredient.unit_id)) {
                    var unit = (ingredient.units || []).find(function (item) {
                        return Number(item.id) === Number(recipe.unit_id);
                    });
                    factor = unit ? Number(unit.factor) || 1 : 1;
                }

                return (Number(recipe.quantity) || 0) * factor;
            },

            baseQuantityText(recipe) {
                var quantity = this.baseQuantity(recipe);
                if (!quantity) return '—';

                return new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 4 }).format(quantity);
            },

            recipeCost(variant) {
                var self = this;

                return (variant.recipes || []).reduce(function (total, recipe) {
                    var ingredient = self.ingredient(recipe.ingredient_id);
                    if (!ingredient) return total;

                    return total + self.baseQuantity(recipe) * (Number(ingredient.price) || 0);
                }, 0);
            },

            onIngredientChange(recipe) {
                var units = this.unitsFor(recipe.ingredient_id);
                var exists = units.some(function (unit) {
                    return Number(unit.id) === Number(recipe.unit_id);
                });

                if (!exists) {
                    recipe.unit_id = units.length ? Number(units[0].id) : 0;
                }
            },

            addRecipe(variantIndex) {
                var variant = this.variants[variantIndex];
                if (!variant) return;

                variant.recipes.push(makeRecipe({}));
            },

            removeRecipe(variantIndex, recipeIndex) {
                var variant = this.variants[variantIndex];
                if (!variant) return;

                variant.recipes.splice(recipeIndex, 1);
            },

            /* ------------------------------------------------- Xem trước */

            get typeOption() {
                return this.typeOptions[this.type] || null;
            },

            get typeIcon() {
                return this.typeOption ? this.typeOption.icon : 'bi-question-circle';
            },

            get typeShortLabel() {
                if (this.type === 'recipe') return 'Pha chế';
                if (this.type === 'direct') return 'Bán trực tiếp';
                if (this.type === 'none') return 'Không quản kho';
                return '—';
            },

            get categoryName() {
                var select = document.getElementById('pdCategory');
                if (!select) return '';

                var option = select.querySelector('option[value="' + Number(this.product_category_id) + '"]');

                return option ? option.textContent.trim() : '';
            },

            get activePrices() {
                return this.variants
                    .filter(function (variant) { return variant.is_active; })
                    .map(function (variant) { return Number(variant.price) || 0; });
            },

            get priceLabel() {
                var prices = this.activePrices;

                if (prices.length === 0) return '—';

                var min = Math.min.apply(null, prices);
                var max = Math.max.apply(null, prices);

                return min === max ? this.money(min) : this.money(min) + ' – ' + this.money(max);
            },

            get minCost() {
                if (this.type !== 'recipe') return 0;

                var self = this;
                var costs = this.variants.map(function (variant) { return self.recipeCost(variant); });

                return costs.length ? Math.min.apply(null, costs) : 0;
            },

            get margin() {
                if (this.type !== 'recipe') return 0;

                var prices = this.activePrices;
                var min = prices.length ? Math.min.apply(null, prices) : 0;

                return Math.max(0, min - this.minCost);
            },

            get warnings() {
                var warnings = [];
                var self = this;

                if (!this.name.trim()) warnings.push('Chưa nhập tên sản phẩm.');
                if (!Number(this.product_category_id)) warnings.push('Chưa chọn danh mục món.');

                var names = {};

                this.variants.forEach(function (variant, index) {
                    var label = variant.name.trim();

                    if (!label) {
                        warnings.push('Biến thể #' + (index + 1) + ' chưa nhập tên.');
                    } else {
                        var key = label.toLowerCase();
                        if (names[key]) warnings.push('Tên biến thể "' + label + '" bị trùng.');
                        names[key] = true;
                    }

                    if (Number(variant.price) < 0) {
                        warnings.push('Giá bán của "' + (label || 'biến thể #' + (index + 1)) + '" không hợp lệ.');
                    }

                    if (self.type === 'recipe') {
                        if (variant.recipes.length === 0) {
                            warnings.push('Biến thể "' + (label || '#' + (index + 1)) + '" chưa có nguyên liệu.');
                        }

                        var usedIngredientIds = {};

                        variant.recipes.forEach(function (recipe) {
                            var ingredient = self.ingredient(recipe.ingredient_id);

                            if (!recipe.ingredient_id || !ingredient) {
                                warnings.push('Có dòng công thức của "' + (label || '#' + (index + 1)) + '" chưa chọn nguyên liệu.');
                                return;
                            }

                            if (usedIngredientIds[recipe.ingredient_id]) {
                                warnings.push('Nguyên liệu "' + ingredient.name + '" bị lặp trong "' + (label || '#' + (index + 1)) + '".');
                            }

                            usedIngredientIds[recipe.ingredient_id] = true;

                            if (!recipe.unit_id) {
                                warnings.push('Có dòng công thức của "' + (label || '#' + (index + 1)) + '" chưa chọn đơn vị.');
                            } else if (!(Number(recipe.quantity) > 0)) {
                                warnings.push('Định lượng của "' + ingredient.name + '" phải lớn hơn 0.');
                            }
                        });
                    }
                });

                return warnings;
            },

            /* ------------------------------------------------- Định dạng */

            money(value) {
                var number = Number(value) || 0;

                return new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 0 }).format(number) + 'đ';
            },
        };
    };
</script>
@endpush
