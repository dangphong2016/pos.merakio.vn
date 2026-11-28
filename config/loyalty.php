<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Tích điểm khách hàng thân thiết
    |--------------------------------------------------------------------------
    | Cứ mỗi `amount_per_point` đồng của hoá đơn (sau giảm giá) được 1 điểm cơ
    | bản, nhân với hệ số hạng thành viên. Làm tròn xuống.
    */
    'earn' => [
        'amount_per_point' => (int) env('LOYALTY_AMOUNT_PER_POINT', 10000),
        'rounding' => 'floor',
    ],

    /*
    | Quy đổi điểm khi thanh toán: 1 điểm = `point_value` đồng.
    | Chỉ cho dùng tối đa `max_percent`% giá trị món (trước giảm giá tay/khuyến mãi)
    | và tối thiểu `min_points` điểm mỗi lần.
    */
    'redeem' => [
        'point_value' => (int) env('LOYALTY_POINT_VALUE', 1000),
        'min_points' => (int) env('LOYALTY_MIN_REDEEM', 10),
        'max_percent' => (int) env('LOYALTY_MAX_REDEEM_PERCENT', 50),
    ],

    /*
    | Hết hạn điểm: khách không phát sinh đơn mua hàng trong `months` tháng thì
    | toàn bộ điểm còn lại bị đưa về 0 (ghi giao dịch "expire"). Cron chạy hằng
    | ngày bằng lệnh loyalty:expire-points. Đặt enabled=false để tắt.
    */
    'expiry' => [
        'enabled' => (bool) env('LOYALTY_EXPIRY_ENABLED', true),
        'months' => (int) env('LOYALTY_EXPIRY_MONTHS', 12),
    ],

    /*
    | Hạng thành viên theo tổng chi tiêu luỹ kế (VND). Hệ số nhân điểm thưởng
    | áp dụng cho lần tích điểm kế tiếp. Thứ tự từ thấp đến cao.
    */
    'tiers' => [
        'new' => [
            'label' => 'Mới',
            'icon' => 'bi-person',
            'color' => '#6b7280',
            'min_spent' => 0,
            'multiplier' => 1.0,
        ],
        'silver' => [
            'label' => 'Bạc',
            'icon' => 'bi-award',
            'color' => '#64748b',
            'min_spent' => 2000000,
            'multiplier' => 1.2,
        ],
        'gold' => [
            'label' => 'Vàng',
            'icon' => 'bi-star',
            'color' => '#b45309',
            'min_spent' => 10000000,
            'multiplier' => 1.5,
        ],
        'diamond' => [
            'label' => 'Kim cương',
            'icon' => 'bi-gem',
            'color' => '#4f46e5',
            'min_spent' => 30000000,
            'multiplier' => 2.0,
        ],
    ],
];
