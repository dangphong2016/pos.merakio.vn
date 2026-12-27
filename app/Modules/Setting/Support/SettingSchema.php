<?php

namespace App\Modules\Setting\Support;

/**
 * Danh mục cấu hình của POS.
 *
 * Mỗi nhóm (group) là một tab trong màn hình /admin/settings. Mỗi trường có
 * kiểu dữ liệu, giá trị mặc định và (tuỳ chọn) đường dẫn config sẽ được ghi
 * đè lúc boot, nhờ vậy code cũ dùng config('pos.*'), config('loyalty.*')...
 * tự động nhận giá trị mới mà không phải sửa chỗ gọi.
 *
 * Muốn thêm cấu hình mới: thêm một phần tử vào groups() bên dưới. Không cần
 * migration, không cần sửa view.
 */
final class SettingSchema
{
    public const TYPE_TEXT = 'text';

    public const TYPE_TEXTAREA = 'textarea';

    public const TYPE_EMAIL = 'email';

    public const TYPE_TEL = 'tel';

    public const TYPE_URL = 'url';

    public const TYPE_NUMBER = 'number';

    public const TYPE_MONEY = 'money';

    public const TYPE_PERCENT = 'percent';

    public const TYPE_TIME = 'time';

    public const TYPE_SELECT = 'select';

    public const TYPE_TOGGLE = 'toggle';

    public const TYPE_IMAGE = 'image';

    /** @return array<string, array{title: string, icon: string, desc: string, fields: array<int, array<string, mixed>>}> */
    public static function groups(): array
    {
        return [
            'store' => [
                'title' => 'Cửa hàng',
                'icon' => 'bi-shop',
                'desc' => 'Thông tin in trên hoá đơn, phiếu bếp và hiển thị ở góc trái thanh trên.',
                'fields' => [
                    [
                        'key' => 'store_name', 'label' => 'Tên cửa hàng', 'type' => self::TYPE_TEXT,
                        'default' => 'Siêu Thị Trà Sữa', 'required' => true, 'maxlength' => 120,
                        'hint' => 'Tên ngắn hiển thị trên thanh trên và hoá đơn.', 'col' => 'col-md-6',
                        'config' => 'pos.store_name',
                    ],
                    [
                        'key' => 'store_legal_name', 'label' => 'Tên pháp lý / xuất hoá đơn', 'type' => self::TYPE_TEXT,
                        'maxlength' => 190, 'col' => 'col-md-6',
                        'hint' => 'Tên đầy đủ dùng khi xuất hoá đơn VAT (nếu có).',
                    ],
                    [
                        'key' => 'store_tax_code', 'label' => 'Mã số thuế', 'type' => self::TYPE_TEXT,
                        'maxlength' => 30, 'col' => 'col-md-4',
                    ],
                    [
                        'key' => 'store_phone', 'label' => 'Số điện thoại', 'type' => self::TYPE_TEL,
                        'maxlength' => 30, 'col' => 'col-md-4', 'config' => 'pos.store_phone',
                    ],
                    [
                        'key' => 'store_email', 'label' => 'Email liên hệ', 'type' => self::TYPE_EMAIL,
                        'maxlength' => 150, 'col' => 'col-md-4',
                    ],
                    [
                        'key' => 'store_address', 'label' => 'Địa chỉ', 'type' => self::TYPE_TEXT,
                        'maxlength' => 255, 'col' => 'col-12', 'config' => 'pos.store_address',
                    ],
                    [
                        'key' => 'store_website', 'label' => 'Website / fanpage', 'type' => self::TYPE_URL,
                        'maxlength' => 190, 'col' => 'col-md-6',
                    ],
                    [
                        'key' => 'store_logo', 'label' => 'Logo cửa hàng', 'type' => self::TYPE_IMAGE,
                        'col' => 'col-md-6', 'hint' => 'PNG/JPG/WEBP tối đa 4MB. Dùng cho thanh trên và hoá đơn.',
                    ],
                    [
                        'key' => 'store_open_time', 'label' => 'Giờ mở cửa', 'type' => self::TYPE_TIME,
                        'default' => '07:00', 'col' => 'col-6 col-md-3',
                    ],
                    [
                        'key' => 'store_close_time', 'label' => 'Giờ đóng cửa', 'type' => self::TYPE_TIME,
                        'default' => '22:30', 'col' => 'col-6 col-md-3',
                    ],
                    [
                        'key' => 'store_timezone', 'label' => 'Múi giờ', 'type' => self::TYPE_SELECT,
                        'default' => 'Asia/Ho_Chi_Minh', 'col' => 'col-6 col-md-3',
                        'options' => [
                            'Asia/Ho_Chi_Minh' => 'Việt Nam (GMT+7)',
                            'Asia/Bangkok' => 'Bangkok (GMT+7)',
                            'Asia/Singapore' => 'Singapore (GMT+8)',
                        ],
                    ],
                    [
                        'key' => 'store_currency', 'label' => 'Tiền tệ', 'type' => self::TYPE_SELECT,
                        'default' => 'VND', 'col' => 'col-6 col-md-3',
                        'options' => ['VND' => 'VND — Việt Nam đồng'],
                    ],
                ],
            ],

            'receipt' => [
                'title' => 'Hoá đơn & máy in',
                'icon' => 'bi-receipt',
                'desc' => 'Khổ giấy in nhiệt, nội dung cuối hoá đơn và hành vi in tự động.',
                'fields' => [
                    [
                        'key' => 'receipt_width_mm', 'label' => 'Khổ giấy in', 'type' => self::TYPE_SELECT,
                        'default' => '80', 'col' => 'col-md-4', 'config' => 'pos.receipt_width_mm',
                        'options' => ['80' => '80mm (mặc định)', '58' => '58mm (máy in mini)'],
                    ],
                    [
                        'key' => 'receipt_copies', 'label' => 'Số liên in', 'type' => self::TYPE_NUMBER,
                        'default' => '1', 'min' => 1, 'max' => 3, 'col' => 'col-md-4',
                    ],
                    [
                        'key' => 'receipt_invoice_prefix', 'label' => 'Tiền tố mã hoá đơn', 'type' => self::TYPE_TEXT,
                        'default' => 'HD', 'maxlength' => 10, 'col' => 'col-md-4',
                        'hint' => 'Ví dụ HD → HD251128-0001.',
                    ],
                    [
                        'key' => 'receipt_header', 'label' => 'Dòng tiêu đề thêm', 'type' => self::TYPE_TEXT,
                        'maxlength' => 190, 'col' => 'col-12', 'hint' => 'In ngay dưới tên cửa hàng (chi nhánh, hotline…).',
                    ],
                    [
                        'key' => 'receipt_footer', 'label' => 'Lời cảm ơn cuối hoá đơn', 'type' => self::TYPE_TEXTAREA,
                        'default' => 'Cảm ơn quý khách và hẹn gặp lại!', 'maxlength' => 255, 'col' => 'col-12',
                        'config' => 'pos.receipt_footer',
                    ],
                    [
                        'key' => 'receipt_show_logo', 'label' => 'In logo trên hoá đơn', 'type' => self::TYPE_TOGGLE,
                        'default' => '1', 'col' => 'col-sm-6 col-lg-4',
                    ],
                    [
                        'key' => 'receipt_show_tax_code', 'label' => 'In mã số thuế', 'type' => self::TYPE_TOGGLE,
                        'default' => '0', 'col' => 'col-sm-6 col-lg-4',
                    ],
                    [
                        'key' => 'receipt_show_cashier', 'label' => 'In tên thu ngân', 'type' => self::TYPE_TOGGLE,
                        'default' => '1', 'col' => 'col-sm-6 col-lg-4',
                    ],
                    [
                        'key' => 'receipt_show_customer', 'label' => 'In tên khách hàng', 'type' => self::TYPE_TOGGLE,
                        'default' => '1', 'col' => 'col-sm-6 col-lg-4',
                    ],
                    [
                        'key' => 'receipt_auto_print', 'label' => 'Tự mở hộp thoại in sau khi thanh toán',
                        'type' => self::TYPE_TOGGLE, 'default' => '0', 'col' => 'col-sm-6 col-lg-4',
                    ],
                    [
                        'key' => 'receipt_kitchen_ticket', 'label' => 'In phiếu bếp khi gửi món',
                        'type' => self::TYPE_TOGGLE, 'default' => '1', 'col' => 'col-sm-6 col-lg-4',
                    ],
                    [
                        'key' => 'receipt_printer_name', 'label' => 'Tên máy in mặc định', 'type' => self::TYPE_TEXT,
                        'maxlength' => 120, 'col' => 'col-md-6',
                        'hint' => 'Tên máy in trong Windows (dùng cho phần mềm in cục bộ).',
                    ],
                ],
            ],

            'sales' => [
                'title' => 'Bán hàng',
                'icon' => 'bi-cash-coin',
                'desc' => 'Hạn mức giảm giá của nhân viên, quy tắc màn hình bán hàng và tiền mặt nhanh.',
                'fields' => [
                    [
                        'key' => 'discount_staff_limit_amount', 'label' => 'Mức giảm tối đa cho nhân viên', 'type' => self::TYPE_MONEY,
                        'default' => '20000', 'min' => 0, 'col' => 'col-md-6',
                        'hint' => 'Nhân viên được giảm tối đa theo số tiền này (hoặc theo % bên cạnh, lấy mức cao hơn).',
                        'config' => 'pos.discount_staff_limit_amount',
                    ],
                    [
                        'key' => 'discount_staff_limit_percent', 'label' => 'Hoặc theo % tạm tính', 'type' => self::TYPE_PERCENT,
                        'default' => '5', 'min' => 0, 'max' => 100, 'col' => 'col-md-6',
                        'config' => 'pos.discount_staff_limit_percent',
                    ],
                    [
                        'key' => 'cancel_staff_allowed', 'label' => 'Cho phép nhân viên huỷ đơn đã có món',
                        'type' => self::TYPE_TOGGLE, 'default' => '0', 'col' => 'col-md-6',
                        'hint' => 'Tắt (khuyến nghị): nhân viên phải nhờ quản lý huỷ.', 'config' => 'pos.cancel_staff_allowed',
                    ],
                    [
                        'key' => 'require_customer_phone', 'label' => 'Bắt buộc nhập SĐT khách khi thanh toán',
                        'type' => self::TYPE_TOGGLE, 'default' => '0', 'col' => 'col-md-6',
                    ],
                    [
                        'key' => 'pos_items_per_page', 'label' => 'Số món mỗi trang trên lưới bán hàng',
                        'type' => self::TYPE_NUMBER, 'default' => '24', 'min' => 8, 'max' => 96, 'col' => 'col-md-4',
                    ],
                    [
                        'key' => 'pos_idle_timeout_minutes', 'label' => 'Tự khoá màn hình sau (phút)',
                        'type' => self::TYPE_NUMBER, 'default' => '0', 'min' => 0, 'max' => 240, 'col' => 'col-md-4',
                        'hint' => '0 = không tự khoá.',
                    ],
                    [
                        'key' => 'pos_default_channel', 'label' => 'Kênh bán mặc định', 'type' => self::TYPE_SELECT,
                        'default' => 'dine_in', 'col' => 'col-md-4',
                        'options' => [
                            'dine_in' => 'Tại quán',
                            'takeaway' => 'Mang đi',
                            'grabfood' => 'GrabFood',
                            'shopeefood' => 'ShopeeFood',
                            'befood' => 'BeFood',
                        ],
                    ],
                    [
                        'key' => 'pos_cash_denominations', 'label' => 'Mệnh giá tiền mặt nhanh', 'type' => self::TYPE_TEXT,
                        'default' => '1000,2000,5000,10000,20000,50000,100000,200000,500000', 'col' => 'col-12',
                        'hint' => 'Danh sách mệnh giá cách nhau dấu phẩy; hiện thành nút bấm nhanh ở màn hình thanh toán.',
                    ],
                    [
                        'key' => 'vietqr_enabled', 'label' => 'Bật mã VietQR chuyển khoản',
                        'type' => self::TYPE_TOGGLE, 'default' => '1', 'col' => 'col-12',
                        'hint' => 'Hoá đơn đã thanh toán in kèm mã VietQR đúng số tiền; hộp thoại Thanh toán → Chuyển khoản cũng hiện mã động theo tổng tiền của đơn. Cần điền Mã BIN và Số tài khoản thụ hưởng bên dưới thì mã mới xuất hiện.',
                    ],
                    [
                        'key' => 'vietqr_bank_bin', 'label' => 'Mã BIN ngân hàng thụ hưởng', 'type' => self::TYPE_TEXT,
                        'maxlength' => 6, 'col' => 'col-md-4', 'digits_only' => true, 'rules' => ['digits:6'],
                        'hint' => 'Mã BIN gồm 6 số. Ví dụ: Vietcombank 970436 · VietinBank 970415 · BIDV 970418 · Techcombank 970407 · MB Bank 970422 · ACB 970416 · Sacombank 970403 · VPBank 970432 · TPBank 970423 · Agribank 970405.',
                    ],
                    [
                        'key' => 'vietqr_account_no', 'label' => 'Số tài khoản thụ hưởng', 'type' => self::TYPE_TEXT,
                        'maxlength' => 19, 'col' => 'col-md-4', 'no_spaces' => true, 'rules' => ['regex:/^[A-Za-z0-9]+$/'],
                        'hint' => 'Chỉ gồm chữ và số, không dấu cách (tối đa 19 ký tự).',
                    ],
                    [
                        'key' => 'vietqr_account_name', 'label' => 'Tên chủ tài khoản thụ hưởng', 'type' => self::TYPE_TEXT,
                        'maxlength' => 50, 'col' => 'col-md-4', 'uppercase_ascii' => true,
                        'hint' => 'Viết không dấu — hệ thống tự chuyển thành chữ in hoa. Ví dụ: NGUYEN VAN A.',
                    ],
                    [
                        'key' => 'pos_sound_enabled', 'label' => 'Bật âm thanh thông báo', 'type' => self::TYPE_TOGGLE,
                        'default' => '1', 'col' => 'col-sm-6 col-lg-4',
                    ],
                    [
                        'key' => 'offline_mode_enabled', 'label' => 'Bật chế độ bán hàng khi mất mạng',
                        'type' => self::TYPE_TOGGLE, 'default' => '1', 'col' => 'col-sm-6 col-lg-4',
                        'hint' => 'Lưu tạm thao tác trên máy và tự đồng bộ khi có Wi-Fi.',
                    ],
                ],
            ],

            'tax' => [
                'title' => 'Thuế & phí',
                'icon' => 'bi-percent',
                'desc' => 'Cấu hình VAT và phí phục vụ. Chỉ ảnh hưởng khi bật tương ứng.',
                'fields' => [
                    [
                        'key' => 'vat_enabled', 'label' => 'Áp dụng VAT', 'type' => self::TYPE_TOGGLE,
                        'default' => '0', 'col' => 'col-md-4', 'config' => 'pos.vat.enabled',
                    ],
                    [
                        'key' => 'vat_rate', 'label' => 'Thuế suất VAT', 'type' => self::TYPE_PERCENT,
                        'default' => '8', 'min' => 0, 'max' => 100, 'col' => 'col-md-4', 'config' => 'pos.vat.rate',
                    ],
                    [
                        'key' => 'prices_include_vat', 'label' => 'Giá món đã bao gồm VAT',
                        'type' => self::TYPE_TOGGLE, 'default' => '1', 'col' => 'col-md-4', 'config' => 'pos.vat.included',
                    ],
                    [
                        'key' => 'service_charge_enabled', 'label' => 'Áp dụng phí phục vụ',
                        'type' => self::TYPE_TOGGLE, 'default' => '0', 'col' => 'col-md-4',
                    ],
                    [
                        'key' => 'service_charge_rate', 'label' => 'Tỷ lệ phí phục vụ', 'type' => self::TYPE_PERCENT,
                        'default' => '5', 'min' => 0, 'max' => 100, 'col' => 'col-md-4',
                    ],
                    [
                        'key' => 'service_charge_label', 'label' => 'Tên hiển thị của phí', 'type' => self::TYPE_TEXT,
                        'default' => 'Phí phục vụ', 'maxlength' => 60, 'col' => 'col-md-4',
                    ],
                ],
            ],

            'loyalty' => [
                'title' => 'Tích điểm',
                'icon' => 'bi-coin',
                'desc' => 'Cách quy đổi điểm, mức dùng tối đa và hạn điểm. Áp dụng ngay vào màn hình bán hàng.',
                'fields' => [
                    [
                        'key' => 'loyalty_enabled', 'label' => 'Bật tích điểm khách hàng', 'type' => self::TYPE_TOGGLE,
                        'default' => '1', 'col' => 'col-md-6',
                    ],
                    [
                        'key' => 'loyalty_earn_amount_per_point', 'label' => 'Số tiền để được 1 điểm', 'type' => self::TYPE_MONEY,
                        'default' => '10000', 'min' => 1000, 'col' => 'col-md-6',
                        'hint' => 'Ví dụ 10.000đ hoá đơn = 1 điểm (nhân hệ số hạng thành viên).',
                        'config' => 'loyalty.earn.amount_per_point',
                    ],
                    [
                        'key' => 'loyalty_point_value', 'label' => 'Giá trị 1 điểm khi đổi', 'type' => self::TYPE_MONEY,
                        'default' => '1000', 'min' => 0, 'col' => 'col-md-4',
                        'config' => 'loyalty.redeem.point_value',
                    ],
                    [
                        'key' => 'loyalty_min_redeem_points', 'label' => 'Số điểm tối thiểu mỗi lần đổi',
                        'type' => self::TYPE_NUMBER, 'default' => '10', 'min' => 1, 'col' => 'col-md-4',
                        'config' => 'loyalty.redeem.min_points',
                    ],
                    [
                        'key' => 'loyalty_max_redeem_percent', 'label' => 'Được đổi tối đa (% hoá đơn)',
                        'type' => self::TYPE_PERCENT, 'default' => '50', 'min' => 0, 'max' => 100, 'col' => 'col-md-4',
                        'config' => 'loyalty.redeem.max_percent',
                    ],
                    [
                        'key' => 'loyalty_expiry_enabled', 'label' => 'Tự hết hạn điểm khi khách lâu không mua',
                        'type' => self::TYPE_TOGGLE, 'default' => '1', 'col' => 'col-md-6',
                        'config' => 'loyalty.expiry.enabled',
                    ],
                    [
                        'key' => 'loyalty_expiry_months', 'label' => 'Số tháng không mua thì hết điểm',
                        'type' => self::TYPE_NUMBER, 'default' => '12', 'min' => 1, 'max' => 120, 'col' => 'col-md-6',
                        'config' => 'loyalty.expiry.months',
                    ],
                ],
            ],

            'stock' => [
                'title' => 'Kho & nguyên liệu',
                'icon' => 'bi-box-seam',
                'desc' => 'Ngưỡng cảnh báo tồn kho và quy tắc trừ kho khi bán hàng.',
                'fields' => [
                    [
                        'key' => 'stock_default_warehouse_id', 'label' => 'Kho mặc định của POS', 'type' => self::TYPE_SELECT,
                        'col' => 'col-12', 'config' => 'pos.stock.default_warehouse_id',
                        'options_provider' => 'warehouses', 'empty_option' => 'Tự động — kho đang hoạt động đầu tiên',
                        'hint' => 'Khi bán hàng thành công, sản phẩm bán trực tiếp và nguyên liệu trong công thức sẽ xuất từ kho này (ghi vào lịch sử kho). Hoàn trả đơn cũng nhập lại vào kho này. Để trống nếu hệ thống tự chọn kho đang hoạt động đầu tiên.',
                    ],
                    [
                        'key' => 'stock_low_threshold_percent', 'label' => 'Ngưỡng cảnh báo sắp hết (%)',
                        'type' => self::TYPE_PERCENT, 'default' => '20', 'min' => 0, 'max' => 100, 'col' => 'col-md-4',
                        'hint' => 'Tồn kho thấp hơn % này so với định mức sẽ được đánh dấu "sắp hết".',
                    ],
                    [
                        'key' => 'stock_allow_negative', 'label' => 'Cho phép tồn kho âm', 'type' => self::TYPE_TOGGLE,
                        'default' => '0', 'col' => 'col-md-4',
                    ],
                    [
                        'key' => 'stock_auto_deduct', 'label' => 'Tự trừ kho khi thanh toán', 'type' => self::TYPE_TOGGLE,
                        'default' => '1', 'col' => 'col-md-4', 'config' => 'pos.stock.auto_deduct',
                    ],
                    [
                        'key' => 'stock_check_before_order', 'label' => 'Cảnh báo khi thêm món vượt tồn kho',
                        'type' => self::TYPE_TOGGLE, 'default' => '1', 'col' => 'col-md-6',
                    ],
                    [
                        'key' => 'stock_receipt_prefix', 'label' => 'Tiền tố phiếu nhập', 'type' => self::TYPE_TEXT,
                        'default' => 'PN', 'maxlength' => 10, 'col' => 'col-md-3',
                    ],
                    [
                        'key' => 'stock_issue_prefix', 'label' => 'Tiền tố phiếu xuất', 'type' => self::TYPE_TEXT,
                        'default' => 'PX', 'maxlength' => 10, 'col' => 'col-md-3',
                    ],
                ],
            ],

            'theme' => [
                'title' => 'Giao diện POS',
                'icon' => 'bi-palette',
                'desc' => 'Chọn bộ giao diện áp dụng cho toàn bộ màn hình POS, bếp và trang cấu hình.',
                'fields' => [
                    [
                        'key' => 'pos_theme', 'label' => 'Bộ giao diện POS', 'type' => self::TYPE_SELECT,
                        'default' => 'light', 'col' => 'col-md-6', 'config' => 'pos.theme',
                        'options' => [
                            'light' => 'Sáng — Nâu trà sữa (mặc định)',
                            'contrast' => 'Tương phản cao',
                            'dark' => 'Tối — Ca đêm',
                            'pastel' => 'Hồng đào — Pastel',
                            'matcha' => 'Matcha — Xanh trà',
                        ],
                        'hint' => 'Lưu cấu hình là áp dụng ngay cho mọi máy POS ở lần tải trang kế tiếp. Giao diện cũ trên từng máy sẽ được thay thế.',
                    ],
                    [
                        'key' => 'pos_theme_allow_switch', 'label' => 'Cho phép nhân viên tự đổi giao diện trên máy',
                        'type' => self::TYPE_TOGGLE, 'default' => '1', 'col' => 'col-md-6',
                        'config' => 'pos.theme_allow_switch',
                        'hint' => 'Tắt để khoá giao diện theo cấu hình chung; nút đổi giao diện trên thanh POS sẽ bị ẩn.',
                    ],
                ],
            ],

            'system' => [
                'title' => 'Vận hành',
                'icon' => 'bi-gear',
                'desc' => 'Sao lưu, xuất dữ liệu và thời gian lưu nhật ký hoạt động.',
                'fields' => [
                    [
                        'key' => 'backup_enabled', 'label' => 'Bật sao lưu tự động hằng ngày', 'type' => self::TYPE_TOGGLE,
                        'default' => '1', 'col' => 'col-md-4', 'config' => 'backup.enabled',
                    ],
                    [
                        'key' => 'backup_keep_days', 'label' => 'Giữ bản sao lưu (ngày)', 'type' => self::TYPE_NUMBER,
                        'default' => '14', 'min' => 1, 'max' => 365, 'col' => 'col-md-4',
                        'config' => 'backup.keep_days',
                    ],
                    [
                        'key' => 'backup_export_keep_days', 'label' => 'Giữ file CSV xuất dữ liệu (ngày)',
                        'type' => self::TYPE_NUMBER, 'default' => '30', 'min' => 1, 'max' => 365, 'col' => 'col-md-4',
                        'config' => 'backup.export.keep_days',
                    ],
                    [
                        'key' => 'activity_log_keep_days', 'label' => 'Lưu nhật ký hoạt động (ngày)',
                        'type' => self::TYPE_NUMBER, 'default' => '0', 'min' => 0, 'max' => 3650, 'col' => 'col-md-4',
                        'hint' => '0 = giữ toàn bộ lịch sử.',
                    ],
                ],
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> key => field */
    public static function fields(?string $group = null): array
    {
        $fields = [];

        foreach (self::groups() as $groupKey => $definition) {
            if ($group !== null && $groupKey !== $group) {
                continue;
            }

            foreach ($definition['fields'] as $field) {
                $fields[$field['key']] = $field + ['group' => $groupKey];
            }
        }

        return $fields;
    }

    /** @return array<string, mixed>|null */
    public static function field(string $key): ?array
    {
        return self::fields()[$key] ?? null;
    }

    /**
     * Chia trường của một nhóm thành các khối nội dung để form dễ đọc.
     * Trường không được khai báo sẽ rơi vào khối "Khác".
     *
     * @return array<string, array{title: string, desc: string, keys: array<int, string>}>
     */
    public static function sectionsFor(string $group): array
    {
        $definitions = [
            'store' => [
                'contact' => [
                    'title' => 'Thông tin cửa hàng',
                    'desc' => 'Tên, mã số thuế và kênh liên hệ hiển thị trên hoá đơn, phiếu bếp.',
                    'keys' => ['store_name', 'store_legal_name', 'store_tax_code', 'store_phone', 'store_email', 'store_address', 'store_website'],
                ],
                'brand' => [
                    'title' => 'Nhận diện thương hiệu',
                    'desc' => 'Logo dùng ở thanh trên và đầu hoá đơn.',
                    'keys' => ['store_logo'],
                ],
                'hours' => [
                    'title' => 'Giờ hoạt động',
                    'desc' => 'Khung giờ và múi giờ dùng cho ca làm, báo cáo.',
                    'keys' => ['store_open_time', 'store_close_time', 'store_timezone', 'store_currency'],
                ],
            ],
            'receipt' => [
                'paper' => [
                    'title' => 'Mẫu hoá đơn',
                    'desc' => 'Khổ giấy, số liên và nội dung tiêu đề.',
                    'keys' => ['receipt_width_mm', 'receipt_copies', 'receipt_invoice_prefix', 'receipt_header', 'receipt_footer'],
                ],
                'content' => [
                    'title' => 'Nội dung in',
                    'desc' => 'Chọn thông tin xuất hiện trên hoá đơn khách.',
                    'keys' => ['receipt_show_logo', 'receipt_show_tax_code', 'receipt_show_cashier', 'receipt_show_customer'],
                ],
                'printing' => [
                    'title' => 'Hành vi in',
                    'desc' => 'Tự động hoá việc in hoá đơn và phiếu bếp.',
                    'keys' => ['receipt_auto_print', 'receipt_kitchen_ticket', 'receipt_printer_name'],
                ],
            ],
            'sales' => [
                'discount' => [
                    'title' => 'Giảm giá & quyền hạn',
                    'desc' => 'Mức giảm tối đa của nhân viên và quyền huỷ đơn.',
                    'keys' => ['discount_staff_limit_amount', 'discount_staff_limit_percent', 'cancel_staff_allowed'],
                ],
                'screen' => [
                    'title' => 'Màn hình bán hàng',
                    'desc' => 'Hiển thị lưới món, kênh mặc định và chế độ mất mạng.',
                    'keys' => ['pos_items_per_page', 'pos_idle_timeout_minutes', 'pos_default_channel', 'pos_sound_enabled', 'offline_mode_enabled'],
                ],
                'payment' => [
                    'title' => 'Thanh toán',
                    'desc' => 'Quy tắc thu tiền, mệnh giá bấm nhanh và mã VietQR in trên hoá đơn.',
                    'keys' => [
                        'require_customer_phone', 'pos_cash_denominations',
                        'vietqr_enabled', 'vietqr_bank_bin', 'vietqr_account_no', 'vietqr_account_name',
                    ],
                ],
            ],
            'tax' => [
                'vat' => [
                    'title' => 'Thuế giá trị gia tăng',
                    'desc' => 'Bật VAT và cách tính trên giá món.',
                    'keys' => ['vat_enabled', 'vat_rate', 'prices_include_vat'],
                ],
                'service' => [
                    'title' => 'Phí phục vụ',
                    'desc' => 'Phụ phí cộng thêm vào hoá đơn (nếu có).',
                    'keys' => ['service_charge_enabled', 'service_charge_rate', 'service_charge_label'],
                ],
            ],
            'loyalty' => [
                'earn' => [
                    'title' => 'Quy đổi điểm',
                    'desc' => 'Cách tích điểm và giới hạn dùng điểm khi thanh toán.',
                    'keys' => ['loyalty_enabled', 'loyalty_earn_amount_per_point', 'loyalty_point_value', 'loyalty_min_redeem_points', 'loyalty_max_redeem_percent'],
                ],
                'expiry' => [
                    'title' => 'Hạn sử dụng điểm',
                    'desc' => 'Tự động hết hạn điểm của khách lâu không mua hàng.',
                    'keys' => ['loyalty_expiry_enabled', 'loyalty_expiry_months'],
                ],
            ],
            'stock' => [
                'alerts' => [
                    'title' => 'Cảnh báo tồn kho',
                    'desc' => 'Ngưỡng sắp hết và quy tắc khi thêm món.',
                    'keys' => ['stock_low_threshold_percent', 'stock_allow_negative', 'stock_check_before_order'],
                ],
                'flow' => [
                    'title' => 'Kho bán hàng & chứng từ',
                    'desc' => 'Kho xuất khi bán, tự trừ kho và tiền tố phiếu nhập/xuất.',
                    'keys' => ['stock_default_warehouse_id', 'stock_auto_deduct', 'stock_receipt_prefix', 'stock_issue_prefix'],
                ],
            ],
            'theme' => [
                'appearance' => [
                    'title' => 'Bộ giao diện POS',
                    'desc' => 'Chọn bộ màu áp dụng cho màn hình bán hàng, bếp và trang cấu hình.',
                    'keys' => ['pos_theme'],
                ],
                'switch' => [
                    'title' => 'Quyền đổi giao diện',
                    'desc' => 'Cho phép từng máy tự chọn giao diện khác với cấu hình chung.',
                    'keys' => ['pos_theme_allow_switch'],
                ],
            ],
            'system' => [
                'backup' => [
                    'title' => 'Sao lưu & xuất dữ liệu',
                    'desc' => 'Bản sao lưu hằng ngày và file CSV xuất dữ liệu.',
                    'keys' => ['backup_enabled', 'backup_keep_days', 'backup_export_keep_days'],
                ],
                'logs' => [
                    'title' => 'Nhật ký hoạt động',
                    'desc' => 'Thời gian lưu lịch sử thao tác của nhân viên.',
                    'keys' => ['activity_log_keep_days'],
                ],
            ],
        ];

        $sections = [];
        $known = [];
        $fields = self::fields($group);

        foreach ($definitions[$group] ?? [] as $key => $section) {
            $keys = array_values(array_filter($section['keys'], fn ($fieldKey) => isset($fields[$fieldKey])));

            if ($keys === []) {
                continue;
            }

            $known = array_merge($known, $keys);
            $sections[$key] = [
                'title' => $section['title'],
                'desc' => $section['desc'],
                'keys' => $keys,
            ];
        }

        $rest = array_values(array_diff(array_keys($fields), $known));

        if ($rest !== []) {
            $sections['other'] = [
                'title' => 'Khác',
                'desc' => 'Các thiết lập bổ sung.',
                'keys' => $rest,
            ];
        }

        return $sections;
    }

    /** @return array<string, mixed> */
    public static function rulesFor(string $group): array
    {
        $rules = [];

        foreach (self::fields($group) as $key => $field) {
            $rules[$key] = self::rulesForField($field);
        }

        return $rules;
    }

    /** @return array<int, string> */
    private static function rulesForField(array $field): array
    {
        $required = ! empty($field['required']);
        $rules = [];

        $rules[] = match (true) {
            $required => 'required',
            default => 'nullable',
        };

        switch ($field['type']) {
            case self::TYPE_TOGGLE:
                $rules[] = 'in:0,1';
                break;

            case self::TYPE_NUMBER:
                $rules[] = 'integer';
                break;

            case self::TYPE_MONEY:
                $rules[] = 'integer';
                $rules[] = 'min:0';
                break;

            case self::TYPE_PERCENT:
                $rules[] = 'numeric';
                $rules[] = 'between:0,100';
                break;

            case self::TYPE_EMAIL:
                $rules[] = 'email';
                $rules[] = 'max:150';
                break;

            case self::TYPE_URL:
                $rules[] = 'url';
                $rules[] = 'max:190';
                break;

            case self::TYPE_TIME:
                $rules[] = 'date_format:H:i';
                break;

            case self::TYPE_SELECT:
                if (! empty($field['options_provider'])) {
                    $rules[] = 'integer';
                    $rules[] = 'exists:'.self::tableForOptionsProvider((string) $field['options_provider']).',id';
                } else {
                    $rules[] = 'in:'.implode(',', array_keys($field['options'] ?? []));
                }
                break;

            case self::TYPE_IMAGE:
                $rules[] = 'image';
                $rules[] = 'max:4096';
                break;

            case self::TYPE_TEXTAREA:
                $rules[] = 'string';
                $rules[] = 'max:'.($field['maxlength'] ?? 500);
                break;

            default:
                $rules[] = 'string';
                $rules[] = 'max:'.($field['maxlength'] ?? 190);
        }

        if (in_array($field['type'], [self::TYPE_NUMBER, self::TYPE_MONEY], true)) {
            if (isset($field['min'])) {
                $rules[] = 'min:'.$field['min'];
            }
            if (isset($field['max'])) {
                $rules[] = 'max:'.$field['max'];
            }
        }

        // Rule bổ sung khai báo ngay trong schema (vd digits:6, regex:/^[A-Za-z0-9]+$/).
        foreach ((array) ($field['rules'] ?? []) as $extra) {
            $rules[] = $extra;
        }

        return $rules;
    }

    /**
     * Chuẩn hoá giá trị người dùng nhập về chuỗi lưu DB.
     * Trả về null khi nên dùng giá trị mặc định (xoá ghi đè).
     */
    public static function normalise(array $field, mixed $raw): ?string
    {
        $type = $field['type'];

        if ($type === self::TYPE_TOGGLE) {
            return filter_var($raw, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
        }

        if (is_array($raw) || $raw === null) {
            return null;
        }

        $value = trim((string) $raw);

        if (in_array($type, [self::TYPE_MONEY, self::TYPE_NUMBER], true)) {
            $digits = preg_replace('/[^\d]/', '', $value) ?? '';

            if ($digits === '') {
                return null;
            }

            return (string) (int) $digits;
        }

        if ($type === self::TYPE_PERCENT) {
            $number = self::toDecimal($value);

            if ($number === null) {
                return null;
            }

            $number = max(0, min(100, $number));

            return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
        }

        // Chuẩn hoá riêng cho vài trường văn bản (BIN ngân hàng, số tài khoản, tên chủ TK…).
        if (! empty($field['digits_only'])) {
            $value = preg_replace('/\D/', '', $value) ?? '';
        } elseif (! empty($field['no_spaces'])) {
            $value = preg_replace('/\s+/', '', $value) ?? '';
        } elseif (! empty($field['uppercase_ascii'])) {
            $value = mb_strtoupper(preg_replace('/\s+/', ' ', trim(\Illuminate\Support\Str::ascii($value))) ?? '');
        }

        if ($value === '') {
            return null;
        }

        return $value;
    }

    private static function toDecimal(string $value): ?float
    {
        $value = str_replace([' ', '%'], '', $value);
        $value = str_replace(',', '.', $value);

        return is_numeric($value) ? (float) $value : null;
    }

    /** Giá trị mặc định dạng chuỗi (null nếu không có). */
    public static function defaultValue(array $field): ?string
    {
        return isset($field['default']) ? (string) $field['default'] : null;
    }

    /** Bảng tra cứu của một options_provider động (chỉ danh mục hệ thống cố định). */
    public static function tableForOptionsProvider(string $provider): string
    {
        return match ($provider) {
            'warehouses' => 'warehouses',
            default => throw new \InvalidArgumentException("options_provider không hỗ trợ: {$provider}"),
        };
    }

    /**
     * Danh sách lựa chọn động cho field select (value => label), nếu có.
     *
     * @return array<string, string>|null
     */
    public static function dynamicOptions(array $field): ?array
    {
        $provider = $field['options_provider'] ?? null;

        if ($provider === null) {
            return null;
        }

        $table = self::tableForOptionsProvider((string) $provider);

        try {
            $rows = \Illuminate\Support\Facades\DB::table($table)
                ->where('is_active', true)
                ->orderBy('id')
                ->get(['id', 'code', 'name']);
        } catch (\Throwable) {
            return [];
        }

        $options = [];

        if (! empty($field['empty_option'])) {
            $options[''] = (string) $field['empty_option'];
        }

        foreach ($rows as $row) {
            $label = trim(((string) ($row->code ?? '')).' — '.((string) ($row->name ?? '')));
            $options[(string) $row->id] = $label !== '' && $label !== '—' ? $label : (string) $row->id;
        }

        return $options;
    }
}
