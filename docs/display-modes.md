# Chế độ hiển thị & cỡ chữ tại quầy

Cập nhật: 2026-12-03

## 1. Cỡ chữ tối thiểu

Trên màn hình quầy, chữ nghiệp vụ (tên món, giá, tổng tiền, form nhập liệu, hướng dẫn) không nhỏ hơn **14px**, line-height 1.45–1.5. Quy tắc nằm ở cuối `public/assets/css/pos.css`, mục *"Đọc tại quầy: cỡ chữ tối thiểu"*.

- Giỏ hàng / hoá đơn: `.cart-item__name` 15px, `.cart-item__price/_mods/_note` 14px, `.summary-row` 14.5px.
- Form: `.form-control`, `.form-select` 15px, `.form-label` 14px.
- Bảng bàn & đơn đang mở: `.table-card__meta`, `.open-order__meta`, `.stat-card__label` 14px.
- Màn bếp (KDS): `.kds-item__name` 15px, modifiers/note 14px.
- Bill in 80mm: giữ cỡ gốc khi in; trên màn hình tăng nhẹ (`@media screen` trong `app/Modules/Order/Views/pos/receipt.blade.php`).

Khi thêm UI mới, dùng `--pos-muted` cho chữ phụ và không đặt `font-size` dưới 14px cho nội dung cần đọc tại quầy.

## 2. Các bộ giao diện

Nút đổi giao diện nằm trên topbar POS (icon mặt trời / nửa vòng tròn / mặt trăng / hoa / ly trà), cạnh nút toàn màn hình.

| Bộ giao diện | `data-pos-ui` | Dùng khi |
| --- | --- | --- |
| Sáng — Nâu trà sữa (mặc định) | `light` | Ca ngày, đèn phòng bình thường |
| Tương phản cao | `contrast` | Nắng chiếu màn hình, mắt yếu, màn hình cũ |
| Tối — Ca đêm | `dark` | Ca đêm, đèn phòng thấp |
| Hồng đào — Pastel | `pastel` | Không gian sáng, thương hiệu trẻ trung |
| Matcha — Xanh trà | `matcha` | Tông xanh trà, dịu mắt |

### Quản lý giao diện từ admin

Vào `/admin/settings?g=theme` (**Giao diện POS**) để chọn bộ giao diện áp dụng chung:

- **Bộ giao diện POS** — lưu vào `pos.theme`; mọi máy POS nhận giao diện mới ở lần tải trang kế tiếp.
- **Cho phép nhân viên tự đổi giao diện trên máy** — lưu vào `pos.theme_allow_switch`. Tắt để khoá theo cấu hình chung và ẩn nút đổi giao diện trên topbar.

Cơ chế ưu tiên: giao diện trong cấu hình là mặc định. Lựa chọn trên từng máy (localStorage `pos-ui`) chỉ có hiệu lực khi quản trị chưa đổi sang bộ khác; khi `pos_theme` thay đổi, lựa chọn cũ trên máy bị bỏ qua và cập nhật theo cấu hình mới (mốc so sánh lưu ở `pos-ui-server`).

- Lựa chọn lưu ở `localStorage` khoá `pos-ui`, áp trước khi vẽ trang (script trong `<head>` của `resources/views/layouts/pos.blade.php`) nên không bị nháy màu.
- Biến màu nằm ở `:root` và các khối `html[data-pos-ui="contrast"|"dark"|"pastel"|"matcha"]` cuối `pos.css`. Thêm component mới thì dùng biến `--pos-*`, tránh hard-code `#fff`.
- Khi in, `@media print` luôn trả về nền sáng.

## 3. Kiểm tra nhanh

```powershell
D:\laragon\bin\php\php-8.4.5-nts-Win32-vs17-x64\php.exe artisan view:cache
```

Mở `https://dev_pos.sieuthitrasua.vn/pos`, bấm nút đổi giao diện, thử cả 5 bộ; tải lại trang để chắc lựa chọn được giữ. Sau đó vào `/admin/settings?g=theme` đổi bộ giao diện và tải lại POS để xác nhận cấu hình áp dụng.
