<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Thông tin cửa hàng in trên hóa đơn
    |--------------------------------------------------------------------------
    | Điền qua .env nếu cần: POS_STORE_NAME, POS_STORE_ADDRESS, POS_STORE_PHONE.
    */
    'store_name' => env('POS_STORE_NAME', 'Siêu Thị Trà Sữa'),

    'store_address' => env('POS_STORE_ADDRESS', ''),

    'store_phone' => env('POS_STORE_PHONE', ''),

    'receipt_footer' => env('POS_RECEIPT_FOOTER', 'Cảm ơn quý khách và hẹn gặp lại!'),

    // Khổ giấy in nhiệt: 80mm (mặc định) hoặc 58mm.
    'receipt_width_mm' => (int) env('POS_RECEIPT_WIDTH_MM', 80),

    /*
    |--------------------------------------------------------------------------
    | Giao diện POS
    |--------------------------------------------------------------------------
    | Bộ giao diện mặc định: light | contrast | dark | pastel | matcha.
    | Có thể đổi trong admin /admin/settings → Giao diện POS.
    */
    'theme' => env('POS_THEME', 'light'),

    'theme_allow_switch' => (bool) env('POS_THEME_ALLOW_SWITCH', true),

    /*
    |--------------------------------------------------------------------------
    | Hạn mức của nhân viên
    |--------------------------------------------------------------------------
    | Nhân viên không phải quản lý chỉ được giảm giá tới mức
    | max(discount_staff_limit_amount, discount_staff_limit_percent % tạm tính).
    | Vượt mức thì cần quản lý/admin duyệt.
    */
    'discount_staff_limit_amount' => (int) env('POS_DISCOUNT_STAFF_LIMIT_AMOUNT', 20000),

    'discount_staff_limit_percent' => (float) env('POS_DISCOUNT_STAFF_LIMIT_PERCENT', 5),

    // Cho phép nhân viên hủy đơn đã có món hay không (mặc định: không).
    'cancel_staff_allowed' => (bool) env('POS_CANCEL_STAFF_ALLOWED', false),

    /*
    |--------------------------------------------------------------------------
    | VAT
    |--------------------------------------------------------------------------
    | Bật/tắt tại Cài đặt → Thuế & phí. Đây là mặc định khi chưa lưu cài đặt.
    | "included" = giá món đã bao gồm VAT: không cộng thêm vào tổng tiền,
    | chỉ tách phần thuế ra để hiển thị và in trên hoá đơn.
    */
    'vat' => [
        'enabled' => (bool) env('POS_VAT_ENABLED', false),
        'rate' => (float) env('POS_VAT_RATE', 8),
        'included' => (bool) env('POS_PRICES_INCLUDE_VAT', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Kho mặc định khi bán hàng
    |--------------------------------------------------------------------------
    | Kho (warehouses.id) mà POS xuất sản phẩm/nguyên liệu vào khi thanh toán
    | thành công và nhập lại khi hoàn trả. Đặt tại Cài đặt → Kho & nguyên liệu.
    | Null = kho đang hoạt động đầu tiên (hành vi cũ).
    */
    'stock' => [
        'default_warehouse_id' => ($v = env('POS_DEFAULT_WAREHOUSE_ID')) !== null && $v !== '' ? (int) $v : null,
        'auto_deduct' => (bool) env('POS_STOCK_AUTO_DEDUCT', true),
    ],
];
