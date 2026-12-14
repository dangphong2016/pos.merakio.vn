@extends('layouts.pos')

@section('title', 'Lập phiếu xuất kho')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}?v={{ filemtime(public_path('assets/css/stock.css')) }}">
@endpush

@section('content')
<div class="pos-page st-page"
     x-data="stockLineForm({
        initial: @js($initialLines),
        ingredients: @js($ingredientPayload),
        products: @js($productPayload),
        withCost: false
     })">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-box-arrow-up"></i></span>
                Lập phiếu xuất kho
            </h1>
            <p class="pos-subtitle">
                Xuất nguyên liệu / sản phẩm cho hao hụt, hết hạn hoặc dùng nội bộ. Hệ thống chặn xuất vượt tồn
                và ghi nhật ký từng dòng.
            </p>
        </div>
        <a class="btn btn-soft" href="{{ route('admin.stock.issues.index') }}">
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
            <i class="bi bi-exclamation-triangle me-2"></i>Chưa có kho đang hoạt động. Hãy tạo kho trước khi lập phiếu xuất.
        </div>
    @endif

    <form method="POST" action="{{ route('admin.stock.issues.store') }}">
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
                    <label for="stWarehouse">Kho xuất <span class="st-req">*</span></label>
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
                    <label for="stReason">Lý do xuất <span class="st-req">*</span></label>
                    <select id="stReason" name="reason" class="form-select @error('reason') is-invalid @enderror" required>
                        @foreach ($reasons as $value => $label)
                            <option value="{{ $value }}" @selected(old('reason') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('reason')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>

                <div class="st-field">
                    <label for="stIssueDate">Ngày xuất <span class="st-req">*</span></label>
                    <input id="stIssueDate" type="date" name="issue_date" class="form-control @error('issue_date') is-invalid @enderror"
                           value="{{ old('issue_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
                    @error('issue_date')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>

                <div class="st-field">
                    <label for="stIssueNote">Ghi chú</label>
                    <input id="stIssueNote" type="text" name="note" class="form-control @error('note') is-invalid @enderror"
                           value="{{ old('note') }}" maxlength="255" placeholder="VD: Sữa hết hạn lô 25/11…">
                    @error('note')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
            </div>
        </section>

        <section class="st-panel mt-3">
            <div class="st-panel__head">
                <div>
                    <h2 class="st-panel__title"><i class="bi bi-list-check"></i> Hàng hóa xuất</h2>
                    <p class="st-panel__sub">Giá vốn xuất tự tính theo giá tham chiếu nguyên liệu / giá nhập gần nhất.</p>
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

                            @include('stock::partials.line-item-fields')

                            <div class="st-line__field">
                                <label>Số lượng</label>
                                <input type="number" class="form-control"
                                       :name="'lines[' + index + '][quantity]'"
                                       x-model.number="line.quantity"
                                       min="0.0001" step="any" placeholder="0">
                            </div>

                            <div class="st-line__field">
                                <label>Tồn hiện tại</label>
                                <input type="text" class="form-control" :value="currentStock(line)" readonly>
                            </div>

                            <div class="st-line__remove">
                                <button type="button" class="btn btn-sm btn-ghost text-danger" title="Xóa dòng"
                                        x-on:click="removeLine(index)" :disabled="lines.length === 1">
                                    <i class="bi bi-trash3"></i>
                                </button>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-3 align-items-center mt-2">
                            <span class="st-muted" x-show="line.item_type === 'ingredient' && line.ingredient_id && unitFactor(line) > 1">
                                Quy đổi: <strong x-text="baseLabel(line)"></strong>
                            </span>
                        </div>

                        <div class="st-line__note">
                            <input type="text" class="form-control form-control-sm"
                                   :name="'lines[' + index + '][note]'"
                                   x-model="line.note" maxlength="255"
                                   placeholder="Ghi chú dòng (lô, lý do chi tiết…)">
                        </div>
                    </div>
                </template>
            </div>

            <div class="st-lines__foot">
                <div class="st-summary">
                    <span><strong x-text="lines.length"></strong> dòng</span>
                </div>
                <span class="st-muted"><i class="bi bi-info-circle me-1"></i>Không thể xuất quá tồn kho hiện tại.</span>
            </div>
        </section>

        <div class="st-sticky-actions mt-3">
            <a class="btn btn-soft" href="{{ route('admin.stock.issues.index') }}">Hủy</a>
            <button class="btn btn-brand" type="submit" @disabled($warehouses->isEmpty())>
                <i class="bi bi-check2-circle me-1"></i> Lưu phiếu xuất
            </button>
        </div>
    </form>
</div>
@endsection
@push('scripts')
<script src="{{ asset('assets/js/stock-lines.js') }}?v={{ filemtime(public_path('assets/js/stock-lines.js')) }}"></script>
@endpush
