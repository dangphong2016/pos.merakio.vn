# Chế độ hiển thị & cỡ chữ tại quầy

Cập nhật: 2026-11-26

## 1. Cỡ chữ tối thiểu

Trên màn hình quầy, chữ nghiệp vụ (tên món, giá, tổng tiền, form nhập liệu, hướng dẫn) không nhỏ hơn **14px**, line-height 1.45–1.5. Quy tắc nằm ở cuối `public/assets/css/pos.css`, mục *"Đọc tại quầy: cỡ chữ tối thiểu"*.

- Giỏ hàng / hoá đơn: `.cart-item__name` 15px, `.cart-item__price/_mods/_note` 14px, `.summary-row` 14.5px.
- Form: `.form-control`, `.form-select` 15px, `.form-label` 14px.
- Bảng bàn & đơn đang mở: `.table-card__meta`, `.open-order__meta`, `.stat-card__label` 14px.
- Màn bếp (KDS): `.kds-item__name` 15px, modifiers/note 14px.
- Bill in 80mm: giữ cỡ gốc khi in; trên màn hình tăng nhẹ (`@media screen` trong `app/Modules/Order/Views/pos/receipt.blade.php`).

Khi thêm UI mới, dùng `--pos-muted` cho chữ phụ và không đặt `font-size` dưới 14px cho nội dung cần đọc tại quầy.

## 2. Ba chế độ hiển thị

Nút đổi chế độ nằm trên topbar POS (icon mặt trời / nửa vòng tròn / mặt trăng), cạnh nút toàn màn hình.

| Chế độ | `data-pos-ui` | Dùng khi |
| --- | --- | --- |
| Sáng (mặc định) | `light` | Ca ngày, đèn phòng bình thường |
| Tương phản cao | `contrast` | Nắng chiếu màn hình, mắt yếu, màn hình cũ |
| Tối | `dark` | Ca đêm, đèn phòng thấp |

- Lựa chọn lưu ở `localStorage` khoá `pos-ui`, áp trước khi vẽ trang (script trong `<head>` của `resources/views/layouts/pos.blade.php`) nên không bị nháy màu.
- Biến màu nằm ở `:root` và các khối `html[data-pos-ui="contrast"]`, `html[data-pos-ui="dark"]` cuối `pos.css`. Thêm component mới thì dùng biến `--pos-*`, tránh hard-code `#fff`.
- Khi in, `@media print` luôn trả về nền sáng.

## 3. Kiểm tra nhanh

```powershell
D:\laragon\bin\php\php-8.4.5-nts-Win32-vs17-x64\php.exe artisan view:cache
```

Mở `https://dev_pos.sieuthitrasua.vn/pos`, bấm nút chế độ hiển thị, thử cả 3 mục; tải lại trang để chắc lựa chọn được giữ.
