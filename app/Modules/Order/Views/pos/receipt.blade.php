@php
    $width = (int) config('pos.receipt_width_mm', 80);
    $contentWidth = $width - 8; // chừa lề 4mm mỗi bên
    $printedAt = $order->checked_out_at ?? now();
    $paymentLabel = match ($order->payment_method) {
        'cash' => 'Tiền mặt',
        'transfer' => 'Chuyển khoản',
        default => '—',
    };
    $qty = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',');

    // Lấy thông tin cửa hàng từ module Cấu hình (settings) để hoá đơn in đúng logo/tên mới.
    $storeName = setting('store_name', config('pos.store_name', 'Siêu Thị Trà Sữa'));
    $storeAddress = setting('store_address', config('pos.store_address'));
    $storePhone = setting('store_phone', config('pos.store_phone'));
    $storeTaxCode = setting('store_tax_code');
    $receiptHeader = setting('receipt_header');
    $receiptFooter = setting('receipt_footer', config('pos.receipt_footer', 'Cảm ơn quý khách và hẹn gặp lại!'));
    $showLogo = setting_bool('receipt_show_logo', true);
    $logoUrl = $showLogo ? setting_image_url('store_logo') : null;
    $showTaxCode = setting_bool('receipt_show_tax_code', false);
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $prebill ? 'Tạm tính' : 'Hóa đơn' }} {{ $order->code }}</title>
    <style>
        @page {
            size: {{ $width }}mm auto;
            margin: 0;
        }

        * { box-sizing: border-box; }

        html, body {
            margin: 0;
            padding: 0;
            background: #f1efec;
            color: #000;
            font-family: "Segoe UI", Arial, "Helvetica Neue", sans-serif;
            font-size: 12px;
            line-height: 1.35;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .receipt {
            width: {{ $width }}mm;
            min-height: 40mm;
            margin: 16px auto;
            padding: 4mm;
            background: #fff;
            box-shadow: 0 6px 24px rgba(0, 0, 0, .16);
        }

        .r-head { text-align: center; }

        .r-logo {
            width: 38px;
            height: 38px;
            margin: 0 auto 4px;
            border: 2px solid #000;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .r-logo svg { width: 22px; height: 22px; }

        .r-logo-img {
            display: block;
            max-width: 34mm;
            max-height: 20mm;
            width: auto;
            height: auto;
            margin: 0 auto 4px;
        }

        .r-shop {
            font-size: 15px;
            font-weight: 800;
            letter-spacing: .2px;
            text-transform: uppercase;
        }

        .r-sub { font-size: 10.5px; margin-top: 1px; }

        .r-title {
            margin: 8px 0 6px;
            padding: 5px 0;
            border-top: 1.5px dashed #000;
            border-bottom: 1.5px dashed #000;
            text-align: center;
            font-size: 13px;
            font-weight: 800;
            letter-spacing: .8px;
            text-transform: uppercase;
        }

        .r-meta { font-size: 11px; }

        .r-meta-row,
        .r-row {
            display: flex;
            justify-content: space-between;
            gap: 8px;
        }

        .r-meta-row { margin: 2px 0; }
        .r-meta-row span { color: #333; }
        .r-meta-row strong { font-weight: 600; text-align: right; }

        .r-sep {
            border-top: 1px dashed #000;
            margin: 6px 0;
        }

        .r-items {
            width: 100%;
            border-collapse: collapse;
            font-size: 11.5px;
            font-variant-numeric: tabular-nums;
        }

        .r-items th {
            text-align: left;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: .3px;
            border-bottom: 1px solid #000;
            padding: 3px 0;
        }

        .r-items td {
            padding: 4px 0 2px;
            vertical-align: top;
        }

        .r-items .c { text-align: center; width: 12mm; }
        .r-items .r { text-align: right; width: 22mm; white-space: nowrap; }

        .r-item-name { font-weight: 600; }
        .r-item-note {
            font-size: 10px;
            color: #333;
            font-style: italic;
            padding-left: 2px;
        }

        .r-row { font-size: 11.5px; margin: 2px 0; font-variant-numeric: tabular-nums; }

        .r-total {
            margin-top: 4px;
            padding-top: 4px;
            border-top: 1px solid #000;
            font-size: 14px;
            font-weight: 800;
        }

        .r-paid { margin-top: 4px; }

        .r-pill {
            display: inline-block;
            border: 1px solid #000;
            border-radius: 999px;
            padding: 1px 7px;
            font-size: 10px;
            font-weight: 700;
        }

        .r-thanks {
            text-align: center;
            font-size: 11.5px;
            font-weight: 600;
            margin-top: 2px;
        }

        .r-foot {
            text-align: center;
            font-size: 9.5px;
            color: #333;
            margin-top: 3px;
        }

        .r-code {
            text-align: center;
            margin-top: 5px;
            font-family: "Courier New", monospace;
            font-size: 13px;
            letter-spacing: 2px;
            font-weight: 700;
        }

        .r-refund {
            margin: 6px 0;
            padding: 4px 6px;
            border: 1px dashed #b91c1c;
            color: #b91c1c;
            text-align: center;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .5px;
        }

        /* VietQR chuyển khoản in cuối hoá đơn */
        .r-vietqr { text-align: center; }

        .r-vietqr__title {
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .3px;
        }

        .r-vietqr__box {
            width: 34mm;
            max-width: 100%;
            margin: 3px auto 2px;
        }

        .r-vietqr__box svg { display: block; width: 100%; height: auto; }

        .r-vietqr__amount {
            font-size: 15px;
            font-weight: 800;
            font-variant-numeric: tabular-nums;
        }

        .r-vietqr__row {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            font-size: 10.5px;
            margin-top: 1px;
            text-align: left;
        }

        .r-vietqr__row span { color: #333; }
        .r-vietqr__row strong { font-weight: 600; text-align: right; }

        .r-vietqr__note { font-size: 9.5px; color: #333; margin-top: 2px; }

        .r-toolbar {
            width: {{ $width }}mm;
            margin: 16px auto 0;
            display: flex;
            gap: 8px;
            justify-content: center;
        }

        .r-toolbar button,
        .r-toolbar a {
            flex: 1;
            padding: 10px 12px;
            border-radius: 10px;
            border: 1px solid #d6d0c8;
            background: #fff;
            font: inherit;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            text-align: center;
            text-decoration: none;
            color: #111;
        }

        .r-toolbar button.primary {
            background: #b45309;
            border-color: #b45309;
            color: #fff;
        }

        /* Màn hình: chữ dễ đọc tại quầy; khi in vẫn giữ cỡ cho khổ 80mm. */
        @media screen {
            html, body {
                font-size: 13px;
                line-height: 1.45;
            }

            .r-sub { font-size: 11.5px; }
            .r-items { font-size: 12.5px; }
            .r-items th { font-size: 11px; }
            .r-item-note { font-size: 11px; }
            .r-row { font-size: 12.5px; }
            .r-pill { font-size: 11px; }
            .r-thanks { font-size: 12.5px; }
            .r-foot { font-size: 10.5px; }
            .r-refund { font-size: 12px; }
            .r-vietqr__title { font-size: 12px; }
            .r-vietqr__amount { font-size: 17px; }
            .r-vietqr__row { font-size: 12px; }
            .r-vietqr__note { font-size: 11px; }
        }

        @media print {
            html, body {
                width: {{ $width }}mm;
                background: #fff;
            }

            .receipt {
                width: {{ $contentWidth + 8 }}mm;
                margin: 0;
                padding: 2mm 4mm;
                box-shadow: none;
            }

            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="r-toolbar no-print">
        <button type="button" class="primary" onclick="window.print()">
            <svg width="14" height="14" viewBox="0 0 16 16" fill="currentColor" style="vertical-align:-2px"><path d="M5 1.5A1.5 1.5 0 0 1 6.5 0h3A1.5 1.5 0 0 1 11 1.5V3H5V1.5z"/><path d="M3 4h10a2 2 0 0 1 2 2v4h-2v3H5v-3H1V6a2 2 0 0 1 2-2zm2 6v3h6V8H5v2z"/></svg>
            In bill
        </button>
        @if ($public ?? false)
            <button type="button" onclick="window.close()">Đóng</button>
        @else
            <a href="{{ route('order.history') }}">Đơn hôm nay</a>
        @endif
    </div>

    <div class="receipt" id="receipt">
        <div class="r-head">
            @if ($logoUrl)
                <img class="r-logo-img" src="{{ $logoUrl }}" alt="{{ $storeName }}">
            @elseif ($showLogo)
                <div class="r-logo" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 8h13v6a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5V8z"/>
                        <path d="M17 9h1.5a2.5 2.5 0 0 1 0 5H17"/>
                        <path d="M7 4.5c.6-.8.6-1.2 0-2M11 4.5c.6-.8.6-1.2 0-2"/>
                    </svg>
                </div>
            @endif
            <div class="r-shop">{{ $storeName }}</div>
            @if ($receiptHeader)
                <div class="r-sub">{{ $receiptHeader }}</div>
            @endif
            @if ($storeAddress)
                <div class="r-sub">{{ $storeAddress }}</div>
            @endif
            @if ($storePhone)
                <div class="r-sub">ĐT: {{ $storePhone }}</div>
            @endif
            @if ($showTaxCode && $storeTaxCode)
                <div class="r-sub">MST: {{ $storeTaxCode }}</div>
            @endif
        </div>

        <div class="r-title">{{ $prebill ? 'Phiếu tạm tính' : 'Hóa đơn thanh toán' }}</div>

        @if ((float) $order->refunded_amount > 0)
            <div class="r-refund">*** ĐÃ HOÀN TIỀN {{ vnd($order->refunded_amount) }} ***</div>
        @endif

        <div class="r-meta">
            <div class="r-meta-row"><span>Số HĐ</span><strong>{{ $order->code }}</strong></div>
            <div class="r-meta-row"><span>Thời gian</span><strong>{{ $printedAt->format('H:i d/m/Y') }}</strong></div>
            <div class="r-meta-row">
                <span>Hình thức</span>
                <strong>{{ $order->table?->name ?? 'Mang về' }}@if ($order->table?->area) · {{ $order->table->area->name }}@endif</strong>
            </div>
            @if ($order->isOnlineOrder())
                <div class="r-meta-row"><span>Kênh bán</span><strong>{{ $order->channel_label }} · Online</strong></div>
            @endif
            <div class="r-meta-row"><span>Thu ngân</span><strong>{{ $order->creator?->name ?? auth()->user()?->name ?? '—' }}</strong></div>
            @if ($order->customer_name)
                <div class="r-meta-row"><span>Khách hàng</span><strong>{{ $order->customer_name }}</strong></div>
            @endif
            @if ($order->customer_phone)
                <div class="r-meta-row"><span>Điện thoại</span><strong>{{ $order->customer_phone }}</strong></div>
            @endif
        </div>

        <div class="r-sep"></div>

        <table class="r-items">
            <thead>
                <tr>
                    <th>Món</th>
                    <th class="c">SL</th>
                    <th class="r">T.Tiền</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->items as $item)
                    <tr>
                        <td>
                            <div class="r-item-name">{{ $item->name }}</div>
                            @foreach ($item->modifiers as $modifier)
                                <div class="r-item-note">+ {{ $modifier->name }}@if ((float) $modifier->price > 0) ({{ vnd($modifier->price) }})@endif</div>
                            @endforeach
                            @if ($item->note)
                                <div class="r-item-note">* {{ $item->note }}</div>
                            @endif
                        </td>
                        <td class="c">{{ $qty($item->quantity) }}</td>
                        <td class="r">{{ vnd($item->line_total) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="r-sep"></div>

        <div class="r-row"><span>Tạm tính ({{ $order->items->count() }} món)</span><span>{{ vnd($order->subtotal) }}</span></div>
        @if ((float) $order->discount_amount > 0)
            <div class="r-row"><span>Giảm giá</span><span>-{{ vnd($order->discount_amount) }}</span></div>
        @endif
        @if ((float) $order->promotion_discount > 0)
            <div class="r-row">
                <span>KM {{ $order->promotion_code ?: 'khuyến mãi' }}</span>
                <span>-{{ vnd($order->promotion_discount) }}</span>
            </div>
            @if ($order->promotion_name)
                <div class="r-item-note">{{ $order->promotion_name }}</div>
            @endif
        @endif
        @if ((float) $order->points_discount > 0)
            <div class="r-row">
                <span>Điểm thưởng ({{ (int) $order->points_redeemed }} điểm)</span>
                <span>-{{ vnd($order->points_discount) }}</span>
            </div>
        @endif
        @if ($order->vat_label)
            <div class="r-row">
                <span>{{ $order->vat_label }}@if ($order->vat_included) (đã bao gồm)@endif</span>
                <span>{{ $order->vat_included ? vnd($order->vat_amount) : '+'.vnd($order->vat_amount) }}</span>
            </div>
        @endif
        <div class="r-row r-total"><span>TỔNG CỘNG</span><span>{{ vnd($order->total) }}</span></div>

        @if ($prebill)
            <div class="r-paid r-row">
                <span>Trạng thái</span>
                <span class="r-pill">Chưa thanh toán</span>
            </div>
        @else
            <div class="r-paid">
                <div class="r-row"><span>Thanh toán</span><span class="r-pill">{{ $paymentLabel }}</span></div>
                <div class="r-row"><span>Khách đưa</span><span>{{ vnd($order->paid_amount) }}</span></div>
                <div class="r-row"><span>Tiền thừa</span><span>{{ vnd($order->change_amount) }}</span></div>
            </div>
        @endif

        <div class="r-sep"></div>

        @if (! $prebill && $order->customer_id && $order->customer)
            <div class="r-meta">
                <div class="r-meta-row"><span>Điểm tích luỹ</span><strong>+{{ (int) $order->points_earned }} điểm</strong></div>
                <div class="r-meta-row"><span>Số dư điểm</span><strong>{{ number_format((int) $order->customer->points_balance, 0, ',', '.') }} điểm</strong></div>
                <div class="r-meta-row"><span>Hạng thành viên</span><strong>{{ $order->customer->tier_label }}</strong></div>
            </div>
            <div class="r-sep"></div>
        @endif

        @if ($vietQr ?? null)
            <div class="r-vietqr">
                <div class="r-vietqr__title">Quét mã VietQR để chuyển khoản</div>
                <div class="r-vietqr__box" data-vietqr="{{ $vietQr['payload'] }}"></div>
                <div class="r-vietqr__amount">{{ vnd($vietQr['amount']) }}</div>
                <div class="r-vietqr__row">
                    <span>Ngân hàng</span>
                    <strong>{{ $vietQr['bank_name'] ? $vietQr['bank_name'].' · '.$vietQr['bin'] : 'BIN '.$vietQr['bin'] }}</strong>
                </div>
                <div class="r-vietqr__row"><span>Số tài khoản</span><strong>{{ $vietQr['account_no'] }}</strong></div>
                @if ($vietQr['account_name'] !== '')
                    <div class="r-vietqr__row"><span>Chủ tài khoản</span><strong>{{ $vietQr['account_name'] }}</strong></div>
                @endif
                @if ($vietQr['content'] !== '')
                    <div class="r-vietqr__row"><span>Nội dung</span><strong>{{ $vietQr['content'] }}</strong></div>
                @endif
                <div class="r-vietqr__note">Mở ứng dụng ngân hàng và quét mã để chuyển đúng số tiền trên hoá đơn.</div>
            </div>
            <div class="r-sep"></div>
        @endif

        <div class="r-thanks">{{ $receiptFooter }}</div>
        <div class="r-foot">In lúc {{ now()->format('H:i d/m/Y') }}</div>
        <div class="r-code">{{ $order->code }}</div>
    </div>

    @if ($vietQr ?? null)
        <script src="{{ asset('assets/js/qrcode.js') }}?v={{ filemtime(public_path('assets/js/qrcode.js')) }}"></script>
        <script>
            (function () {
                var box = document.querySelector('.r-vietqr__box[data-vietqr]');
                if (!box || !window.qrcode) return;

                try {
                    var qr = qrcode(0, 'M');
                    qr.addData(box.dataset.vietqr);
                    qr.make();
                    // scalable: bỏ width/height cố định để CSS đặt bề rộng theo khổ giấy in.
                    // cellSize 1 + margin 4 = vùng trắng an toàn 4 module quanh mã.
                    box.innerHTML = qr.createSvgTag({
                        cellSize: 1,
                        margin: 4,
                        scalable: true,
                        alt: 'Mã VietQR chuyển khoản',
                    });
                } catch (e) {
                    box.textContent = 'Không tạo được mã QR.';
                }
            })();
        </script>
    @endif

    @if ($autoPrint)
        <script>
            window.addEventListener('load', function () {
                setTimeout(function () { window.print(); }, 350);
            });
        </script>
    @endif
</body>
</html>
