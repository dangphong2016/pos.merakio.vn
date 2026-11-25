# Thống kê doanh số (Sales Report)

Module mới cho phép **quản trị viên** xem tình hình bán hàng của quán: doanh thu, số đơn,
món bán chạy, khung giờ cao điểm, hình thức thanh toán và đóng góp của từng nhân viên.

## Truy cập

- Icon **biểu đồ** trên thanh topbar POS, chỉ hiện khi `users.role = admin`.
- URL: `/admin/reports` (route `admin.reports.index`).
- Middleware: `auth` + `admin.only` (`app/Http/Middleware/EnsureAdmin.php`) — `manager`/`staff` nhận 403.

## Kiến trúc

| Thành phần | Vị trí |
|---|---|
| Controller | `app/Modules/Report/Controllers/SalesReportController.php` |
| Route | `app/Modules/Report/Routes/web.php` (`/admin/reports`) |
| View | `app/Modules/Report/Views/index.blade.php` (`report::index`) |
| CSS | `public/assets/css/report.css` |
| Middleware | `app/Http/Middleware/EnsureAdmin.php` (alias `admin.only`, đăng ký trong `bootstrap/app.php`) |

Module tự được `ModuleServiceProvider` nạp views + routes; không cần sửa cấu hình khác.

## Nguồn dữ liệu

- Doanh thu, số đơn, hình thức thanh toán, kênh bán, nhân viên: bảng `orders`
  với `status = completed`, lọc theo `checked_out_at` trong khoảng ngày đã chọn.
- Món bán chạy: `order_items` join `orders` (chỉ đơn `completed`).
- Đơn hủy: `orders` với `status = cancelled`, lọc theo `created_at`.
- Giảm giá: tổng `discount_amount` của các đơn hoàn tất.

## Khoảng thời gian

Preset: Hôm nay, Hôm qua, 7 ngày, 30 ngày, Tháng này, Tháng trước, Tất cả;
hoặc chọn khoảng tùy chọn bằng 2 ô ngày (tự chuyển preset `custom`).

## Ghi chú

- Biểu đồ cột dựng bằng HTML/CSS thuần (không thêm thư viện chart), có tooltip `title`
  khi rê chuột; ngày/giờ không có doanh thu hiển thị cột xám.
- Với khoảng dài (> 16 ngày), nhãn trục ngày được giãn cách 3 ngày/lần và vùng biểu đồ
  cuộn ngang để không bị chồng chữ.
- Không ghi activity log: đây là trang chỉ đọc.
