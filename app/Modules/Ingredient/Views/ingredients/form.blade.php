@extends('layouts.pos')

@section('title', $ingredient->exists ? 'Sửa nguyên liệu '.$ingredient->name : 'Thêm nguyên liệu')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/ingredient.css') }}?v={{ filemtime(public_path('assets/css/ingredient.css')) }}">
@endpush

@php
    $isEdit = $ingredient->exists;

    $defaultRow = collect($rows)->firstWhere('is_default', true);
    $defaultRowUnitId = $defaultRow['unit_id'] ?? null;

    $initialRows = collect(old('conversions', $rows))
        ->reject(fn ($row) => (int) ($row['unit_id'] ?? 0) === (int) old('unit_id', $ingredient->unit_id))
        ->map(fn ($row) => [
            'unit_id' => (int) ($row['unit_id'] ?? 0),
            'conversion_factor' => (float) ($row['conversion_factor'] ?? 1),
            'is_default' => (bool) ($row['is_default'] ?? false),
        ])
        ->values()
        ->all();

    $baseIsDefault = true;
    $defaultRowIndex = null;

    foreach ($initialRows as $index => $row) {
        if ($row['is_default']) {
            $baseIsDefault = false;
            $defaultRowIndex = $index;
            break;
        }
    }

    if ($defaultRowUnitId === null && ! $baseIsDefault) {
        // old() không có dòng mặc định nào: giữ mặc định ở đơn vị cơ sở.
        $baseIsDefault = true;
        $defaultRowIndex = null;
    }

    $initial = [
        'code' => old('code', $ingredient->code),
        'name' => old('name', $ingredient->name),
        'ingredient_group_id' => (int) old('ingredient_group_id', $ingredient->ingredient_group_id),
        'unit_id' => (int) old('unit_id', $ingredient->unit_id),
        'reference_price' => (float) old('reference_price', $ingredient->reference_price),
        'stock_quantity' => (float) old('stock_quantity', $ingredient->stock_quantity),
        'note' => old('note', $ingredient->note),
        'is_active' => (bool) old('is_active', $ingredient->is_active),
        'rows' => $initialRows,
        'base_is_default' => $baseIsDefault,
        'default_row_index' => $defaultRowIndex,
    ];

    $unitPayload = $units->map(fn ($unit) => [
        'id' => (int) $unit->id,
        'name' => $unit->name,
        'symbol' => $unit->symbol,
        'type' => $unit->type,
        'type_label' => $unit->type_label,
        'label' => $unit->display_name,
    ])->values();
@endphp

@section('content')
<div class="pos-page ig-page" x-data="ingredientForm(@js($initial), @js($unitPayload), @js($isEdit))" x-cloak>
    <a class="ig-back" href="{{ route('admin.ingredients.index') }}">
        <i class="bi bi-arrow-left"></i> Danh sách nguyên liệu
    </a>

    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-box-seam"></i></span>
                {{ $isEdit ? 'Chỉnh sửa nguyên liệu' : 'Thêm nguyên liệu mới' }}
            </h1>
            <p class="pos-subtitle">
                @if ($isEdit)
                    {{ $ingredient->name }} · {{ $ingredient->code }} · tồn kho {{ $ingredient->stock_label }}
                @else
                    Khai báo đơn vị cơ sở trước, sau đó thêm các đơn vị quy đổi như kg, bao, thùng.
                @endif
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-soft" href="{{ route('admin.ingredients.index') }}">Hủy</a>
            <button class="btn btn-brand" type="submit" form="igForm">
                <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo nguyên liệu' }}
            </button>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger ig-flash" role="alert">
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

    <form id="igForm" method="POST"
          action="{{ $isEdit ? route('admin.ingredients.update', $ingredient) : route('admin.ingredients.store') }}">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <div class="ig-form-grid">
            <div class="ig-form-main">
                <section class="ig-section">
                    <header class="ig-section__head">
                        <span class="ig-section__step"><i class="bi bi-tag"></i></span>
                        <div>
                            <h2 class="ig-section__title">Thông tin nguyên liệu</h2>
                            <p class="ig-section__sub">Mã và tên dùng để tra cứu, gán vào công thức món.</p>
                        </div>
                    </header>

                    <div class="ig-field-grid">
                        <div class="ig-field">
                            <label class="ig-label" for="igCode">Mã nguyên liệu <span class="ig-req">*</span></label>
                            <input id="igCode" type="text" name="code" x-model="code"
                                   class="form-control @error('code') is-invalid @enderror"
                                   maxlength="50" placeholder="VD: NL001" autocomplete="off">
                            <div class="ig-help">Để trống để hệ thống tự sinh mã.</div>
                            @error('code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="ig-field">
                            <label class="ig-label" for="igName">Tên nguyên liệu <span class="ig-req">*</span></label>
                            <input id="igName" type="text" name="name" x-model="name"
                                   class="form-control @error('name') is-invalid @enderror"
                                   maxlength="150" placeholder="VD: Đường cát trắng" autocomplete="off">
                            @error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="ig-field-grid">
                        <div class="ig-field">
                            <label class="ig-label" for="igGroup">Nhóm nguyên liệu <span class="ig-req">*</span></label>
                            <select id="igGroup" name="ingredient_group_id" x-model.number="ingredient_group_id"
                                    class="form-select @error('ingredient_group_id') is-invalid @enderror">
                                <option value="0">— Chọn nhóm —</option>
                                @foreach ($groups as $group)
                                    <option value="{{ $group->id }}">{{ $group->name }}</option>
                                @endforeach
                            </select>
                            @error('ingredient_group_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="ig-field">
                            <label class="ig-label" for="igUnit">Đơn vị cơ sở <span class="ig-req">*</span></label>
                            @if ($isEdit)
                                <select id="igUnit" class="form-select" disabled>
                                    <option>{{ $ingredient->baseUnit?->display_name ?? '—' }}</option>
                                </select>
                                <input type="hidden" name="unit_id" value="{{ $ingredient->unit_id }}">
                                <div class="ig-help">Đơn vị cơ sở không đổi được sau khi tạo — mọi tồn kho và giá đang tính theo đơn vị này.</div>
                            @else
                                <select id="igUnit" name="unit_id" x-model.number="unit_id"
                                        class="form-select @error('unit_id') is-invalid @enderror">
                                    @foreach ($units->groupBy('type_label') as $typeLabel => $typeUnits)
                                        <optgroup label="{{ $typeLabel }}">
                                            @foreach ($typeUnits as $unit)
                                                <option value="{{ $unit->id }}">{{ $unit->display_name }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                                <div class="ig-help">Đơn vị nhỏ nhất dùng để lưu kho, ví dụ: gram, ml.</div>
                                @error('unit_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            @endif
                        </div>
                    </div>

                    <div class="ig-field-grid ig-field-grid--3">
                        <div class="ig-field">
                            <label class="ig-label" for="igPrice">
                                Giá tham chiếu <span class="ig-req">*</span>
                            </label>
                            <div class="input-group">
                                <input id="igPrice" type="number" name="reference_price" x-model.number="reference_price"
                                       class="form-control @error('reference_price') is-invalid @enderror"
                                       min="0" step="0.01" placeholder="0">
                                <span class="input-group-text">đ/<span x-text="baseUnit ? baseUnit.symbol : 'đv'"></span></span>
                            </div>
                            <div class="ig-help">Giá của 1 đơn vị cơ sở.</div>
                            @error('reference_price')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="ig-field">
                            <label class="ig-label" for="igStock">Tồn kho</label>
                            @if ($isEdit)
                                <input id="igStock" type="text" class="form-control"
                                       value="{{ $ingredient->stock_label }}" readonly>
                                <input type="hidden" name="stock_quantity" value="{{ $ingredient->stock_quantity }}">
                                <div class="ig-help">Tồn kho chỉ thay đổi qua phiếu nhập / xuất kho.</div>
                            @else
                                <div class="input-group">
                                    <input id="igStock" type="number" name="stock_quantity" x-model.number="stock_quantity"
                                           class="form-control @error('stock_quantity') is-invalid @enderror"
                                           min="0" step="0.01" placeholder="0">
                                    <span class="input-group-text" x-text="baseUnit ? baseUnit.symbol : 'đv'"></span>
                                </div>
                                <div class="ig-help">Số lượng ban đầu theo đơn vị cơ sở.</div>
                                @error('stock_quantity')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            @endif
                        </div>

                        <div class="ig-field">
                            <span class="ig-label">Trạng thái</span>
                            <label class="ig-switch">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" name="is_active" value="1" x-model="is_active">
                                <span class="ig-switch__track"><span class="ig-switch__thumb"></span></span>
                                <span class="ig-switch__text" x-text="is_active ? 'Đang sử dụng' : 'Tạm ẩn'"></span>
                            </label>
                            <div class="ig-help">Nguyên liệu tạm ẩn không dùng khi tạo công thức mới.</div>
                        </div>
                    </div>

                    <div class="ig-field">
                        <label class="ig-label" for="igNote">Ghi chú</label>
                        <input id="igNote" type="text" name="note" x-model="note"
                               class="form-control @error('note') is-invalid @enderror"
                               maxlength="255" placeholder="VD: Đường cát biên hoà, bảo quản nơi khô ráo…">
                        @error('note')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                </section>

                <section class="ig-section">
                    <header class="ig-section__head ig-section__head--split">
                        <div class="d-flex align-items-start gap-3">
                            <span class="ig-section__step"><i class="bi bi-arrow-left-right"></i></span>
                            <div>
                                <h2 class="ig-section__title">Đơn vị quy đổi</h2>
                                <p class="ig-section__sub">
                                    Nhập số đơn vị cơ sở tương ứng với 1 đơn vị này. Ví dụ 1 kg = 1.000 g, 1 bao = 5.000 g.
                                </p>
                            </div>
                        </div>
                        <button type="button" class="btn btn-soft btn-sm" @click="addRow()">
                            <i class="bi bi-plus-lg me-1"></i> Thêm đơn vị
                        </button>
                    </header>

                    @error('conversions')<div class="ig-error">{{ $message }}</div>@enderror

                    <div class="ig-rows">
                        <div class="ig-rows__head" aria-hidden="true">
                            <span>Đơn vị</span>
                            <span>Số đơn vị cơ sở</span>
                            <span class="text-center">Mặc định</span>
                            <span></span>
                        </div>

                        {{-- Dòng đơn vị cơ sở: hệ số luôn = 1, không sửa được. --}}
                        <div class="ig-row is-base">
                            <div class="ig-row__unit">
                                <span class="ig-row__badge">Cơ sở</span>
                                <strong x-text="baseUnit ? baseUnit.label : '—'"></strong>
                            </div>
                            <div class="ig-row__factor">
                                <div class="input-group">
                                    <input type="number" class="form-control" value="1" readonly tabindex="-1">
                                    <span class="input-group-text" x-text="baseUnit ? baseUnit.symbol : 'đv'"></span>
                                </div>
                            </div>
                            <label class="ig-row__check" title="Dùng đơn vị cơ sở làm đơn vị hiển thị mặc định">
                                <input type="radio" name="default_unit_pick" value="base"
                                       :checked="defaultKey === 'base'" @change="defaultKey = 'base'">
                                <i class="bi bi-star-fill"></i>
                            </label>
                            <span></span>

                            <input type="hidden" name="conversions[0][unit_id]" :value="unit_id">
                            <input type="hidden" name="conversions[0][conversion_factor]" value="1">
                            <input type="hidden" name="conversions[0][is_default]" :value="defaultKey === 'base' ? 1 : 0">
                        </div>

                        <template x-for="(row, index) in rows" :key="row.uid">
                            <div class="ig-row">
                                <div class="ig-row__unit">
                                    <select class="form-select"
                                            :name="'conversions[' + (index + 1) + '][unit_id]'"
                                            x-model.number="row.unit_id">
                                        <option value="0">— Chọn đơn vị —</option>
                                        @foreach ($units as $unit)
                                            <option value="{{ $unit->id }}"
                                                    x-bind:disabled="isUnitTaken({{ $unit->id }}, row.uid) || {{ $unit->id }} === unit_id">
                                                {{ $unit->display_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="ig-row__factor">
                                    <div class="input-group">
                                        <input type="number" class="form-control"
                                               :name="'conversions[' + (index + 1) + '][conversion_factor]'"
                                               x-model.number="row.conversion_factor"
                                               min="0.0001" step="any" placeholder="0">
                                        <span class="input-group-text" x-text="baseUnit ? baseUnit.symbol : 'đv'"></span>
                                    </div>
                                </div>

                                <label class="ig-row__check" title="Dùng đơn vị này làm đơn vị hiển thị mặc định">
                                    <input type="radio" name="default_unit_pick" :value="row.uid"
                                           :checked="defaultKey === row.uid" @change="defaultKey = row.uid">
                                    <i class="bi bi-star-fill"></i>
                                </label>

                                <input type="hidden" :name="'conversions[' + (index + 1) + '][is_default]'"
                                       :value="defaultKey === row.uid ? 1 : 0">

                                <button type="button" class="ig-icon-btn" @click="removeRow(index)"
                                        title="Xóa đơn vị này"><i class="bi bi-trash3"></i></button>
                            </div>
                        </template>

                        <div class="ig-rows__empty" x-show="rows.length === 0">
                            <i class="bi bi-inbox"></i>
                            <span>Chưa có đơn vị quy đổi. Bấm “Thêm đơn vị” để khai báo kg, bao, thùng…</span>
                        </div>
                    </div>

                    <div class="ig-rows__foot">
                        <span><i class="bi bi-diagram-3 me-1"></i><span x-text="rows.length + 1"></span> đơn vị (gồm cơ sở)</span>
                        <span><i class="bi bi-star me-1"></i>Mặc định: <span x-text="defaultLabel"></span></span>
                    </div>
                </section>
            </div>

            <aside class="ig-form-aside">
                <div class="ig-preview">
                    <div class="ig-preview__head">
                        <span class="ig-preview__label"><i class="bi bi-eye me-1"></i> Xem trước</span>
                        <span class="ig-state" :class="warnings.length ? 'is-off' : 'is-on'">
                            <span x-text="warnings.length ? 'Thiếu thông tin' : 'Hợp lệ'"></span>
                        </span>
                    </div>

                    <div class="ig-preview__body">
                        <div class="ig-preview__name" x-text="name || 'Tên nguyên liệu'"></div>
                        <div class="ig-preview__code" x-text="(code || 'NL---') + (groupName ? ' · ' + groupName : '')"></div>

                        <div class="ig-preview__stats">
                            <div class="ig-preview__stat">
                                <span>Đơn vị cơ sở</span>
                                <strong x-text="baseUnit ? baseUnit.symbol : '—'"></strong>
                            </div>
                            <div class="ig-preview__stat">
                                <span>Tồn kho</span>
                                <strong x-text="stockText"></strong>
                            </div>
                            <div class="ig-preview__stat">
                                <span>Giá / đơn vị</span>
                                <strong x-text="money(reference_price) + '/' + (baseUnit ? baseUnit.symbol : 'đv')"></strong>
                            </div>
                            <div class="ig-preview__stat">
                                <span>Giá trị tồn</span>
                                <strong x-text="money(stockQuantity * reference_price)"></strong>
                            </div>
                        </div>

                        <ul class="ig-preview__list">
                            <li :class="{ 'is-default': defaultKey === 'base' }">
                                <span class="ig-preview__item-name">
                                    <i class="bi bi-star-fill" x-show="defaultKey === 'base'"></i>
                                    1 <span x-text="baseUnit ? baseUnit.symbol : 'đv'"></span>
                                </span>
                                <span class="ig-preview__item-value">= 1 <span x-text="baseUnit ? baseUnit.symbol : 'đv'"></span></span>
                            </li>

                            <template x-for="row in filledRows" :key="row.uid">
                                <li :class="{ 'is-default': defaultKey === row.uid }">
                                    <span class="ig-preview__item-name">
                                        <i class="bi bi-star-fill" x-show="defaultKey === row.uid"></i>
                                        1 <span x-text="symbolOf(row.unit_id)"></span>
                                    </span>
                                    <span class="ig-preview__item-value">
                                        = <span x-text="factorText(row.conversion_factor)"></span> <span x-text="baseUnit ? baseUnit.symbol : 'đv'"></span>
                                    </span>
                                </li>
                            </template>

                            <li class="ig-preview__empty" x-show="filledRows.length === 0">Chưa khai báo đơn vị quy đổi.</li>
                        </ul>

                        <div class="ig-preview__warn" x-show="warnings.length > 0">
                            <template x-for="warning in warnings" :key="warning">
                                <div><i class="bi bi-exclamation-triangle me-1"></i><span x-text="warning"></span></div>
                            </template>
                        </div>
                    </div>
                </div>

                <div class="ig-tips">
                    <h3><i class="bi bi-lightbulb me-1"></i> Gợi ý khai báo</h3>
                    <ul>
                        <li>Chọn <strong>đơn vị cơ sở</strong> là đơn vị nhỏ nhất khi lưu kho (gram, ml) để quy đổi chính xác.</li>
                        <li>Hệ số quy đổi là <strong>số đơn vị cơ sở cho 1 đơn vị</strong>: 1 kg = 1.000 g, 1 thùng = 24.000 g.</li>
                        <li>Đơn vị <strong>mặc định</strong> dùng để hiển thị tồn kho thân thiện hơn (VD: 1,2 bao).</li>
                        <li>Giá tham chiếu tính trên <strong>1 đơn vị cơ sở</strong> để mọi quy đổi đều quy về cùng một gốc.</li>
                    </ul>
                </div>

                @if ($isEdit)
                    <div class="ig-danger">
                        <h3><i class="bi bi-exclamation-triangle me-1"></i> Vùng nguy hiểm</h3>
                        <p>Xóa nguyên liệu sẽ xóa toàn bộ dòng quy đổi đơn vị và không thể hoàn tác.</p>
                        <button type="button" class="btn btn-outline-danger btn-sm"
                                data-bs-toggle="modal" data-bs-target="#igFormDeleteModal">
                            <i class="bi bi-trash3 me-1"></i> Xóa nguyên liệu
                        </button>
                    </div>
                @endif
            </aside>
        </div>

        <div class="ig-save-bar">
            <div class="ig-save-bar__info">
                <i class="bi bi-info-circle"></i>
                <span x-text="is_active ? 'Nguyên liệu sẽ hiện trong danh mục đang sử dụng ngay khi lưu.' : 'Nguyên liệu đang tạm ẩn, không dùng khi tạo công thức mới.'"></span>
            </div>
            <div class="d-flex gap-2">
                <a class="btn btn-soft" href="{{ route('admin.ingredients.index') }}">Hủy</a>
                <button class="btn btn-brand" type="submit">
                    <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo nguyên liệu' }}
                </button>
            </div>
        </div>
    </form>
</div>

@if ($isEdit)
    <div class="modal fade" id="igFormDeleteModal" tabindex="-1" aria-labelledby="igFormDeleteTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content ig-modal">
                <div class="modal-body">
                    <div class="ig-confirm__icon"><i class="bi bi-trash3"></i></div>
                    <h2 class="ig-confirm__title" id="igFormDeleteTitle">Xóa nguyên liệu?</h2>
                    <p class="ig-confirm__text">
                        <strong>{{ $ingredient->name }}</strong> ({{ $ingredient->code }}) và toàn bộ dòng quy đổi đơn vị
                        sẽ bị xóa vĩnh viễn. Nguyên liệu đang dùng trong công thức hoặc còn tồn kho sẽ không xóa được.
                    </p>
                    <form method="POST" action="{{ route('admin.ingredients.destroy', $ingredient) }}">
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
@endif
@endsection

@push('scripts')
<script>
    window.ingredientForm = function (initial, units, isEdit) {
        var uid = 0;

        var makeRow = function (row) {
            return {
                uid: 'conv-' + (++uid),
                unit_id: Number(row.unit_id) || 0,
                conversion_factor: Number(row.conversion_factor) > 0 ? Number(row.conversion_factor) : 1,
            };
        };

        var rows = (initial.rows || []).map(makeRow);

        var defaultKey = initial.base_is_default
            ? 'base'
            : (rows[initial.default_row_index || 0] ? rows[initial.default_row_index || 0].uid : 'base');

        return {
            isEdit: !!isEdit,
            code: initial.code || '',
            name: initial.name || '',
            ingredient_group_id: Number(initial.ingredient_group_id) || 0,
            unit_id: Number(initial.unit_id) || 0,
            reference_price: Number(initial.reference_price) || 0,
            stock_quantity: Number(initial.stock_quantity) || 0,
            note: initial.note || '',
            is_active: initial.is_active !== false,
            rows: rows,
            defaultKey: defaultKey,
            units: units || [],

            get baseUnit() {
                var id = Number(this.unit_id);
                return this.units.find(function (unit) { return Number(unit.id) === id; }) || null;
            },

            get baseSymbol() {
                return this.baseUnit ? this.baseUnit.symbol : '';
            },

            get groupName() {
                var id = Number(this.ingredient_group_id) || 0;
                if (!id) return '';
                var select = document.getElementById('igGroup');
                if (!select) return '';
                var option = select.querySelector('option[value="' + id + '"]');
                return option ? option.textContent.trim() : '';
            },

            get stockQuantity() {
                return Number(this.stock_quantity) || 0;
            },

            get stockText() {
                var qty = this.stockQuantity;
                var unitLabel = this.baseSymbol || 'đv';
                return this.qty(qty) + ' ' + unitLabel;
            },

            get filledRows() {
                return this.rows.filter(function (row) { return Number(row.unit_id) > 0; });
            },

            get defaultLabel() {
                if (this.defaultKey === 'base') {
                    return this.baseSymbol || 'Đơn vị cơ sở';
                }

                var row = this.rows.find(function (item) { return item.uid === this.defaultKey; }, this);
                return row ? (this.symbolOf(row.unit_id) || 'Đơn vị đã chọn') : (this.baseSymbol || 'Đơn vị cơ sở');
            },

            get warnings() {
                var warnings = [];

                if (!this.name.trim()) {
                    warnings.push('Chưa nhập tên nguyên liệu.');
                }
                if (!Number(this.unit_id)) {
                    warnings.push('Chưa chọn đơn vị cơ sở.');
                }
                if (!Number(this.ingredient_group_id)) {
                    warnings.push('Chưa chọn nhóm nguyên liệu.');
                }

                var seen = {};
                var self = this;

                this.rows.forEach(function (row) {
                    if (!Number(row.unit_id)) {
                        warnings.push('Có dòng quy đổi chưa chọn đơn vị.');
                        return;
                    }

                    if (Number(row.unit_id) === Number(self.unit_id)) {
                        warnings.push('Đơn vị quy đổi trùng với đơn vị cơ sở.');
                    }

                    if (seen[row.unit_id]) {
                        warnings.push('Đơn vị "' + self.symbolOf(row.unit_id) + '" bị khai báo hai lần.');
                    }
                    seen[row.unit_id] = true;

                    if (!(Number(row.conversion_factor) > 0)) {
                        warnings.push('Hệ số quy đổi của "' + self.symbolOf(row.unit_id) + '" phải lớn hơn 0.');
                    }
                });

                return warnings;
            },

            isUnitTaken(unitId, currentUid) {
                return this.rows.some(function (row) {
                    return row.uid !== currentUid && Number(row.unit_id) === Number(unitId);
                });
            },

            symbolOf(unitId) {
                var unit = this.units.find(function (item) { return Number(item.id) === Number(unitId); });
                return unit ? unit.symbol : '';
            },

            addRow() {
                var used = {};
                var self = this;

                this.rows.forEach(function (row) { used[row.unit_id] = true; });

                var next = this.units.find(function (unit) {
                    return Number(unit.id) !== Number(self.unit_id) && !used[unit.id];
                });

                if (!next) return;

                this.rows.push(makeRow({ unit_id: next.id, conversion_factor: 1 }));
            },

            removeRow(index) {
                var row = this.rows[index];
                if (!row) return;

                if (this.defaultKey === row.uid) {
                    this.defaultKey = 'base';
                }

                this.rows.splice(index, 1);
            },

            qty(value) {
                var number = Number(value) || 0;
                return new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 2 }).format(number);
            },

            factorText(value) {
                var number = Number(value) || 0;
                return new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 4 }).format(number);
            },

            money(value) {
                var number = Number(value) || 0;
                return new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 0 }).format(number) + 'đ';
            },
        };
    };
</script>
@endpush
