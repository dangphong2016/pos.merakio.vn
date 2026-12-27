# Cấu hình hệ thống

Màn hình quản trị tập trung các thông tin cần có của POS: thông tin cửa hàng, hoá đơn,
quy tắc bán hàng, thuế/phí, tích điểm, kho và vận hành.

- URL: `/admin/settings` (chỉ `role=admin`; quản lý/nhân viên nhận 403, tài khoản bếp bị đẩy về KDS).
- Menu: **Quản trị → Cấu hình hệ thống** (`resources/views/layouts/partials/nav-menu.blade.php`).

## Cách hoạt động

1. **Schema trong code** — `app/Modules/Setting/Support/SettingSchema.php` khai báo từng nhóm
   (`store`, `receipt`, `sales`, `tax`, `loyalty`, `stock`, `theme`, `system`) và từng trường: khoá, nhãn,
   kiểu, mặc định, gợi ý, cột hiển thị.
2. **Chỉ lưu phần ghi đè** — bảng `settings` (`key` unique, `value`, `group_key`, `type`, `updated_by`).
   Giá trị trùng mặc định không được lưu, nên bộ đếm "tuỳ chỉnh" phản ánh đúng phần đã đổi.
3. **Đọc qua `Settings`** — `app/Modules/Setting/Support/Settings.php` cache toàn bộ map
   (`pos.settings.values`) và trộn mặc định khi cần.
4. **Ghi đè config khi boot** — `ModuleServiceProvider::boot()` gọi `Settings::applyToConfig()`.
   Trường nào có khoá `config` trong schema sẽ được `config()->set()`, nhờ vậy code cũ dùng
   `config('pos.*')`, `config('loyalty.*')`, `config('backup.*')` nhận giá trị mới mà không phải sửa.
5. **Lưu ý cache** — sau khi lưu, `Settings::flush()` xoá cache; không cần `artisan cache:clear`.
   Nếu chạy `config:cache` trên server thì giá trị runtime vẫn được áp sau khi boot bình thường.

## Trường đang nối với config (áp dụng ngay)

| Nhóm | Trường | Config |
| --- | --- | --- |
| Cửa hàng | Tên, SĐT, địa chỉ | `pos.store_name`, `pos.store_phone`, `pos.store_address` |
| Hoá đơn | Khổ giấy, lời cảm ơn | `pos.receipt_width_mm`, `pos.receipt_footer` |
| Bán hàng | Hạn mức giảm giá, cho huỷ đơn | `pos.discount_staff_limit_amount`, `pos.discount_staff_limit_percent`, `pos.cancel_staff_allowed` |
| Tích điểm | Tiền/điểm, giá trị điểm, min–max đổi, hạn điểm | `loyalty.earn.amount_per_point`, `loyalty.redeem.*`, `loyalty.expiry.*` |
| Giao diện POS | Bộ giao diện, cho phép tự đổi | `pos.theme`, `pos.theme_allow_switch` |
| Vận hành | Bật sao lưu, số ngày giữ | `backup.enabled`, `backup.keep_days`, `backup.export.keep_days` |

Các trường còn lại (VAT, phí phục vụ, cảnh báo tồn kho, in ấn, màn hình bán hàng…) đã được lưu và
đọc được qua helper, sẵn sàng nối vào nghiệp vụ khi cần.

## Dùng trong code

```php
setting('store_name');                    // chuỗi hoặc null
setting('receipt_copies', '1');           // có mặc định dự phòng
setting_bool('loyalty_enabled');          // bool
setting_image_url('store_logo');          // URL logo đã tải lên (hoặc null)

\App\Modules\Setting\Support\Settings::valueOf('vat_rate');   // DB hoặc mặc định schema
\App\Modules\Setting\Support\Settings::int('pos_items_per_page', 24);
```

## Thêm một cấu hình mới

1. Mở `SettingSchema::groups()`, thêm phần tử vào `fields` của nhóm phù hợp:
   `key`, `label`, `type`, `default`, `hint`, `col` (Bootstrap), tuỳ chọn `config` nếu muốn ghi đè config.
2. Nếu là `image`, đặt `key` dạng `*_logo`… (controller tự lưu vào thư mục `SETTING_IMAGE_DIR`, mặc định `settings`).
3. Không cần migration, không cần sửa controller/view. Chạy `php artisan view:cache` nếu đang cache view.

Kiểu hỗ trợ: `text`, `textarea`, `email`, `tel`, `url`, `number`, `money`, `percent`, `time`,
`select`, `toggle`, `image`.

Tuỳ chọn thêm cho trường `text`:

| Khoá | Tác dụng |
| --- | --- |
| `rules` | Mảng rule Laravel bổ sung (vd `['digits:6']`, `['regex:/^[A-Za-z0-9]+$/]`). |
| `digits_only` | Khi lưu chỉ giữ lại chữ số (`970 436` → `970436`). |
| `no_spaces` | Khi lưu bỏ hết khoảng trắng (`0011 0019 32418` → `0011001932418`). |
| `uppercase_ascii` | Khi lưu bỏ dấu tiếng Việt và in hoa (`nguyễn văn a` → `NGUYEN VAN A`). |

## VietQR chuyển khoản (hoá đơn & popup thanh toán)

Nhóm **Bán hàng → mục Thanh toán** có 4 trường để dùng mã VietQR (chuẩn NAPAS 247 / EMVCo):
in trên hoá đơn đã thanh toán và hiện động trong hộp thoại Thanh toán → Chuyển khoản,
để khách quét và chuyển đúng số tiền của đơn.

| Trường | Khoá | Ghi chú |
| --- | --- | --- |
| Bật mã VietQR chuyển khoản | `vietqr_enabled` | Bật/tắt, mặc định bật. |
| Mã BIN ngân hàng thụ hưởng | `vietqr_bank_bin` | Đúng 6 chữ số, vd Vietcombank `970436`. |
| Số tài khoản thụ hưởng | `vietqr_account_no` | Chữ và số, không dấu cách, tối đa 19 ký tự. |
| Tên chủ tài khoản thụ hưởng | `vietqr_account_name` | Tự bỏ dấu + in hoa khi lưu, vd `NGUYEN VAN A`. |

- Sinh mã: `app/Modules/Order/Support/VietQr.php` (TLV EMVCo + CRC16-CCITT). Số tiền lấy đúng
  `orders.total`; nội dung chuyển khoản (trường 62.08) là mã đơn bỏ dấu gạch —
  `POS-261226-0002` → `POS2612260002`.
- In ở `app/Modules/Order/Views/pos/receipt.blade.php` (dùng chung cho bill trong POS và bill
  công khai `/bill/{order}`); QR vẽ bằng `public/assets/js/qrcode.js` dưới dạng SVG nên in sắc nét.
- Popup thanh toán (`order::pos.order`): khi đã cấu hình ngân hàng, tab **Chuyển khoản** vẽ mã
  động bằng `public/assets/js/vietqr.js` (cùng thuật toán với PHP) + `qrcode.js`, tự vẽ lại khi
  tổng tiền của đơn thay đổi (`x-effect="renderVietQr($el)"` trong `public/assets/js/pos.js`).
  Chưa cấu hình thì popup chỉ hiện lời nhắc vào Cấu hình → Thanh toán để điền thông tin ngân hàng
  (đã bỏ trường ảnh QR tĩnh `payment_transfer_qr`).
- Hoá đơn chỉ in mã cho đơn `completed`; đơn tạm tính, đã huỷ hoặc đã hoàn tiền thì không có mã.
- Thiếu BIN hoặc số tài khoản thì bill/popup giữ như cũ (không có khối VietQR). Không cần migration.

## Kiểm thử

```powershell
$env:DB_CONNECTION='mysql'; $env:DB_DATABASE='admin_sieuthitrasua'; $env:DB_USERNAME='root'; $env:DB_PASSWORD='123456'
& "D:\Software\PHP\php-8.4.28-nts-Win32-vs17-x64\php.exe" artisan test --filter=SystemSettingsTest
```

Test phủ: mở trang, phân quyền (admin/manager/staff/kitchen), lưu nhóm cửa hàng → config,
chuẩn hoá `25.000` / `7,5`, chặn % sai, khôi phục mặc định, upload logo (dùng transaction rollback).

## Tệp chính

| Tệp | Vai trò |
| --- | --- |
| `app/Modules/Setting/Support/SettingSchema.php` | Danh mục nhóm/trường + rule validate |
| `app/Modules/Setting/Support/Settings.php` | Đọc/ghi, cache, ghi đè config |
| `app/Modules/Setting/Controllers/SettingController.php` | Trang cấu hình, lưu, khôi phục |
| `app/Modules/Setting/Requests/SettingsRequest.php` | Chuẩn hoá input + validate theo schema |
| `app/Modules/Setting/Views/index.blade.php`, `_field.blade.php` | Giao diện tab nhóm và từng kiểu trường |
| `public/assets/css/setting.css` | Style trang cấu hình (desktop + mobile) |
| `database/migrations/2026_11_28_150001_create_settings_table.php` | Bảng `settings` |

## Ghi chú

- Ảnh logo lưu tại `<UPLOAD_DIR>/<SETTING_IMAGE_DIR>/…` (mặc định `public/uploads/settings/`).
  URL công khai lấy từ `config('uploads.settings.base_url')`; nếu `SETTING_IMAGE_BASE_URL`
  để trống thì dùng chung `UPLOAD_BASE_URL` (giống ảnh sản phẩm).

  ```
  UPLOAD_DIR=D:/www/pos.sieuthitrasua.vn/public/uploads
  UPLOAD_BASE_URL=https://dev_pos.sieuthitrasua.vn/uploads
  SETTING_IMAGE_DIR=settings
  # SETTING_IMAGE_BASE_URL=https://img.merakio.vn/settings   # (tuỳ chọn)
  ```

  Đường dẫn lưu trong DB dạng `settings/<file>`; ảnh cũ dạng URL tuyệt đối vẫn hiển thị nguyên vẹn.
- Mọi thay đổi được ghi vào nhật ký hoạt động với action `settings.update` / `settings.reset`.
- Trang tự ẩn nút "Khôi phục mặc định" khi nhóm chưa có tuỳ chỉnh nào (bộ đếm = 0).
