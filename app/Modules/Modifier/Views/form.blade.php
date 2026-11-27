@extends('layouts.pos')

@section('title', $group->exists ? 'Sửa nhóm tùy chọn '.$group->name : 'Tạo nhóm tùy chọn')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/modifier.css') }}?v={{ filemtime(public_path('assets/css/modifier.css')) }}">
@endpush

@php
    $isEdit = $group->exists;

    $initial = [
        'name' => old('name', $group->name),
        'selection_type' => old('selection_type', $group->selection_type ?: 'single'),
        'min_select' => (int) old('min_select', $group->min_select),
        'max_select' => (int) old('max_select', $group->max_select),
        'sort_order' => (int) old('sort_order', $group->sort_order),
        'is_active' => (bool) old('is_active', $group->is_active),
        'modifiers' => array_values(array_map(fn ($row) => [
            'id' => $row['id'] ?? null,
            'name' => $row['name'] ?? '',
            'price' => (float) ($row['price'] ?? 0),
            'is_default' => (bool) ($row['is_default'] ?? false),
            'is_active' => array_key_exists('is_active', $row) ? (bool) $row['is_active'] : true,
        ], (array) old('modifiers', $items))),
    ];
@endphp

@section('content')
<div class="pos-page md-page md-form-page" x-data="modifierForm(@js($initial))" x-cloak>
    <a class="md-back" href="{{ route('admin.modifiers.index') }}">
        <i class="bi bi-arrow-left"></i> Danh sách nhóm tùy chọn
    </a>

    <div class="pos-page__head md-form-head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-sliders"></i></span>
                {{ $isEdit ? 'Chỉnh sửa nhóm tùy chọn' : 'Tạo nhóm tùy chọn mới' }}
            </h1>
            <p class="pos-subtitle">
                @if ($isEdit)
                    {{ $group->name }} · {{ $group->modifiers_count ?? $group->modifiers->count() }} tùy chọn · {{ $group->products_count ?? $group->products()->count() }} món đang dùng
                @else
                    Đặt tên nhóm, quy tắc chọn và các lựa chọn kèm giá. Nhóm mới mặc định đang hoạt động.
                @endif
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-soft" href="{{ route('admin.modifiers.index') }}">Hủy</a>
            <button class="btn btn-brand" type="submit" form="mdForm">
                <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo nhóm tùy chọn' }}
            </button>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger md-flash" role="alert">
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

    <form id="mdForm" method="POST"
          action="{{ $isEdit ? route('admin.modifiers.update', $group) : route('admin.modifiers.store') }}">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <div class="md-form-grid">
            <div class="md-form-main">
                <section class="md-section">
                    <header class="md-section__head">
                        <span class="md-section__step"><i class="bi bi-tag"></i></span>
                        <div>
                            <h2 class="md-section__title">Thông tin nhóm</h2>
                            <p class="md-section__sub">Tên nhóm hiển thị trên màn hình bán hàng và hóa đơn.</p>
                        </div>
                    </header>

                    <div class="md-field-grid">
                        <div class="md-field md-field--grow">
                            <label class="md-label" for="mdName">Tên nhóm <span class="md-req">*</span></label>
                            <input id="mdName" type="text" name="name" x-model="name"
                                   class="form-control @error('name') is-invalid @enderror"
                                   maxlength="100" placeholder="VD: Mức đường, Mức đá, Topping…" autocomplete="off">
                            @error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="md-field">
                            <label class="md-label" for="mdSort">Thứ tự hiển thị</label>
                            <input id="mdSort" type="number" name="sort_order" x-model.number="sort_order"
                                   class="form-control @error('sort_order') is-invalid @enderror"
                                   min="0" max="9999" step="1">
                            <div class="md-help">Số nhỏ hiện trước</div>
                            @error('sort_order')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="md-field">
                        <span class="md-label">Kiểu chọn <span class="md-req">*</span></span>
                        <div class="md-type-picker">
                            <label class="md-type-option" :class="{ 'is-selected': selection_type === 'single' }">
                                <input type="radio" name="selection_type" value="single" x-model="selection_type"
                                       @change="normalizeRule()" class="visually-hidden">
                                <span class="md-type-option__icon"><i class="bi bi-ui-radios"></i></span>
                                <span class="md-type-option__body">
                                    <span class="md-type-option__label">Chọn 1</span>
                                    <span class="md-type-option__hint">Mức đường, mức đá — khách chọn một lựa chọn.</span>
                                </span>
                                <span class="md-type-option__check"><i class="bi bi-check-lg"></i></span>
                            </label>

                            <label class="md-type-option" :class="{ 'is-selected': selection_type === 'multiple' }">
                                <input type="radio" name="selection_type" value="multiple" x-model="selection_type"
                                       @change="normalizeRule()" class="visually-hidden">
                                <span class="md-type-option__icon"><i class="bi bi-ui-checks"></i></span>
                                <span class="md-type-option__body">
                                    <span class="md-type-option__label">Chọn nhiều</span>
                                    <span class="md-type-option__hint">Topping — khách chọn nhiều lựa chọn cộng thêm.</span>
                                </span>
                                <span class="md-type-option__check"><i class="bi bi-check-lg"></i></span>
                            </label>
                        </div>
                    </div>

                    <div class="md-field-grid md-field-grid--3">
                        <div class="md-field">
                            <label class="md-label" for="mdMin">Chọn tối thiểu</label>
                            <input id="mdMin" type="number" name="min_select" x-model.number="min_select"
                                   class="form-control @error('min_select') is-invalid @enderror"
                                   min="0" max="20" step="1">
                            @error('min_select')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="md-field">
                            <label class="md-label" for="mdMax">Chọn tối đa</label>
                            <input id="mdMax" type="number" name="max_select" x-model.number="max_select"
                                   class="form-control @error('max_select') is-invalid @enderror"
                                   min="0" max="50" step="1" :disabled="selection_type === 'single'">
                            <div class="md-help">
                                <template x-if="selection_type === 'single'"><span>Nhóm chọn 1 luôn tối đa 1.</span></template>
                                <template x-if="selection_type === 'multiple'"><span>0 = không giới hạn.</span></template>
                            </div>
                            @error('max_select')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="md-field">
                            <span class="md-label">Trạng thái nhóm</span>
                            <label class="md-switch">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" name="is_active" value="1" x-model="is_active">
                                <span class="md-switch__track"><span class="md-switch__thumb"></span></span>
                                <span class="md-switch__text" x-text="is_active ? 'Đang hoạt động' : 'Tạm ẩn'"></span>
                            </label>
                            <div class="md-help">Nhóm tạm ẩn không hiện khi bán hàng.</div>
                        </div>
                    </div>
                </section>

                <section class="md-section">
                    <header class="md-section__head md-section__head--split">
                        <div class="d-flex align-items-start gap-3">
                            <span class="md-section__step"><i class="bi bi-list-ul"></i></span>
                            <div>
                                <h2 class="md-section__title">Danh sách tùy chọn</h2>
                                <p class="md-section__sub">Nhập tên và giá cộng thêm. Đánh dấu ngôi sao cho lựa chọn mặc định.</p>
                            </div>
                        </div>
                        <button type="button" class="btn btn-soft btn-sm" @click="addRow()">
                            <i class="bi bi-plus-lg me-1"></i> Thêm tùy chọn
                        </button>
                    </header>

                    @error('modifiers')<div class="md-error">{{ $message }}</div>@enderror

                    <div class="md-rows">
                        <div class="md-rows__head" aria-hidden="true">
                            <span>Tùy chọn</span>
                            <span>Giá cộng thêm</span>
                            <span class="text-center">Mặc định</span>
                            <span class="text-center">Bật</span>
                            <span></span>
                        </div>

                        <template x-for="(item, index) in modifiers" :key="item.uid">
                            <div class="md-row" :class="{ 'is-off': !item.is_active }">
                                <input type="hidden" :name="'modifiers[' + index + '][id]'" :value="item.id || ''">

                                <div class="md-row__name">
                                    <span class="md-row__order" x-text="index + 1"></span>
                                    <input type="text" class="form-control"
                                           :name="'modifiers[' + index + '][name]'"
                                           x-model="item.name" maxlength="100"
                                           placeholder="VD: Đường 50%, Trân châu…">
                                </div>

                                <div class="md-row__price">
                                    <div class="input-group">
                                        <input type="number" class="form-control"
                                               :name="'modifiers[' + index + '][price]'"
                                               x-model.number="item.price" min="0" step="500" placeholder="0">
                                        <span class="input-group-text">đ</span>
                                    </div>
                                </div>

                                <label class="md-row__check" title="Chọn sẵn khi mở món">
                                    <input type="checkbox" x-model="item.is_default">
                                    <i class="bi bi-star-fill"></i>
                                </label>

                                <label class="md-row__check" title="Hiện trên màn hình bán hàng">
                                    <input type="checkbox" x-model="item.is_active">
                                    <i class="bi bi-toggle-on"></i>
                                </label>

                                <input type="hidden" :name="'modifiers[' + index + '][is_default]'" :value="item.is_default ? 1 : 0">
                                <input type="hidden" :name="'modifiers[' + index + '][is_active]'" :value="item.is_active ? 1 : 0">

                                <div class="md-row__actions">
                                    <button type="button" class="md-icon-btn" @click="move(index, -1)"
                                            :disabled="index === 0" title="Đưa lên"><i class="bi bi-arrow-up"></i></button>
                                    <button type="button" class="md-icon-btn" @click="move(index, 1)"
                                            :disabled="index === modifiers.length - 1" title="Đưa xuống"><i class="bi bi-arrow-down"></i></button>
                                    <button type="button" class="md-icon-btn md-icon-btn--danger" @click="removeRow(index)"
                                            :disabled="modifiers.length === 1" title="Xóa tùy chọn"><i class="bi bi-trash3"></i></button>
                                </div>
                            </div>
                        </template>

                        <div class="md-rows__empty" x-show="modifiers.length === 0">
                            <i class="bi bi-inbox"></i>
                            <span>Chưa có tùy chọn nào. Bấm “Thêm tùy chọn” để bắt đầu.</span>
                        </div>
                    </div>

                    <div class="md-rows__foot">
                        <span><i class="bi bi-info-circle me-1"></i><span x-text="activeCount"></span> tùy chọn đang bật</span>
                        <span><i class="bi bi-star me-1"></i><span x-text="defaultCount"></span> mặc định</span>
                    </div>
                </section>
            </div>

            <aside class="md-form-aside">
                <div class="md-preview">
                    <div class="md-preview__head">
                        <span class="md-preview__label"><i class="bi bi-eye me-1"></i> Xem trước</span>
                        <span class="md-state" :class="ruleTone"><span x-text="ruleLabel"></span></span>
                    </div>

                    <div class="md-preview__body">
                        <div class="md-preview__name" x-text="name || 'Tên nhóm tùy chọn'"></div>
                        <div class="md-preview__meta">
                            <span class="md-badge" :class="selection_type === 'single' ? 'md-badge--single' : 'md-badge--multiple'">
                                <i class="bi" :class="selection_type === 'single' ? 'bi-ui-radios' : 'bi-ui-checks'"></i>
                                <span x-text="selection_type === 'single' ? 'Chọn 1' : 'Chọn nhiều'"></span>
                            </span>
                            <span class="md-preview__rule" x-text="ruleLabel"></span>
                        </div>

                        <ul class="md-preview__list">
                            <template x-for="item in visibleModifiers" :key="item.uid">
                                <li :class="{ 'is-off': !item.is_active }">
                                    <span class="md-preview__item-name">
                                        <i class="bi bi-star-fill md-list__star" x-show="item.is_default"></i>
                                        <span x-text="item.name || 'Tùy chọn chưa đặt tên'"></span>
                                    </span>
                                    <span class="md-preview__item-price" x-text="money(item.price)"></span>
                                </li>
                            </template>
                            <li class="md-preview__empty" x-show="visibleModifiers.length === 0">Chưa có tùy chọn đang bật.</li>
                        </ul>

                        <div class="md-preview__warn" x-show="warnings.length > 0">
                            <template x-for="warning in warnings" :key="warning">
                                <div><i class="bi bi-exclamation-triangle me-1"></i><span x-text="warning"></span></div>
                            </template>
                        </div>
                    </div>
                </div>

                <div class="md-tips">
                    <h3><i class="bi bi-lightbulb me-1"></i> Gợi ý</h3>
                    <ul>
                        <li>Nhóm <strong>chọn 1</strong> nên có một tùy chọn mặc định để nhân viên thao tác nhanh.</li>
                        <li>Giá để <strong>0đ</strong> nghĩa là miễn phí, vẫn hiện trên màn hình bán hàng.</li>
                        <li>Tùy chọn <strong>tắt</strong> sẽ bị ẩn nhưng không mất lịch sử đơn hàng.</li>
                        <li>Nhóm đang gán cho món không thể xóa — hãy tạm ẩn thay vì xóa.</li>
                    </ul>
                </div>

                @if ($isEdit)
                    <div class="md-danger">
                        <h3><i class="bi bi-exclamation-triangle me-1"></i> Vùng nguy hiểm</h3>
                        <p>Xóa nhóm sẽ gỡ toàn bộ tùy chọn đi kèm và không thể hoàn tác.</p>
                        @if (($group->products_count ?? $group->products()->count()) > 0)
                            <div class="md-danger__note">
                                <i class="bi bi-lock me-1"></i>
                                Nhóm đang được gán cho {{ $group->products_count ?? $group->products()->count() }} món nên không thể xóa.
                            </div>
                        @else
                            <button type="button" class="btn btn-outline-danger btn-sm"
                                    data-bs-toggle="modal" data-bs-target="#mdFormDeleteModal">
                                <i class="bi bi-trash3 me-1"></i> Xóa nhóm tùy chọn
                            </button>
                        @endif
                    </div>
                @endif
            </aside>
        </div>

        <div class="md-save-bar">
            <div class="md-save-bar__info">
                <i class="bi bi-info-circle"></i>
                <span x-text="is_active ? 'Nhóm sẽ hiển thị trên màn hình bán hàng ngay khi lưu.' : 'Nhóm đang tạm ẩn, không hiện khi bán hàng.'"></span>
            </div>
            <div class="d-flex gap-2">
                <a class="btn btn-soft" href="{{ route('admin.modifiers.index') }}">Hủy</a>
                <button class="btn btn-brand" type="submit">
                    <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo nhóm tùy chọn' }}
                </button>
            </div>
        </div>
    </form>
</div>

@if ($isEdit && ($group->products_count ?? $group->products()->count()) === 0)
    <div class="modal fade" id="mdFormDeleteModal" tabindex="-1" aria-labelledby="mdFormDeleteTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content md-modal">
                <div class="modal-body">
                    <div class="md-confirm__icon"><i class="bi bi-trash3"></i></div>
                    <h2 class="md-confirm__title" id="mdFormDeleteTitle">Xóa nhóm tùy chọn?</h2>
                    <p class="md-confirm__text">
                        <strong>{{ $group->name }}</strong> và toàn bộ tùy chọn đi kèm sẽ bị xóa vĩnh viễn.
                    </p>
                    <form method="POST" action="{{ route('admin.modifiers.destroy', $group) }}">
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
@endif
@endsection

@push('scripts')
<script>
    window.modifierForm = function (initial) {
        var uid = 0;
        var makeRow = function (row) {
            return {
                uid: 'row-' + (++uid),
                id: row.id || null,
                name: row.name || '',
                price: Number(row.price) || 0,
                is_default: !!row.is_default,
                is_active: row.is_active !== false,
            };
        };

        return {
            name: initial.name || '',
            selection_type: initial.selection_type || 'single',
            min_select: Number(initial.min_select) || 0,
            max_select: Number(initial.max_select) || 1,
            sort_order: Number(initial.sort_order) || 0,
            is_active: initial.is_active !== false,
            modifiers: (initial.modifiers && initial.modifiers.length ? initial.modifiers : [{}]).map(makeRow),

            addRow() {
                this.modifiers.push(makeRow({ is_active: true, price: 0 }));
            },

            removeRow(index) {
                if (this.modifiers.length <= 1) return;
                this.modifiers.splice(index, 1);
            },

            move(index, delta) {
                var target = index + delta;
                if (target < 0 || target >= this.modifiers.length) return;
                var row = this.modifiers.splice(index, 1)[0];
                this.modifiers.splice(target, 0, row);
            },

            normalizeRule() {
                if (this.selection_type === 'single') {
                    this.max_select = 1;
                    this.min_select = Math.min(1, this.min_select);
                } else if (this.max_select < 1) {
                    this.max_select = 0;
                }
            },

            money(value) {
                var number = Number(value) || 0;
                if (number <= 0) return 'Miễn phí';
                return new Intl.NumberFormat('vi-VN').format(number) + 'đ';
            },

            get activeCount() {
                return this.modifiers.filter(function (row) { return row.is_active; }).length;
            },
            get defaultCount() {
                return this.modifiers.filter(function (row) { return row.is_active && row.is_default; }).length;
            },
            get visibleModifiers() {
                return this.modifiers.filter(function (row) { return row.is_active && row.name.trim() !== ''; });
            },
            get ruleLabel() {
                var min = Number(this.min_select) || 0;
                var max = Number(this.max_select) || 0;

                if (this.selection_type === 'single') {
                    return min >= 1 ? 'Bắt buộc chọn 1' : 'Chọn 1, không bắt buộc';
                }
                if (max === 0) {
                    return min > 0 ? 'Chọn ít nhất ' + min : 'Chọn tùy ý';
                }
                if (min === 0) return 'Chọn tối đa ' + max;
                return min === max ? 'Chọn đúng ' + min : 'Chọn ' + min + ' – ' + max;
            },
            get ruleTone() {
                return this.warnings.length > 0 ? 'md-state is-off' : 'md-state is-on';
            },
            get warnings() {
                var warnings = [];
                var rows = this.modifiers.filter(function (row) { return row.is_active; });
                var max = Number(this.max_select) || 0;
                var min = Number(this.min_select) || 0;

                if (this.modifiers.filter(function (row) { return row.name.trim() !== ''; }).length === 0) {
                    warnings.push('Chưa có tùy chọn nào.');
                }

                if (this.selection_type === 'single') {
                    if (min >= 1 && this.defaultCount !== 1) {
                        warnings.push('Nhóm bắt buộc chọn cần đúng 1 tùy chọn mặc định.');
                    } else if (this.defaultCount > 1) {
                        warnings.push('Nhóm chọn 1 chỉ nên có 1 tùy chọn mặc định.');
                    }
                } else {
                    if (max > 0 && max < min) {
                        warnings.push('Tối đa phải lớn hơn hoặc bằng tối thiểu.');
                    }
                    if (max > 0 && this.defaultCount > max) {
                        warnings.push('Số mặc định vượt quá số chọn tối đa.');
                    }
                }

                if (min > 0 && rows.length < min) {
                    warnings.push('Cần ít nhất ' + min + ' tùy chọn đang bật.');
                }
                if (max > 0 && rows.length < max) {
                    warnings.push('Cần đủ ' + max + ' tùy chọn đang bật cho giới hạn chọn.');
                }

                return warnings;
            },
        };
    };
</script>
@endpush
