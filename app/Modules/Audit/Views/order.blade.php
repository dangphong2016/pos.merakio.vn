@extends('layouts.pos')

@section('title', 'Nhật ký đơn ' . $order->code)

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/audit.css') }}?v={{ filemtime(public_path('assets/css/audit.css')) }}">
@endpush

@section('content')
<div class="pos-page audit-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-clock-history"></i></span>
                Nhật ký đơn {{ $order->code }}
            </h1>
            <p class="pos-subtitle">Mọi thao tác nhân viên đã làm trên đơn này, mới nhất ở trên.</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-soft" href="{{ route('admin.activity.index', ['q' => $order->code, 'preset' => 'all']) }}">
                <i class="bi bi-clipboard-data me-1"></i> Về nhật ký
            </a>
            @if ($order->isOpen())
                <a class="btn btn-brand" href="{{ route('order.edit', $order) }}">
                    <i class="bi bi-pencil-square me-1"></i> Mở đơn
                </a>
            @endif
        </div>
    </div>

    <div class="al-order-head">
        <div class="al-order-head__main">
            <span class="al-order-head__code">{{ $order->code }}</span>
            <span class="chip {{ $order->status === 'completed' ? 'chip--green' : ($order->status === 'cancelled' ? 'al-chip--danger' : 'chip--brand') }}">
                {{ $order->status_label }}
            </span>
            <span class="chip"><i class="bi bi-bag"></i> {{ $order->isTakeaway() ? 'Mang về' : 'Tại bàn' }}</span>
            @if ($order->table)
                <span class="chip"><i class="bi bi-grid-3x3-gap"></i> {{ $order->table->name }}</span>
            @endif
            <span class="chip"><i class="bi bi-clock"></i> {{ $order->created_at?->format('d/m/Y H:i') }}</span>
            @if ($order->creator)
                <span class="chip"><i class="bi bi-person"></i> Tạo bởi {{ $order->creator->name }}</span>
            @endif
        </div>
        <div class="al-order-head__money">
            <div><span>Tổng đơn</span><strong>{{ vnd($order->total) }}</strong></div>
            <div><span>Đã thu</span><strong>{{ vnd($order->paid_amount) }}</strong></div>
            <div><span>Giảm giá</span><strong>{{ vnd($order->discount_amount) }}</strong></div>
            @if ((float) $order->promotion_discount > 0)
                <div><span>Khuyến mãi {{ $order->promotion_code }}</span><strong>{{ vnd($order->promotion_discount) }}</strong></div>
            @endif
        </div>
    </div>

    <section class="al-card al-card--logs">
        <header class="al-card__head">
            <div>
                <h2 class="al-card__title">Dòng thời gian</h2>
                <span class="text-muted" style="font-size:12px">{{ $logs->count() }} bản ghi (tối đa 300 gần nhất)</span>
            </div>
        </header>

        @include('audit::partials.logs', ['logs' => $logs])
    </section>
</div>
@endsection
