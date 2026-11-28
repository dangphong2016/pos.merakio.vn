<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Bật/tắt sao lưu & xuất dữ liệu định kỳ
    |--------------------------------------------------------------------------
    | Tắt bằng BACKUP_ENABLED=false. Lịch chạy nằm trong routes/console.php
    | (giờ chạy lấy từ các biến bên dưới, theo timezone Asia/Ho_Chi_Minh).
    */
    'enabled' => (bool) env('BACKUP_ENABLED', true),

    'schedule' => [
        'backup_at' => env('BACKUP_TIME', '02:30'),
        'export_at' => env('BACKUP_EXPORT_TIME', '03:00'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cấu hình mysqldump
    |--------------------------------------------------------------------------
    | Đường dẫn để trống => tự dò (PATH, rồi các thư mục cài MySQL phổ biến
    | trên Windows). Trên server Linux thường chỉ cần "mysqldump" trong PATH.
    */
    'mysqldump' => env('BACKUP_MYSQLDUMP_PATH', ''),

    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),

    'paths' => [
        'backup' => storage_path('app/backups'),
        'export' => storage_path('app/exports'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Xuất dữ liệu nghiệp vụ ra CSV
    |--------------------------------------------------------------------------
    | Danh sách bảng xuất kèm cột thời gian để lọc theo khoảng ngày.
    */
    'export' => [
        'keep_days' => (int) env('BACKUP_EXPORT_KEEP_DAYS', 30),
        'tables' => [
            'orders' => 'created_at',
            'order_items' => 'created_at',
            'order_refunds' => 'created_at',
            'customer_point_transactions' => 'created_at',
            'stock_movements' => 'created_at',
        ],
        // Giới hạn số dòng mỗi lần ghi để tránh đầy RAM với bảng lớn.
        'chunk' => 1000,
    ],
];
