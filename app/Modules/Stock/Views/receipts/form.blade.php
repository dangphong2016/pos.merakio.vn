@extends('layouts.pos')

@section('title', 'Lập phiếu nhập kho')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}?v={{ filemtime(public_path('assets/css/stock.css')) }}">
@endpush

@section('content')
<div class="pos-page st-page"
     x-data="stockLineForm({
        initial: @js($initialLines),
        ingredients: @js($ingredientPayload),
        products: @js($productPayload),
        withCost: true
     })">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-box-arrow-in-down"></i></span>
                Lập phiếu nhập kho
            </h1>
            <p class="pos-subtitle">
                Nhập nguyên liệu theo nhiều đơn vị (kg, thùng, bao…) hoặc nhập sản phẩm bán trực tiếp.
                Hệ thống tự quy đổi về đơn vị cơ sở và ghi nhật ký cho từng dòng.
            </p>
        </div>
        <a class="btn btn-soft" href="{{ route('admin.stock.receipts.index') }}">
            <i class="bi bi-arrow-left me-1"></i> Danh sách phiếu
        </a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger st-flash" role="alert">
            <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle-fill me-2"></i>Phiếu chưa hợp lệ</div>
            <ul class="mb-0 ps-3">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($warehouses->isEmpty())
        <div class="alert alert-warning st-flash" role="alert">
            <i class="bi bi-exclamation-triangle me-2"></i>Chưa có kho đang hoạt động. Hãy tạo kho trước khi lập phiếu nhập.
        </div>
    @endif

    <form method="POST" action="{{ route('admin.stock.receipts.store') }}">
        @csrf

        <section class="st-panel">
            <div class="st-panel__head">
                <div>
                    <h2 class="st-panel__title"><i class="bi bi-receipt"></i> Thông tin phiếu</h2>
                    <p class="st-panel__sub">Mã phiếu được sinh tự động khi lưu.</p>
                </div>
            </div>

            <div class="st-form-grid">
                <div class="st-field">
                    <label for="stWarehouse">Kho nhập <span class="st-req">*</span></label>
                    <select id="stWarehouse" name="warehouse_id" class="form-select @error('warehouse_id') is-invalid @enderror" required>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((int) old('warehouse_id', $defaultWarehouse?->id) === $warehouse->id)>
                                {{ $warehouse->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('warehouse_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>

                <div class="st-field">
                    <label for="stSupplier">Nhà cung cấp
                        @if (auth()->user()?->isAdmin())
                            <a class="ms-1" href="{{ route('admin.stock.suppliers.create') }}" title="Thêm nhà cung cấp mới">
                                <i class="bi bi-plus-circle"></i>
                            </a>
                        @endif
                    </label>
                    <select id="stSupplier" name="supplier_id" class="form-select @error('supplier_id') is-invalid @enderror">
                        <option value="">— Không chọn —</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((int) old('supplier_id') === $supplier->id)>
                                {{ $supplier->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('supplier_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>

                <div class="st-field">
                    <label for="stReceiptDate">Ngày nhập <span class="st-req">*</span></label>
                    <input id="stReceiptDate" type="date" name="receipt_date" class="form-control @error('receipt_date') is-invalid @enderror"
                           value="{{ old('receipt_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
                    @error('receipt_date')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>

                <div class="st-field">
                    <label for="stReceiptNote">Ghi chú</label>
                    <input id="stReceiptNote" type="text" name="note" class="form-control @error('note') is-invalid @enderror"
                           value="{{ old('note') }}" maxlength="255" placeholder="VD: Nhập đầu tuần, giao buổi sáng…">
                    @error('note')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
            </div>
        </section>

        <section class="st-panel mt-3">
            <div class="st-panel__head">
                <div>
                    <h2 class="st-panel__title"><i class="bi bi-list-check"></i> Hàng hóa nhập</h2>
                    <p class="st-panel__sub">Nguyên liệu chọn được mọi đơn vị đã khai báo; sản phẩm chỉ áp dụng loại direct.</p>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-soft btn-sm" x-on:click="addLine('ingredient')">
                        <i class="bi bi-plus-lg me-1"></i> Nguyên liệu
                    </button>
                    <button type="button" class="btn btn-soft btn-sm" x-on:click="addLine('product')">
                        <i class="bi bi-plus-lg me-1"></i> Sản phẩm
                    </button>
                </div>
            </div>

            <div class="st-lines">
                <template x-for="(line, index) in lines" :key="line.uid">
                    <div class="st-line">
                        <div class="st-line__grid">
                            <div class="st-line__field">
                                <label>Loại</label>
                                <select class="form-select"
                                        :name="'lines[' + index + '][item_type]'"
                                        x-model="line.item_type"
                                        x-on:change="onTypeChange(line)">
                                    <option value="ingredient">Nguyên liệu</option>
                                    <option value="product">Sản phẩm</option>
                                </select>
                            </div>

                            <div class="st-line__field">
                                <label x-text="line.item_type === 'product' ? 'Sản phẩm' : 'Nguyên liệu'"></label>

                                <template x-if="line.item_type === 'ingredient'">
                                    <select class="form-select"
                                            :name="'lines[' + index + '][ingredient_id]'"
                                            x-model.number="line.ingredient_id"
                                            x-on:change="onIngredientChange(line)">
                                        <option value="">— Chọn nguyên liệu —</option>
                                        <template x-for="item in ingredients" :key="item.id">
                                            <option :value="item.id" x-text="item.name + ' (' + item.code + ')'"></option>
                                        </template>
                                    </select>
                                </template>

                                <template x-if="line.item_type === 'product'">
                                    <select class="form-select"
                                            :name="'lines[' + index + '][product_id]'"
                                            x-model.number="line.product_id">
                                        <option value="">— Chọn sản phẩm —</option>
                                        <template x-for="item in products" :key="item.id">
                                            <option :value="item.id" x-text="item.name + ' (' + item.code + ')'"></option>
                                        </template>
                                    </select>
                                </template>
                            </div>

                            <div class="st-line__field">
                                <label>Đơn vị</label>

                                <template x-if="line.item_type === 'ingredient'">
                                    <select class="form-select"
                                            :name="'lines[' + index + '][unit_id]'"
                                            x-model.number="line.unit_id">
                                        <option value="">— Đơn vị —</option>
                                        <template x-for="unit in unitsFor(line)" :key="unit.id">
                                            <option :value="unit.id" x-text="unit.symbol"></option>
                                        </template>
                                    </select>
                                </template>

                                <template x-if="line.item_type === 'product'">
                                    <input type="text" class="form-control" value="phần" readonly>
                                </template>
                            </div>

                            <div class="st-line__field">
                                <label>Số lượng</label>
                                <input type="number" class="form-control"
                                       :name="'lines[' + index + '][quantity]'"
                                       x-model.number="line.quantity"
                                       min="0.0001" step="any" placeholder="0">
                            </div>

                            <div class="st-line__field">
                                <label>Đơn giá nhập</label>
                                <input type="number" class="form-control"
                                       :name="'lines[' + index + '][unit_cost]'"
                                       x-model.number="line.unit_cost"
                                       min="0" step="any" placeholder="0">
                            </div>

                            <div class="st-line__remove">
                                <button type="button" class="btn btn-sm btn-ghost text-danger" title="Xóa dòng"
                                        x-on:click="removeLine(index)" :disabled="lines.length === 1">
                                    <i class="bi bi-trash3"></i>
                                </button>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-3 align-items-center mt-2">
                            <span class="st-muted">
                                Thành tiền: <strong x-text="money(lineTotal(line))"></strong>
                            </span>
                            <span class="st-muted" x-show="line.item_type === 'ingredient' && line.ingredient_id && unitFactor(line) > 1">
                                Quy đổi: <strong x-text="baseLabel(line)"></strong>
                            </span>
                            <span class="st-muted" x-show="line.item_type === 'ingredient' && line.ingredient_id">
                                Tồn hiện tại: <strong x-text="currentStock(line)"></strong>
                            </span>
                            <span class="st-muted" x-show="line.item_type === 'product' && line.product_id">
                                Tồn hiện tại: <strong x-text="currentStock(line)"></strong>
                            </span>
                        </div>

                        <div class="st-line__note">
                            <input type="text" class="form-control form-control-sm"
                                   :name="'lines[' + index + '][note]'"
                                   x-model="line.note" maxlength="255"
                                   placeholder="Ghi chú dòng (lô, hạn dùng, chất lượng…)">
                        </div>
                    </div>
                </template>
            </div>

            <div class="st-lines__foot">
                <div class="st-summary">
                    <span><strong x-text="lines.length"></strong> dòng</span>
                    <span>Tổng tiền: <strong x-text="money(totalAmount())"></strong></span>
                </div>
                <span class="st-muted"><i class="bi bi-info-circle me-1"></i>Phiếu đã lưu là chứng từ bất biến, không sửa/xóa.</span>
            </div>
        </section>

        <div class="st-sticky-actions mt-3">
            <a class="btn btn-soft" href="{{ route('admin.stock.receipts.index') }}">Hủy</a>
            <button class="btn btn-brand" type="submit" @disabled($warehouses->isEmpty())>
                <i class="bi bi-check2-circle me-1"></i> Lưu phiếu nhập
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    window.stockLineForm = function (config) {
        var uid = 0;

        function blank(type) {
            uid += 1;
            return {
                uid: 'l' + uid,
                item_type: type || 'ingredient',
                ingredient_id: '',
                product_id: '',
                unit_id: '',
                quantity: 1,
                unit_cost: 0,
                note: ''
            };
        }

        var initial = (config.initial && config.initial.length ? config.initial : [{}]).map(function (row) {
            var line = blank(row.item_type || 'ingredient');
            line.ingredient_id = row.ingredient_id ? Number(row.ingredient_id) : '';
            line.product_id = row.product_id ? Number(row.product_id) : '';
            line.unit_id = row.unit_id ? Number(row.unit_id) : '';
            line.quantity = row.quantity !== undefined && row.quantity !== '' ? Number(row.quantity) : 1;
            line.unit_cost = row.unit_cost !== undefined && row.unit_cost !== '' ? Number(row.unit_cost) : 0;
            line.note = row.note || '';
            return line;
        });

        return {
            lines: initial,
            ingredients: config.ingredients || [],
            products: config.products || [],

            addLine: function (type) {
                this.lines.push(blank(type));
            },

            removeLine: function (index) {
                if (this.lines.length === 1) {
                    return;
                }
                this.lines.splice(index, 1);
            },

            onTypeChange: function (line) {
                line.ingredient_id = '';
                line.product_id = '';
                line.unit_id = '';
                line.unit_cost = 0;
            },

            ingredientFor: function (line) {
                var id = Number(line.ingredient_id);
                return this.ingredients.find(function (item) { return item.id === id; }) || null;
            },

            productFor: function (line) {
                var id = Number(line.product_id);
                return this.products.find(function (item) { return item.id === id; }) || null;
            },

            unitsFor: function (line) {
                var ingredient = this.ingredientFor(line);
                return ingredient ? ingredient.units : [];
            },

            onIngredientChange: function (line) {
                var ingredient = this.ingredientFor(line);
                if (!ingredient) {
                    line.unit_id = '';
                    return;
                }
                var base = ingredient.units.find(function (unit) { return unit.is_base; });
                line.unit_id = base ? base.id : (ingredient.units[0] ? ingredient.units[0].id : '');
            },

            unitFactor: function (line) {
                var unitId = Number(line.unit_id);
                var units = this.unitsFor(line);
                var unit = units.find(function (item) { return item.id === unitId; });
                return unit ? Number(unit.factor || 1) : 1;
            },

            baseLabel: function (line) {
                var ingredient = this.ingredientFor(line);
                if (!ingredient) return '';
                var quantity = Number(line.quantity) || 0;
                var factor = this.unitFactor(line);
                var total = quantity * factor;
                return this.number(total) + ' ' + ingredient.base_unit;
            },

            currentStock: function (line) {
                if (line.item_type === 'product') {
                    var product = this.productFor(line);
                    return product ? this.number(product.stock) + ' phần' : '';
                }
                var ingredient = this.ingredientFor(line);
                return ingredient ? this.number(ingredient.stock) + ' ' + ingredient.base_unit : '';
            },

            lineTotal: function (line) {
                return (Number(line.quantity) || 0) * (Number(line.unit_cost) || 0);
            },

            totalAmount: function () {
                var self = this;
                return this.lines.reduce(function (sum, line) { return sum + self.lineTotal(line); }, 0);
            },

            number: function (value) {
                return new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 4 }).format(Number(value) || 0);
            },

            money: function (value) {
                return new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 0 }).format(Number(value) || 0) + 'đ';
            }
        };
    };
</script>
@endpush
