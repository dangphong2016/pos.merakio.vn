@extends('layouts.pos')

@section('title', 'Phiếu xuất '.$issue->code)

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}?v={{ filemtime(public_path('assets/css/stock.css')) }}">
@endpush

@section('content')
<div class="pos-page st-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-box-arrow-up"></i></span>
                Phiếu xuất {{ $issue->code }}
            </h1>
            <p class="pos-subtitle">Lập ngày {{ $issue->created_at?->format('d/m/Y H:i') }} bởi {{ $issue->creator?->name ?? '—' }}.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('admin.stock.issues.index') }}">
                <i class="bi bi-arrow-left me-1"></i> Danh sách phiếu
            </a>
            <a class="btn btn-brand" href="{{ route('admin.stock.issues.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Phiếu xuất mới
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
                <div class="st-doc-meta__value">{{ $issue->code }}</div>
            </div>
            <div class="st-doc-meta__item">
                <div class="st-doc-meta__label">Ngày xuất</div>
                <div class="st-doc-meta__value">{{ $issue->issue_date?->format('d/m/Y') }}</div>
            </div>
            <div class="st-doc-meta__item">
                <div class="st-doc-meta__label">Kho</div>
                <div class="st-doc-meta__value">{{ $issue->warehouse?->name ?? '—' }}</div>
            </div>
            <div class="st-doc-meta__item">
                <div class="st-doc-meta__label">Lý do</div>
                <div class="st-doc-meta__value">{{ $issue->reason_label }}</div>
            </div>
            <div class="st-doc-meta__item">
                <div class="st-doc-meta__label">Người lập</div>
                <div class="st-doc-meta__value">{{ $issue->creator?->name ?? '—' }}</div>
            </div>
            <div class="st-doc-meta__item">
                <div class="st-doc-meta__label">Ghi chú</div>
                <div class="st-doc-meta__value">{{ $issue->note ?: '—' }}</div>
            </div>
        </div>
    </section>

    <section class="st-panel">
        <div class="st-panel__head">
            <div>
                <h2 class="st-panel__title"><i class="bi bi-list-check"></i> Chi tiết hàng xuất</h2>
                <p class="st-panel__sub">Giá trị xuất tính theo giá vốn tham chiếu tại thời điểm lập phiếu.</p>
            </div>
            <span class="st-count-chip">{{ $issue->items->count() }} dòng</span>
        </div>

        <div class="st-table-wrap">
            <div class="table-responsive">
                <table class="st-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Hàng hóa</th>
                            <th>Loại</th>
                            <th class="text-end">SL xuất</th>
                            <th class="text-end">Quy đổi</th>
                            <th class="text-end">Đơn giá</th>
                            <th class="text-end">Thành tiền</th>
                            <th>Ghi chú</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($issue->items as $item)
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
            <div>Tổng số lượng quy đổi: <strong>{{ \App\Modules\Ingredient\Models\Ingredient::formatQuantity($issue->total_quantity) }}</strong></div>
            <div>Giá trị xuất: <strong>{{ vnd($issue->total_amount) }}</strong></div>
        </div>
    </section>
</div>
@endsection
