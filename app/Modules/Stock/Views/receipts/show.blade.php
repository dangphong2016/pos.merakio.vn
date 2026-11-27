@extends('layouts.pos')

@section('title', 'Phiếu nhập '.$receipt->code)

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}?v={{ filemtime(public_path('assets/css/stock.css')) }}">
@endpush

@section('content')
<div class="pos-page st-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-box-arrow-in-down"></i></span>
                Phiếu nhập {{ $receipt->code }}
            </h1>
            <p class="pos-subtitle">Lập ngày {{ $receipt->created_at?->format('d/m/Y H:i') }} bởi {{ $receipt->creator?->name ?? '—' }}.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('admin.stock.receipts.index') }}">
                <i class="bi bi-arrow-left me-1"></i> Danh sách phiếu
            </a>
            <a class="btn btn-brand" href="{{ route('admin.stock.receipts.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Phiếu nhập mới
            </a>
        </div>
    </div>

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show st-flash" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    <section class="st-panel">
        <div class="st-doc-meta">
            <div class="st-doc-meta__item">
                <div class="st-doc-meta__label">Mã phiếu</div>
                <div class="st-doc-meta__value">{{ $receipt->code }}</div>
            </div>
            <div class="st-doc-meta__item">
                <div class="st-doc-meta__label">Ngày nhập</div>
                <div class="st-doc-meta__value">{{ $receipt->receipt_date?->format('d/m/Y') }}</div>
            </div>
            <div class="st-doc-meta__item">
                <div class="st-doc-meta__label">Kho</div>
                <div class="st-doc-meta__value">{{ $receipt->warehouse?->name ?? '—' }}</div>
            </div>
            <div class="st-doc-meta__item">
                <div class="st-doc-meta__label">Nhà cung cấp</div>
                <div class="st-doc-meta__value">{{ $receipt->supplier_name }}</div>
            </div>
            <div class="st-doc-meta__item">
                <div class="st-doc-meta__label">Người lập</div>
                <div class="st-doc-meta__value">{{ $receipt->creator?->name ?? '—' }}</div>
            </div>
            <div class="st-doc-meta__item">
                <div class="st-doc-meta__label">Ghi chú</div>
                <div class="st-doc-meta__value">{{ $receipt->note ?: '—' }}</div>
            </div>
        </div>
    </section>

    <section class="st-panel">
        <div class="st-panel__head">
            <div>
                <h2 class="st-panel__title"><i class="bi bi-list-check"></i> Chi tiết hàng nhập</h2>
                <p class="st-panel__sub">Số lượng quy đổi luôn tính về đơn vị cơ sở của nguyên liệu hoặc phần của sản phẩm.</p>
            </div>
            <span class="st-count-chip">{{ $receipt->items->count() }} dòng</span>
        </div>

        <div class="st-table-wrap">
            <div class="table-responsive">
                <table class="st-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Hàng hóa</th>
                            <th>Loại</th>
                            <th class="text-end">SL nhập</th>
                            <th class="text-end">Quy đổi</th>
                            <th class="text-end">Đơn giá</th>
                            <th class="text-end">Thành tiền</th>
                            <th>Ghi chú</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($receipt->items as $item)
                            <tr>
                                <td class="st-muted">{{ $loop->iteration }}</td>
                                <td>
                                    <div class="st-name">{{ $item->item_name }}</div>
                                    <span class="st-code">{{ $item->item_type === 'ingredient' ? $item->ingredient?->code : $item->product?->code }}</span>
                                </td>
                                <td>
                                    <span class="st-badge {{ $item->item_type === 'ingredient' ? 'st-badge--info' : 'st-badge--muted' }}">
                                        {{ $item->item_type === 'ingredient' ? 'Nguyên liệu' : 'Sản phẩm' }}
                                    </span>
                                </td>
                                <td class="text-end st-money">{{ $item->quantity_label }}</td>
                                <td class="text-end st-money">
                                    {{ \App\Modules\Ingredient\Models\Ingredient::formatQuantity($item->base_quantity) }}
                                    {{ $item->item_type === 'ingredient' ? ($item->ingredient?->unitSymbol ?? '') : 'phần' }}
                                </td>
                                <td class="text-end st-money">{{ vnd($item->input_unit_cost) }}</td>
                                <td class="text-end st-money">{{ vnd($item->line_total) }}</td>
                                <td class="st-muted">{{ $item->note ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="st-doc-total">
            <div>Tổng số lượng quy đổi: <strong>{{ \App\Modules\Ingredient\Models\Ingredient::formatQuantity($receipt->total_quantity) }}</strong></div>
            <div>Tổng tiền: <strong>{{ vnd($receipt->total_amount) }}</strong></div>
        </div>
    </section>
</div>
@endsection
