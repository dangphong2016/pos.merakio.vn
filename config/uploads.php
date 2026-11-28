<?php

/*
|--------------------------------------------------------------------------
| Cấu hình lưu trữ ảnh tải lên (sản phẩm, biến thể)
|--------------------------------------------------------------------------
|
| UPLOAD_DIR       Thư mục gốc chứa file tải lên. Có thể là đường dẫn tương
|                  đối theo base_path (mặc định "public/uploads") hoặc tuyệt đối.
| UPLOAD_BASE_URL  URL công khai tương ứng với thư mục trên.
|
| Mỗi loại ảnh có thư mục con và base URL riêng; base URL để trống thì dùng
| UPLOAD_BASE_URL. Đường dẫn lưu trong DB là "<thư mục con>/<tên file>",
| ví dụ "products/20261126-abc123.jpg".
|
*/

return [

    'dir' => env('UPLOAD_DIR', 'public/uploads'),

    'base_url' => rtrim((string) env('UPLOAD_BASE_URL', 'https://dev_admin.sieuthitrasua.vn/uploads'), '/'),

    'products' => [
        'dir' => env('PRODUCT_IMAGE_DIR', 'products'),
        'base_url' => env('PRODUCT_IMAGE_BASE_URL') ?: null,
    ],

    'variants' => [
        'dir' => env('PRODUCT_VARIANT_IMAGE_DIR', 'variants'),
        'base_url' => env('PRODUCT_VARIANT_IMAGE_BASE_URL') ?: null,
    ],

    // Ảnh của module Cấu hình (logo cửa hàng…). Dùng chung UPLOAD_DIR /
    // UPLOAD_BASE_URL, chỉ khác thư mục con và có thể ghi đè base URL riêng.
    'settings' => [
        'dir' => env('SETTING_IMAGE_DIR', 'settings'),
        'base_url' => env('SETTING_IMAGE_BASE_URL') ?: null,
    ],

];
