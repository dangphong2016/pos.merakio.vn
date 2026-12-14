<?php

/*
|--------------------------------------------------------------------------
| MaxMind GeoLite2 (IP → thành phố)
|--------------------------------------------------------------------------
|
| Dùng cho Nhật ký hoạt động: mỗi bản ghi lưu kèm thành phố/quốc gia của
| IP người thao tác. File .mmdb nằm ngoài public (storage/geo) vì đây là
| dữ liệu mua bản quyền, không được phép tải công khai.
|
| Cập nhật dữ liệu: tải bản GeoLite2-City mới từ maxmind.com, giải nén và
| ghi đè storage/geo/GeoLite2-City.mmdb (không cần sửa code).
|
*/

return [

    // Đường dẫn file cơ sở dữ liệu MaxMind.
    'database' => env('GEOIP_DATABASE', storage_path('geo/GeoLite2-City.mmdb')),

    // Bật/tắt tra cứu (tắt = bỏ qua, nhật ký vẫn ghi bình thường).
    'enabled' => (bool) env('GEOIP_ENABLED', true),

    // Thời gian cache kết quả theo IP (ngày) — tránh đọc .mmdb lặp lại.
    'cache_days' => (int) env('GEOIP_CACHE_DAYS', 30),

    /*
    |----------------------------------------------------------------------
    | Tên tiếng Việt
    |----------------------------------------------------------------------
    | GeoLite2 chỉ có tên địa danh tiếng Anh (en, de, es, fr, ja, pt-BR,
    | ru, zh-CN). Các bảng dưới đây đổi sang tên tiếng Việt thường dùng;
    | tên không có trong bảng được giữ nguyên như dữ liệu gốc.
    */

    'country_names' => [
        'VN' => 'Việt Nam',
        'US' => 'Hoa Kỳ',
        'GB' => 'Anh',
        'JP' => 'Nhật Bản',
        'KR' => 'Hàn Quốc',
        'CN' => 'Trung Quốc',
        'TW' => 'Đài Loan',
        'HK' => 'Hồng Kông',
        'SG' => 'Singapore',
        'TH' => 'Thái Lan',
        'MY' => 'Malaysia',
        'ID' => 'Indonesia',
        'PH' => 'Philippines',
        'KH' => 'Campuchia',
        'LA' => 'Lào',
        'AU' => 'Úc',
        'CA' => 'Canada',
        'FR' => 'Pháp',
        'DE' => 'Đức',
        'RU' => 'Nga',
        'IN' => 'Ấn Độ',
        'NL' => 'Hà Lan',
        'IT' => 'Ý',
        'ES' => 'Tây Ban Nha',
        'AE' => 'UAE',
    ],

    'city_names' => [
        'Ho Chi Minh City' => 'TP. Hồ Chí Minh',
        'Ho Chi Minh' => 'TP. Hồ Chí Minh',
        'Hanoi' => 'Hà Nội',
        'Ha Noi' => 'Hà Nội',
        'Da Nang' => 'Đà Nẵng',
        'Hai Phong' => 'Hải Phòng',
        'Can Tho' => 'Cần Thơ',
        'Hue' => 'Huế',
        'Vung Tau' => 'Vũng Tàu',
        'Bien Hoa' => 'Biên Hòa',
        'Thu Dau Mot' => 'Thủ Dầu Một',
        'Da Lat' => 'Đà Lạt',
        'Quy Nhon' => 'Quy Nhơn',
        'Buon Ma Thuot' => 'Buôn Ma Thuột',
        'Ha Long' => 'Hạ Long',
        'Thai Nguyen' => 'Thái Nguyên',
        'Thanh Hoa' => 'Thanh Hóa',
        'Nam Dinh' => 'Nam Định',
        'Rach Gia' => 'Rạch Giá',
        'Long Xuyen' => 'Long Xuyên',
        'My Tho' => 'Mỹ Tho',
        'Phan Thiet' => 'Phan Thiết',
        'Ninh Binh' => 'Ninh Bình',
        'Bac Ninh' => 'Bắc Ninh',
        'Hoi An' => 'Hội An',
        'Vinh' => 'Vinh',
        'Pleiku' => 'Pleiku',
    ],

];
