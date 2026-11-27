@extends('layouts.pos')

@section('title', $promotion->exists ? 'Sửa khuyến mãi '.$promotion->code : 'Tạo khuyến mãi')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/promotion.css') }}?v={{ filemtime(public_path('assets/css/promotion.css')) }}">
@endpush

@php
    $isEdit = $promotion->exists;
    $initial = [
        'code' => old('code', $promotion->code),
        'name' => old('name', $promotion->name),
        'type' => old('type', $promotion->type ?: 'voucher_percent'),
        'applies_to' => old('applies_to', $promotion->applies_to ?: 'all'),
        'status' => old('status', $promotion->status ?: 'draft'),
        'description' => old('description', $promotion->description),
        'notes' => old('notes', $promotion->notes),
        'discount_percent' => old('discount_percent', $promotion->discount_percent !== null ? (float) $promotion->discount_percent : ''),
        'max_discount_amount' => old('max_discount_amount', $promotion->max_discount_amount !== null ? (float) $promotion->max_discount_amount : ''),
        'min_order_amount' => old('min_order_amount', (float) $promotion->min_order_amount),
        'combo_price' => old('combo_price', $promotion->combo_price !== null ? (float) $promotion->combo_price : ''),
        'happy_start_time' => old('happy_start_time', $promotion->happy_start_time),
        'happy_end_time' => old('happy_end_time', $promotion->happy_end_time),
        'weekdays' => array_values(array_map('intval', (array) old('weekdays', $weekdays))),
        'starts_at' => old('starts_at', $promotion->starts_at?->format('Y-m-d')),
        'ends_at' => old('ends_at', $promotion->ends_at?->format('Y-m-d')),
        'usage_limit' => old('usage_limit', $promotion->usage_limit),
        'per_customer_limit' => old('per_customer_limit', $promotion->per_customer_limit),
        'priority' => old('priority', (int) $promotion->priority),
        'used_count' => (int) $promotion->used_count,
        'items' => array_values(array_map(fn ($item) => [
            'product_id' => (int) ($item['product_id'] ?? 0),
            'quantity' => (int) ($item['quantity'] ?? 1),
        ], (array) old('items', $items))),
        'products' => $products,
        'types' => [
            ['key' => 'voucher_percent', 'label' => 'Voucher giảm %', 'icon' => 'bi-percent', 'tone' => 'violet', 'hint' => 'Giảm theo % hóa đơn'],
            ['key' => 'combo', 'label' => 'Combo tiết kiệm', 'icon' => 'bi-box-seam', 'tone' => 'green', 'hint' => 'Nhóm món, giá trọn gói'],
            ['key' => 'happy_hour', 'label' => 'Happy hour', 'icon' => 'bi-clock-history', 'tone' => 'amber', 'hint' => 'Giảm theo khung giờ'],
        ],
    ];
@endphp

@section('content')
<div class="pos-page pm-page pm-form-page" x-data="promotionForm(@js($initial))" x-cloak>
    <a class="pm-back" href="{{ route('admin.promotions.index') }}">
        <i class="bi bi-arrow-left"></i> Danh sách khuyến mãi
    </a>

    <div class="pos-page__head pm-form-head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-ticket-perforated"></i></span>
                {{ $isEdit ? 'Chỉnh sửa chương trình' : 'Tạo chương trình khuyến mãi' }}
            </h1>
            <p class="pos-subtitle">
                @if ($isEdit)
                    Mã <strong>{{ $promotion->code }}</strong> · đã dùng {{ number_format($promotion->used_count, 0, ',', '.') }} lượt
                @else
                    Điền thông tin ưu đãi, điều kiện áp dụng và thời gian chạy. Chương trình mới mặc định ở trạng thái nháp.
                @endif
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="pm-state pm-state--{{ $promotion->state_tone }}" x-show="{{ $isEdit ? 'true' : 'false' }}">
                <i class="bi {{ $promotion->state_icon }}"></i> {{ $promotion->state_label }}
            </span>
            <a class="btn btn-soft" href="{{ route('admin.promotions.index') }}">Hủy</a>
            <button class="btn btn-brand" type="submit" form="pmForm">
                <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo chương trình' }}
            </button>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger pm-flash" role="alert">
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

    <form id="pmForm" method="POST"
          action="{{ $isEdit ? route('admin.promotions.update', $promotion) : route('admin.promotions.store') }}">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <div class="pm-form-grid">
            <div class="pm-form-main">
                {{-- Thông tin chung --}}
                <section class="pm-section">
                    <header class="pm-section__head">
                        <span class="pm-section__step"><i class="bi bi-card-text"></i></span>
                        <div>
                            <h2 class="pm-section__title">Thông tin chương trình</h2>
                            <p class="pm-section__sub">Mã và tên hiển thị trên màn hình bán hàng, hóa đơn.</p>
                        </div>
                    </header>

                    <div class="pm-field-grid">
                        <div class="pm-field pm-field--code">
                            <label class="pm-label" for="pmCode">Mã chương trình <span class="pm-req">*</span></label>
                            <input id="pmCode" type="text" name="code" x-model="code"
                                   class="form-control pm-input-code @error('code') is-invalid @enderror"
                                   maxlength="50" placeholder="KM005" autocomplete="off" style="text-transform:uppercase">
                            @error('code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            <div class="pm-help">Chỉ gồm chữ in hoa, số và . _ -</div>
                        </div>

                        <div class="pm-field pm-field--grow">
                            <label class="pm-label" for="pmName">Tên chương trình <span class="pm-req">*</span></label>
                            <input id="pmName" type="text" name="name" x-model="name"
                                   class="form-control @error('name') is-invalid @enderror"
                                   maxlength="150" placeholder="VD: Giảm 10% hóa đơn cuối tuần">
                            @error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="pm-field">
                        <span class="pm-label">Hình thức khuyến mãi <span class="pm-req">*</span></span>
                        <div class="pm-type-picker">
                            <template x-for="option in types" :key="option.key">
                                <label class="pm-type-option" :class="['pm-type-option--' + option.tone, option.key === type ? 'is-selected' : '']">
                                    <input type="radio" name="type" :value="option.key" x-model="type" class="visually-hidden">
                                    <span class="pm-type-option__icon"><i class="bi" :class="option.icon"></i></span>
                                    <span class="pm-type-option__body">
                                        <span class="pm-type-option__label" x-text="option.label"></span>
                                        <span class="pm-type-option__hint" x-text="option.hint"></span>
                                    </span>
                                    <span class="pm-type-option__check"><i class="bi bi-check-lg"></i></span>
                                </label>
                            </template>
                        </div>
                        @error('type')<div class="pm-error">{{ $message }}</div>@enderror
                    </div>

                    <div class="pm-field">
                        <label class="pm-label" for="pmDescription">Mô tả ngắn</label>
                        <textarea id="pmDescription" name="description" x-model="description" rows="2"
                                  class="form-control @error('description') is-invalid @enderror"
                                  maxlength="1000" placeholder="Mô tả điều kiện, đối tượng áp dụng…"></textarea>
                        <div class="pm-help"><span x-text="(description || '').length"></span>/1000 ký tự</div>
                        @error('description')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>

                    <div class="pm-field-grid">
                        <div class="pm-field">
                            <label class="pm-label" for="pmAppliesTo">Phạm vi áp dụng</label>
                            <select id="pmAppliesTo" name="applies_to" x-model="applies_to" class="form-select">
                                <option value="all">Toàn menu</option>
                                <option value="product">Theo món chỉ định</option>
                            </select>
                        </div>

                        <div class="pm-field">
                            <label class="pm-label" for="pmStatus">Trạng thái</label>
                            <select id="pmStatus" name="status" x-model="status" class="form-select">
                                <option value="draft">Nháp – chưa phát hành</option>
                                <option value="active">Kích hoạt – chạy ngay</option>
                                <option value="paused">Tạm dừng</option>
                            </select>
                        </div>

                        <div class="pm-field">
                            <label class="pm-label" for="pmPriority">Độ ưu tiên</label>
                            <input id="pmPriority" type="number" name="priority" x-model.number="priority"
                                   class="form-control" min="0" max="999" step="1">
                            <div class="pm-help">Số lớn xếp trước khi cùng điều kiện</div>
                            @error('priority')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </section>

                {{-- Giá trị ưu đãi --}}
                <section class="pm-section">
                    <header class="pm-section__head">
                        <span class="pm-section__step"><i class="bi bi-percent"></i></span>
                        <div>
                            <h2 class="pm-section__title">Giá trị ưu đãi</h2>
                            <p class="pm-section__sub">Mức giảm và điều kiện tối thiểu để áp dụng.</p>
                        </div>
                    </header>

                    {{-- Voucher / Happy hour --}}
                    <div class="pm-field-grid" x-show="type !== 'combo'" x-cloak>
                        <div class="pm-field">
                            <label class="pm-label" for="pmPercent">Mức giảm <span class="pm-req">*</span></label>
                            <div class="input-group">
                                <input id="pmPercent" type="number" name="discount_percent" x-model.number="discount_percent"
                                       class="form-control @error('discount_percent') is-invalid @enderror"
                                       min="0" max="100" step="0.5" placeholder="10">
                                <span class="input-group-text">%</span>
                            </div>
                            @error('discount_percent')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="pm-field">
                            <label class="pm-label" for="pmMaxDiscount">Giảm tối đa</label>
                            <div class="input-group">
                                <input id="pmMaxDiscount" type="number" name="max_discount_amount" x-model.number="max_discount_amount"
                                       class="form-control @error('max_discount_amount') is-invalid @enderror"
                                       min="0" step="1000" placeholder="50000">
                                <span class="input-group-text">đ</span>
                            </div>
                            <div class="pm-help">Bỏ trống nếu không giới hạn mức giảm</div>
                            @error('max_discount_amount')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    {{-- Combo --}}
                    <div class="pm-field-grid" x-show="type === 'combo'" x-cloak>
                        <div class="pm-field">
                            <label class="pm-label" for="pmComboPrice">Giá combo trọn gói <span class="pm-req">*</span></label>
                            <div class="input-group">
                                <input id="pmComboPrice" type="number" name="combo_price" x-model.number="combo_price"
                                       class="form-control @error('combo_price') is-invalid @enderror"
                                       min="0" step="1000" placeholder="45000">
                                <span class="input-group-text">đ</span>
                            </div>
                            @error('combo_price')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="pm-field-grid pm-field-grid--2">
                        <div class="pm-field">
                            <label class="pm-label" for="pmMinOrder">Đơn tối thiểu</label>
                            <div class="input-group">
                                <input id="pmMinOrder" type="number" name="min_order_amount" x-model.number="min_order_amount"
                                       class="form-control @error('min_order_amount') is-invalid @enderror"
                                       min="0" step="1000" placeholder="0">
                                <span class="input-group-text">đ</span>
                            </div>
                            <div class="pm-help">0 = không yêu cầu giá trị tối thiểu</div>
                            @error('min_order_amount')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="pm-field">
                            <label class="pm-label">Xem trước ưu đãi</label>
                            <div class="pm-inline-preview">
                                <strong x-text="headline"></strong>
                                <span x-text="conditionLines.join(' · ')"></span>
                            </div>
                        </div>
                    </div>

                    {{-- Happy hour --}}
                    <div x-show="type === 'happy_hour'" x-cloak>
                        <div class="pm-field-grid">
                            <div class="pm-field">
                                <label class="pm-label" for="pmHappyStart">Bắt đầu <span class="pm-req">*</span></label>
                                <input id="pmHappyStart" type="time" name="happy_start_time" x-model="happy_start_time"
                                       class="form-control @error('happy_start_time') is-invalid @enderror">
                                @error('happy_start_time')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                            <div class="pm-field">
                                <label class="pm-label" for="pmHappyEnd">Kết thúc <span class="pm-req">*</span></label>
                                <input id="pmHappyEnd" type="time" name="happy_end_time" x-model="happy_end_time"
                                       class="form-control @error('happy_end_time') is-invalid @enderror">
                                @error('happy_end_time')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                        </div>

                        <div class="pm-field">
                            <span class="pm-label">Ngày áp dụng <span class="pm-req">*</span></span>
                            <div class="pm-weekdays">
                                @foreach ([1 => 'T2', 2 => 'T3', 3 => 'T4', 4 => 'T5', 5 => 'T6', 6 => 'T7', 7 => 'CN'] as $value => $label)
                                    <label class="pm-weekday">
                                        <input type="checkbox" name="weekdays[]" value="{{ $value }}" x-model.number="weekdays">
                                        <span>{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @error('weekdays')<div class="pm-error">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </section>

                {{-- Danh sách món --}}
                <section class="pm-section" x-show="type === 'combo' || applies_to === 'product'" x-cloak>
                    <header class="pm-section__head">
                        <span class="pm-section__step"><i class="bi bi-basket"></i></span>
                        <div>
                            <h2 class="pm-section__title">Món áp dụng</h2>
                            <p class="pm-section__sub">Chọn món và số lượng cho combo / khuyến mãi theo món.</p>
                        </div>
                    </header>

                    @error('items')<div class="pm-error mb-2">{{ $message }}</div>@enderror

                    <div class="pm-items">
                        <div class="pm-items__picked">
                            <template x-for="(item, index) in selectedItems" :key="item.product_id">
                                <div class="pm-picked">
                                    <div class="pm-picked__body">
                                        <span class="pm-picked__name" x-text="item.name"></span>
                                        <span class="pm-picked__meta">
                                            <span x-text="item.code"></span>
                                            <template x-if="item.category"><span x-text="' · ' + item.category"></span></template>
                                        </span>
                                    </div>
                                    <div class="pm-stepper">
                                        <button type="button" @click="setQuantity(index, -1)" aria-label="Giảm số lượng">−</button>
                                        <span x-text="item.quantity"></span>
                                        <button type="button" @click="setQuantity(index, 1)" aria-label="Tăng số lượng">+</button>
                                    </div>
                                    <button type="button" class="pm-picked__remove" @click="removeItem(index)" title="Bỏ món">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                    <input type="hidden" :name="'items[' + index + '][product_id]'" :value="item.product_id">
                                    <input type="hidden" :name="'items[' + index + '][quantity]'" :value="item.quantity">
                                </div>
                            </template>

                            <div class="pm-items__empty" x-show="items.length === 0">
                                <i class="bi bi-basket"></i>
                                <span>Chưa chọn món nào. Tìm và thêm món ở danh sách bên cạnh.</span>
                            </div>
                        </div>

                        <div class="pm-items__picker">
                            <div class="pm-search pm-search--sm">
                                <i class="bi bi-search" aria-hidden="true"></i>
                                <input type="search" x-model="productSearch" class="form-control" placeholder="Tìm món theo tên hoặc mã…">
                            </div>
                            <div class="pm-product-list">
                                <template x-for="product in filteredProducts" :key="product.id">
                                    <button type="button" class="pm-product" @click="addProduct(product.id)" :disabled="hasProduct(product.id)">
                                        <span class="pm-product__body">
                                            <span class="pm-product__name" x-text="product.name"></span>
                                            <span class="pm-product__meta">
                                                <span x-text="product.code"></span>
                                                <template x-if="product.category"><span x-text="' · ' + product.category"></span></template>
                                            </span>
                                        </span>
                                        <span class="pm-product__add">
                                            <i class="bi" :class="hasProduct(product.id) ? 'bi-check2' : 'bi-plus-lg'"></i>
                                        </span>
                                    </button>
                                </template>
                                <div class="pm-product-empty" x-show="filteredProducts.length === 0">
                                    Không tìm thấy món phù hợp.
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- Thời gian --}}
                <section class="pm-section">
                    <header class="pm-section__head">
                        <span class="pm-section__step"><i class="bi bi-calendar3"></i></span>
                        <div>
                            <h2 class="pm-section__title">Thời gian áp dụng</h2>
                            <p class="pm-section__sub">Bỏ trống để chương trình không giới hạn thời gian.</p>
                        </div>
                    </header>

                    <div class="pm-field-grid pm-field-grid--2">
                        <div class="pm-field">
                            <label class="pm-label" for="pmStart">Từ ngày</label>
                            <input id="pmStart" type="date" name="starts_at" x-model="starts_at"
                                   class="form-control @error('starts_at') is-invalid @enderror">
                            @error('starts_at')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                        <div class="pm-field">
                            <label class="pm-label" for="pmEnd">Đến ngày</label>
                            <input id="pmEnd" type="date" name="ends_at" x-model="ends_at"
                                   class="form-control @error('ends_at') is-invalid @enderror">
                            @error('ends_at')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="pm-presets">
                        <button type="button" class="pm-preset" @click="presetDates(7)">7 ngày tới</button>
                        <button type="button" class="pm-preset" @click="presetDates(30)">30 ngày tới</button>
                        <button type="button" class="pm-preset" @click="presetDates(90)">3 tháng</button>
                        <button type="button" class="pm-preset" @click="clearDates()">Không giới hạn</button>
                    </div>
                </section>

                {{-- Giới hạn --}}
                <section class="pm-section">
                    <header class="pm-section__head">
                        <span class="pm-section__step"><i class="bi bi-sliders"></i></span>
                        <div>
                            <h2 class="pm-section__title">Giới hạn & ghi chú</h2>
                            <p class="pm-section__sub">Kiểm soát số lượt dùng và ghi chú nội bộ cho nhân viên.</p>
                        </div>
                    </header>

                    <div class="pm-field-grid">
                        <div class="pm-field">
                            <label class="pm-label" for="pmUsageLimit">Tổng lượt dùng</label>
                            <input id="pmUsageLimit" type="number" name="usage_limit" x-model.number="usage_limit"
                                   class="form-control @error('usage_limit') is-invalid @enderror"
                                   min="1" step="1" placeholder="Không giới hạn">
                            <div class="pm-help">
                                @if ($isEdit)
                                    Đã dùng {{ number_format($promotion->used_count, 0, ',', '.') }} lượt
                                @else
                                    Bỏ trống = không giới hạn
                                @endif
                            </div>
                            @error('usage_limit')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="pm-field">
                            <label class="pm-label" for="pmPerCustomer">Lượt / khách</label>
                            <input id="pmPerCustomer" type="number" name="per_customer_limit" x-model.number="per_customer_limit"
                                   class="form-control @error('per_customer_limit') is-invalid @enderror"
                                   min="1" step="1" placeholder="Không giới hạn">
                            @error('per_customer_limit')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="pm-field">
                        <label class="pm-label" for="pmNotes">Ghi chú nội bộ</label>
                        <textarea id="pmNotes" name="notes" x-model="notes" rows="2"
                                  class="form-control @error('notes') is-invalid @enderror"
                                  maxlength="1000" placeholder="VD: Chỉ áp dụng tại quầy, không cộng dồn voucher khác…"></textarea>
                        @error('notes')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                </section>
            </div>

            <aside class="pm-form-aside">
                <div class="pm-preview">
                    <div class="pm-preview__head">
                        <span class="pm-preview__label"><i class="bi bi-eye me-1"></i> Xem trước</span>
                        <span class="pm-state" :class="'pm-state--' + stateTone" x-text="stateLabel"></span>
                    </div>

                    <div class="pm-preview__body">
                        <div class="pm-program__meta">
                            <span class="pm-code" x-text="code || 'KM000'"></span>
                            <span class="pm-dot">•</span>
                            <span class="pm-priority" x-text="'Ưu tiên ' + (priority || 0)"></span>
                        </div>
                        <div class="pm-preview__name" x-text="name || 'Tên chương trình'"></div>
                        <div class="pm-preview__desc" x-text="description || 'Mô tả ngắn cho chương trình.'"></div>

                        <div class="pm-preview__type">
                            <span class="pm-type" :class="'pm-type--' + typeTone">
                                <i class="bi" :class="typeIcon"></i> <span x-text="typeLabel"></span>
                            </span>
                        </div>

                        <div class="pm-preview__value" :class="{ 'is-empty': !hasDiscount }" x-text="headline"></div>
                        <div class="pm-preview__conditions">
                            <template x-for="line in conditionLines" :key="line">
                                <span x-text="line"></span>
                            </template>
                        </div>

                        <div class="pm-preview__rows">
                            <div class="pm-preview__row">
                                <span>Thời gian</span>
                                <strong x-text="scheduleLabel"></strong>
                            </div>
                            <div class="pm-preview__row" x-show="type === 'happy_hour'">
                                <span>Khung giờ</span>
                                <strong x-text="(happy_start_time || '--:--') + ' – ' + (happy_end_time || '--:--')"></strong>
                            </div>
                            <div class="pm-preview__row" x-show="type === 'happy_hour'">
                                <span>Ngày</span>
                                <strong x-text="weekdayLabel || 'Chưa chọn'"></strong>
                            </div>
                            <div class="pm-preview__row">
                                <span>Lượt dùng</span>
                                <strong x-text="usageLabel"></strong>
                            </div>
                            <div class="pm-preview__row">
                                <span>Phạm vi</span>
                                <strong x-text="applies_to === 'product' ? 'Theo món chỉ định' : 'Toàn menu'"></strong>
                            </div>
                        </div>

                        <div class="pm-preview__bar" x-show="usage_limit">
                            <span :style="'width: ' + usagePercent + '%'"></span>
                        </div>
                    </div>
                </div>

                <div class="pm-tips">
                    <h3><i class="bi bi-lightbulb me-1"></i> Gợi ý</h3>
                    <ul>
                        <li>Đặt <strong>ưu tiên</strong> cao cho chương trình cần hiển thị trước.</li>
                        <li>Voucher nên có <strong>mức giảm tối đa</strong> để kiểm soát chi phí.</li>
                        <li>Happy hour cần chọn <strong>khung giờ</strong> và <strong>ngày áp dụng</strong>.</li>
                        <li>Chương trình nháp sẽ không hiển thị cho nhân viên bán hàng.</li>
                    </ul>
                </div>

                @if ($isEdit)
                    <div class="pm-danger">
                        <h3><i class="bi bi-exclamation-triangle me-1"></i> Vùng nguy hiểm</h3>
                        <p>Xóa chương trình sẽ gỡ toàn bộ món đi kèm. Hành động không thể hoàn tác.</p>
                        <button type="button" class="btn btn-outline-danger btn-sm"
                                data-bs-toggle="modal" data-bs-target="#pmDeleteModal">
                            <i class="bi bi-trash3 me-1"></i> Xóa chương trình
                        </button>
                    </div>
                @endif
            </aside>
        </div>

        <div class="pm-save-bar">
            <div class="pm-save-bar__info">
                <i class="bi bi-info-circle"></i>
                <span x-text="status === 'active' ? 'Chương trình sẽ chạy ngay khi lưu (nếu trong thời gian áp dụng).' : (status === 'draft' ? 'Chương trình được lưu ở trạng thái nháp.' : 'Chương trình đang tạm dừng.')"></span>
            </div>
            <div class="d-flex gap-2">
                <a class="btn btn-soft" href="{{ route('admin.promotions.index') }}">Hủy</a>
                <button class="btn btn-brand" type="submit">
                    <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo chương trình' }}
                </button>
            </div>
        </div>
    </form>
</div>

@if ($isEdit)
    <div class="modal fade" id="pmDeleteModal" tabindex="-1" aria-labelledby="pmDeleteTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content pm-modal">
                <div class="modal-body">
                    <div class="pm-confirm__icon"><i class="bi bi-trash3"></i></div>
                    <h2 class="pm-confirm__title" id="pmDeleteTitle">Xóa chương trình khuyến mãi?</h2>
                    <p class="pm-confirm__text">
                        <strong>{{ $promotion->code }} · {{ $promotion->name }}</strong> sẽ bị xóa vĩnh viễn.
                        Lịch sử đơn hàng đã áp dụng vẫn được giữ nguyên.
                    </p>
                    <form method="POST" action="{{ route('admin.promotions.destroy', $promotion) }}">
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
@endif
@endsection

@push('scripts')
<script>
    window.promotionForm = function (initial) {
        return {
            code: initial.code || '',
            name: initial.name || '',
            type: initial.type || 'voucher_percent',
            applies_to: initial.applies_to || 'all',
            status: initial.status || 'draft',
            description: initial.description || '',
            notes: initial.notes || '',
            discount_percent: initial.discount_percent,
            max_discount_amount: initial.max_discount_amount,
            min_order_amount: initial.min_order_amount,
            combo_price: initial.combo_price,
            happy_start_time: initial.happy_start_time || '',
            happy_end_time: initial.happy_end_time || '',
            weekdays: (initial.weekdays || []).map(Number),
            starts_at: initial.starts_at || '',
            ends_at: initial.ends_at || '',
            usage_limit: initial.usage_limit,
            per_customer_limit: initial.per_customer_limit,
            priority: initial.priority || 0,
            used_count: initial.used_count || 0,
            items: (initial.items || []).filter(i => i.product_id > 0).map(i => ({
                product_id: Number(i.product_id),
                quantity: Number(i.quantity) || 1,
            })),
            products: initial.products || [],
            types: initial.types || [],
            productSearch: '',

            /* ---------------------------------------------------- Helpers */
            money(value) {
                const number = Number(value);
                if (!value && value !== 0) return '—';
                return new Intl.NumberFormat('vi-VN').format(number) + 'đ';
            },
            percent(value) {
                if (value === '' || value === null || value === undefined) return '—';
                const number = Number(value);
                const fixed = Number.isInteger(number) ? number.toString() : number.toFixed(1).replace('.', ',');
                return fixed + '%';
            },
            productById(id) {
                return this.products.find(p => p.id === Number(id));
            },
            hasProduct(id) {
                return this.items.some(i => i.product_id === Number(id));
            },
            addProduct(id) {
                if (this.hasProduct(id)) return;
                this.items.push({ product_id: Number(id), quantity: 1 });
            },
            removeItem(index) {
                this.items.splice(index, 1);
            },
            setQuantity(index, delta) {
                const item = this.items[index];
                if (!item) return;
                item.quantity = Math.max(1, Math.min(99, item.quantity + delta));
            },
            presetDates(days) {
                const today = new Date();
                const end = new Date(today.getTime() + days * 86400000);
                const iso = (d) => d.toISOString().slice(0, 10);
                this.starts_at = iso(today);
                this.ends_at = iso(end);
            },
            clearDates() {
                this.starts_at = '';
                this.ends_at = '';
            },

            /* ------------------------------------------------- Computed */
            get typeMeta() {
                return this.types.find(t => t.key === this.type) || { label: 'Khuyến mãi', icon: 'bi-tag', tone: 'slate' };
            },
            get typeLabel() {
                return this.typeMeta.label;
            },
            get typeIcon() {
                return this.typeMeta.icon;
            },
            get typeTone() {
                return this.typeMeta.tone;
            },
            get headline() {
                if (!this.hasDiscount) return 'Chưa đặt ưu đãi';
                if (this.type === 'combo') {
                    return this.combo_price ? 'Combo ' + this.money(this.combo_price) : 'Combo —';
                }
                return this.percent(this.discount_percent);
            },
            get hasDiscount() {
                if (this.type === 'combo') return Number(this.combo_price) > 0;
                return this.discount_percent !== '' && this.discount_percent !== null && Number(this.discount_percent) > 0;
            },
            get conditionLines() {
                const lines = [];

                if (this.type === 'combo') {
                    lines.push('Đơn tối thiểu: ' + (Number(this.min_order_amount) > 0 ? this.money(this.min_order_amount) : 'Không yêu cầu'));
                } else {
                    if (Number(this.max_discount_amount) > 0) {
                        lines.push('Giảm tối đa ' + this.money(this.max_discount_amount));
                    }
                    lines.push('Đơn tối thiểu: ' + (Number(this.min_order_amount) > 0 ? this.money(this.min_order_amount) : 'Không yêu cầu'));
                }

                if (Number(this.per_customer_limit) > 0) {
                    lines.push('Mỗi khách ' + this.per_customer_limit + ' lượt');
                }

                return lines;
            },
            get startsDisplay() {
                return this.starts_at ? this.starts_at.split('-').reverse().join('/') : 'Không giới hạn';
            },
            get endsDisplay() {
                return this.ends_at ? this.ends_at.split('-').reverse().join('/') : 'Không giới hạn';
            },
            get scheduleLabel() {
                if (!this.starts_at && !this.ends_at) return 'Không giới hạn';
                return this.startsDisplay + ' – ' + this.endsDisplay;
            },
            get weekdayLabel() {
                const labels = { 1: 'T2', 2: 'T3', 3: 'T4', 4: 'T5', 5: 'T6', 6: 'T7', 7: 'CN' };
                return this.weekdays.map(d => labels[d]).filter(Boolean).join(', ');
            },
            get usageLabel() {
                const used = new Intl.NumberFormat('vi-VN').format(this.used_count || 0);
                return this.usage_limit ? used + ' / ' + new Intl.NumberFormat('vi-VN').format(this.usage_limit) : used + ' / không giới hạn';
            },
            get usagePercent() {
                if (!this.usage_limit || this.usage_limit <= 0) return 0;
                return Math.min(100, Math.round((this.used_count || 0) / this.usage_limit * 100));
            },
            get stateKey() {
                if (this.status === 'draft') return 'draft';
                if (this.status === 'paused') return 'paused';

                const today = new Date();
                today.setHours(0, 0, 0, 0);

                if (this.starts_at) {
                    const start = new Date(this.starts_at + 'T00:00:00');
                    if (start > today) return 'upcoming';
                }

                if (this.ends_at) {
                    const end = new Date(this.ends_at + 'T23:59:59');
                    if (end < new Date()) return 'expired';
                }

                if (this.usage_limit && (this.used_count || 0) >= this.usage_limit) return 'exhausted';

                return 'running';
            },
            get stateLabel() {
                const labels = {
                    draft: 'Nháp',
                    running: 'Đang chạy',
                    upcoming: 'Sắp diễn ra',
                    paused: 'Tạm dừng',
                    expired: 'Đã kết thúc',
                    exhausted: 'Hết lượt',
                };
                return labels[this.stateKey] || 'Nháp';
            },
            get stateTone() {
                const tones = {
                    draft: 'slate',
                    running: 'green',
                    upcoming: 'blue',
                    paused: 'amber',
                    expired: 'slate',
                    exhausted: 'red',
                };
                return tones[this.stateKey] || 'slate';
            },
            get filteredProducts() {
                const keyword = this.productSearch.trim().toLowerCase();
                if (!keyword) return this.products;
                return this.products.filter(p =>
                    p.name.toLowerCase().includes(keyword) ||
                    (p.code || '').toLowerCase().includes(keyword) ||
                    (p.category || '').toLowerCase().includes(keyword)
                );
            },
            get selectedItems() {
                return this.items.map(item => {
                    const product = this.productById(item.product_id) || { name: 'Món #' + item.product_id, code: '', category: null };
                    return {
                        product_id: item.product_id,
                        quantity: item.quantity,
                        name: product.name,
                        code: product.code,
                        category: product.category,
                    };
                });
            },
        };
    };
</script>
@endpush
