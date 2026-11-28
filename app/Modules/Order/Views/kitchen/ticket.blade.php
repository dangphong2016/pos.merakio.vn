@php
    $width = (int) config('pos.receipt_width_mm', 80);
    $qty = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',');

    // Logo/tên cửa hàng lấy từ module Cấu hình để phiếu bếp dùng đúng thông tin mới.
    $storeName = setting('store_name', config('pos.store_name', 'Siêu Thị Trà Sữa'));
    $showLogo = setting_bool('receipt_show_logo', true);
    $logoUrl = $showLogo ? setting_image_url('store_logo') : null;
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Phiếu bếp {{ $order->code }}</title>
    <style>
        @page { size: {{ $width }}mm auto; margin: 0; }
        * { box-sizing: border-box; }
        html, body {
            margin: 0; padding: 0; background: #f1efec; color: #000;
            font-family: "Segoe UI", Arial, sans-serif; font-size: 13px; line-height: 1.35;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
        }
        .ticket { width: {{ $width }}mm; margin: 14px auto; padding: 4mm; background: #fff; box-shadow: 0 6px 24px rgba(0,0,0,.16); }
        .t-head { text-align: center; border-bottom: 1.5px dashed #000; padding-bottom: 6px; }
        .t-shop { font-size: 15px; font-weight: 800; letter-spacing: .3px; }
        .t-logo-img { display: block; max-width: 34mm; max-height: 20mm; width: auto; height: auto; margin: 0 auto 4px; }
        .t-kind { font-size: 21px; font-weight: 900; letter-spacing: 1px; margin-top: 6px; }
        .t-meta { display: flex; justify-content: space-between; gap: 8px; padding: 7px 0; border-bottom: 1.5px dashed #000; font-size: 12.5px; }
        .t-meta strong { font-size: 14px; }
        .t-place { font-weight: 800; font-size: 16px; }
        .t-items { padding: 2px 0; }
        .t-item { padding: 8px 0; border-bottom: 1px dotted #999; page-break-inside: avoid; }
        .t-item:last-child { border-bottom: 0; }
        .t-line1 { display: flex; align-items: flex-start; gap: 8px; }
        .t-qty { flex: 0 0 auto; min-width: 30px; font-size: 19px; font-weight: 900; line-height: 1.1; }
        .t-name { font-size: 15px; font-weight: 800; line-height: 1.25; }
        .t-mod { font-size: 12.5px; padding-left: 38px; }
        .t-note { font-size: 13px; font-weight: 800; padding-left: 38px; margin-top: 2px; }
        .t-note::before { content: "⚠ "; }
        .t-foot { border-top: 1.5px dashed #000; margin-top: 6px; padding-top: 6px; text-align: center; font-size: 11px; }
        .t-count { display: flex; justify-content: space-between; font-size: 12px; font-weight: 700; padding-top: 4px; }
        @media print { html, body { background: #fff; } .ticket { margin: 0; box-shadow: none; } }
    </style>
</head>
<body>
<div class="ticket">
    <div class="t-head">
        @if ($logoUrl)
            <img class="t-logo-img" src="{{ $logoUrl }}" alt="{{ $storeName }}">
        @endif
        <div class="t-shop">{{ $storeName }}</div>
        <div class="t-kind">PHIẾU BẾP</div>
    </div>

    <div class="t-meta">
        <div>
            <div class="t-place">{{ $order->table?->name ?? 'MANG VỀ' }}</div>
            @if ($order->table?->area)
                <div style="font-size:11.5px">{{ $order->table->area->name }}</div>
            @endif
        </div>
        <div style="text-align:right">
            <div><strong>{{ $order->code }}</strong></div>
            <div>{{ $printedAt->format('H:i · d/m/Y') }}</div>
        </div>
    </div>

    @if ($order->note)
        <div class="t-note" style="padding-left:0;margin:6px 0">{{ $order->note }}</div>
    @endif

    <div class="t-items">
        @foreach ($items as $item)
            <div class="t-item">
                <div class="t-line1">
                    <span class="t-qty">{{ $qty($item->quantity) }}x</span>
                    <span class="t-name">{{ $item->name }}</span>
                </div>
                @foreach ($item->modifiers as $modifier)
                    <div class="t-mod">+ {{ $modifier->name }}</div>
                @endforeach
                @if ($item->note)
                    <div class="t-note">{{ $item->note }}</div>
                @endif
            </div>
        @endforeach
    </div>

    <div class="t-count">
        <span>{{ $items->count() }} món</span>
        <span>{{ $qty($items->sum('quantity')) }} phần</span>
    </div>

    <div class="t-foot">
        In lúc {{ $printedAt->format('H:i:s d/m/Y') }} · {{ auth()->user()?->name }}
        <div style="font-weight:800;margin-top:2px">{{ $order->code }}</div>
    </div>
</div>

@if ($autoPrint)
    <script>
        window.addEventListener('load', function () {
            setTimeout(function () { window.print(); }, 350);
        });
    </script>
@endif
</body>
</html>
