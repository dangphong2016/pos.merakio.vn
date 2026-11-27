@extends('layouts.pos')

@section('title', 'In mã QR gọi món')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/dining.css') }}?v={{ filemtime(public_path('assets/css/dining.css')) }}">
@endpush

@section('content')
@php
    $total = $areas->sum(fn ($area) => $area->tables->count());
@endphp

<div class="pos-page dn-page dn-qr-page">
    <div class="dn-qr-toolbar">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-qr-code"></i></span>
                In mã QR gọi món
            </h1>
            <p class="pos-subtitle">
                Mỗi thẻ là một bàn. In trên giấy A4, cắt và dán lên bàn — khách quét là mở menu của đúng bàn đó.
            </p>
        </div>

        <div class="dn-qr-toolbar__actions">
            <form method="GET" action="{{ route('admin.dining.qr') }}" class="dn-qr-area">
                <select name="area" class="form-select dn-select" data-auto-submit aria-label="Chọn khu vực">
                    <option value="">Tất cả khu vực</option>
                    @foreach ($allAreas as $area)
                        <option value="{{ $area->id }}" @selected($areaId === $area->id)>{{ $area->name }}</option>
                    @endforeach
                </select>
            </form>

            <a class="btn btn-soft" href="{{ route('admin.dining.index') }}">
                <i class="bi bi-grid-3x3-gap me-1"></i> Sơ đồ bàn
            </a>
            <a class="btn btn-soft" href="{{ route('admin.dining.qr', ['area' => $areaId ?: null]) }}">
                <i class="bi bi-arrow-clockwise me-1"></i> Xem trước
            </a>
            <a class="btn btn-brand" href="{{ route('admin.dining.qr', ['area' => $areaId ?: null, 'print' => 1]) }}">
                <i class="bi bi-printer me-1"></i> In {{ $total }} mã
            </a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show dn-flash no-print" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show dn-flash no-print" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ $errors->first() }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    <div class="dn-qr-hint no-print">
        <i class="bi bi-info-circle"></i>
        Mẹo in: chọn khổ A4, tỉ lệ 100%, bật “In màu nền” để thẻ đẹp hơn. Mã QR vẫn quét tốt ở bản đen trắng.
    </div>

    @if ($total === 0)
        <section class="dn-empty no-print">
            <div class="dn-empty__icon"><i class="bi bi-qr-code"></i></div>
            <h2>Chưa có bàn nào để in mã</h2>
            <p>Thêm bàn (đang hoạt động) rồi quay lại trang này.</p>
            <a class="btn btn-brand" href="{{ route('admin.dining.tables.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Thêm bàn
            </a>
        </section>
    @else
        @foreach ($areas as $area)
            @if ($area->tables->isNotEmpty())
                <div class="dn-qr-areahead">
                    <h2>{{ $area->name }} <span>{{ $area->tables->count() }} bàn</span></h2>
                    <a class="no-print" href="{{ route('admin.dining.areas.edit', $area) }}">
                        <i class="bi bi-pencil"></i> Sửa khu vực
                    </a>
                </div>

                <div class="dn-qr-grid">
                    @foreach ($area->tables as $table)
                        <article class="qr-card" id="table-{{ $table->id }}">
                            <div class="qr-card__brand">
                                <span class="qr-card__logo"><i class="bi bi-cup-hot-fill"></i></span>
                                <div>
                                    <div class="qr-card__shop">{{ $restaurant }}</div>
                                    <div class="qr-card__tagline">Gọi món tại bàn</div>
                                </div>
                            </div>

                            <div class="qr-card__qr" data-url="{{ $table->publicMenuUrl() }}"></div>

                            <div class="qr-card__table">{{ $table->name }}</div>
                            <div class="qr-card__area">{{ $area->name }} · {{ $table->table_code }}</div>

                            <div class="qr-card__cta">
                                <i class="bi bi-phone"></i> Quét mã để xem menu &amp; gọi món
                            </div>
                            <div class="qr-card__url">{{ preg_replace('#^https?://#', '', $table->publicMenuUrl()) }}</div>
                        </article>
                    @endforeach
                </div>
            @endif
        @endforeach
    @endif
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/qrcode.js') }}?v={{ filemtime(public_path('assets/js/qrcode.js')) }}"></script>
<script>
    (function () {
        document.querySelectorAll('.qr-card__qr[data-url]').forEach(function (box) {
            try {
                var qr = qrcode(0, 'M');
                qr.addData(box.dataset.url);
                qr.make();
                box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 1, alt: 'Mã QR gọi món' });
            } catch (e) {
                box.textContent = 'Không tạo được mã QR.';
            }
        });

        document.querySelectorAll('[data-auto-submit]').forEach(function (select) {
            select.addEventListener('change', function () {
                if (select.form) select.form.submit();
            });
        });

        @if ($autoPrint)
            window.addEventListener('load', function () {
                setTimeout(function () { window.print(); }, 350);
            });
        @endif
    })();
</script>
@endpush
