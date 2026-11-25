@php
    $expected = $expected ?? null;
@endphp
<div class="cash-box"
     x-data="cashCounter(@js($denominations), { expected: {{ $expected === null ? 'null' : (float) $expected }} })">
    @if ($quickFill ?? false)
        <div class="cash-quick">
            <span>Gợi ý nhanh:</span>
            @foreach ([500000 => '500k', 1000000 => '1 triệu', 2000000 => '2 triệu', 5000000 => '5 triệu'] as $amount => $label)
                <button type="button" class="cash-quick__btn" @click="fill({{ $amount }})">{{ $label }}</button>
            @endforeach
            <button type="button" class="cash-quick__btn cash-quick__btn--ghost" @click="clear()">Xóa</button>
        </div>
    @endif

    <div class="cash-rows" role="group" aria-label="Kiểm đếm theo mệnh giá">
        @foreach ($denominations as $denom)
            <div class="cash-row">
                <div class="cash-denom">
                    <span class="cash-denom__note">{{ number_format($denom, 0, ',', '.') }}<small>đ</small></span>
                </div>
                <div class="cash-qty">
                    <button type="button" class="cash-step" @click="step({{ $denom }}, -1)" aria-label="Giảm {{ $denom }}">
                        <i class="bi bi-dash-lg"></i>
                    </button>
                    <input type="number"
                           class="cash-input"
                           name="denominations[{{ $denom }}]"
                           x-model.number="qty[{{ $denom }}]"
                           min="0" max="9999" inputmode="numeric"
                           aria-label="Số tờ mệnh giá {{ $denom }}">
                    <button type="button" class="cash-step" @click="step({{ $denom }}, 1)" aria-label="Tăng {{ $denom }}">
                        <i class="bi bi-plus-lg"></i>
                    </button>
                </div>
                <div class="cash-sub" x-text="shiftMoney({{ $denom }} * (Number(qty[{{ $denom }}]) || 0))">0đ</div>
            </div>
        @endforeach
    </div>

    <div class="cash-total">
        <div class="cash-total__left">
            <span class="cash-total__label">Tổng kiểm đếm</span>
            <span class="cash-total__notes"><span x-text="notes"></span> tờ</span>
        </div>
        <strong class="cash-total__value" x-text="totalText">0đ</strong>
    </div>

    @if ($expected !== null)
        <div class="cash-compare" :class="'is-' + differenceTone">
            <div>
                <span class="cash-compare__label">Hệ thống dự kiến</span>
                <strong>{{ vnd($expected) }}</strong>
            </div>
            <div>
                <span class="cash-compare__label">Chênh lệch</span>
                <strong x-text="(difference > 0 ? '+' : '') + differenceText">0đ</strong>
            </div>
        </div>
    @endif
</div>
