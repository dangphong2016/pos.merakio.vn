@php
    $qty = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',');
    $short = substr($order->code, -4);
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tem ly {{ $order->code }}</title>
    <style>
        @page { size: 40mm 30mm; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; background: #e9e6e1; color: #000; font-family: "Segoe UI", Arial, sans-serif; }
        .label {
            width: 40mm; height: 30mm; padding: 1.6mm 2mm; background: #fff; overflow: hidden;
            display: flex; flex-direction: column; margin: 6mm auto; box-shadow: 0 4px 14px rgba(0,0,0,.15);
            page-break-after: always; break-after: page;
        }
        .label:last-child { page-break-after: auto; break-after: auto; }
        .l-top { display: flex; align-items: baseline; justify-content: space-between; gap: 2mm; border-bottom: .4mm solid #000; padding-bottom: .6mm; }
        .l-code { font-size: 11px; font-weight: 900; letter-spacing: .2px; }
        .l-place { font-size: 9px; font-weight: 800; }
        .l-name { font-size: 10.5px; font-weight: 900; line-height: 1.15; margin-top: .8mm; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .l-mods { font-size: 8.5px; line-height: 1.2; margin-top: .5mm; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
        .l-note { font-size: 8.5px; font-weight: 800; line-height: 1.2; margin-top: .4mm; display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden; }
        .l-foot { margin-top: auto; display: flex; justify-content: space-between; font-size: 7.5px; font-weight: 700; border-top: .3mm dashed #000; padding-top: .5mm; }
        @media print { html, body { background: #fff; } .label { margin: 0; box-shadow: none; } }
    </style>
</head>
<body>
@foreach ($labels as $label)
    @php $item = $label['item']; @endphp
    <div class="label">
        <div class="l-top">
            <span class="l-code">#{{ $short }}</span>
            <span class="l-place">{{ $order->table?->name ?? 'Mang về' }}</span>
        </div>
        <div class="l-name">{{ $item->name }}</div>
        @if ($item->modifiers->isNotEmpty())
            <div class="l-mods">{{ $item->modifiers->map(fn ($m) => $m->name)->implode(' · ') }}</div>
        @endif
        @if ($item->note)
            <div class="l-note">! {{ $item->note }}</div>
        @endif
        <div class="l-foot">
            <span>{{ $printedAt->format('H:i d/m') }}</span>
            <span>
                @if ($label['copies'] > 1){{ $label['copy'] }}/{{ $label['copies'] }} · @endif{{ $qty($item->quantity) }} phần
            </span>
        </div>
    </div>
@endforeach

@if ($autoPrint)
    <script>
        window.addEventListener('load', function () {
            setTimeout(function () { window.print(); }, 350);
        });
    </script>
@endif
</body>
</html>
