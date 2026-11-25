# Nhật ký hoạt động nhân viên (Activity Log)

Cơ chế ghi lại **mọi thao tác của nhân viên** trên POS để quản lý/admin theo dõi: ai làm gì, lúc nào, trên đơn/bàn nào, số tiền bao nhiêu.

## Kiến trúc

| Thành phần | Vị trí |
|---|---|
| Bảng dữ liệu | `activity_logs` – migration `2026_11_25_100001_create_activity_logs_table.php` |
| Model | `app/Modules/Audit/Models/ActivityLog.php` (danh mục action + nhãn tiếng Việt + màu badge) |
| Service ghi log | `app/Modules/Audit/Support/ActivityLogger.php` |
| Middleware dự phòng | `app/Http/Middleware/LogStaffActivity.php` |
| Màn hình quản trị | `app/Modules/Audit/Controllers/ActivityLogController.php` + `Views/` |
| Route | `app/Modules/Audit/Routes/web.php` (`/admin/activity`) |
| CSS | `public/assets/css/audit.css` |

### Hai lớp ghi log

1. **Ghi tường minh trong controller** – nội dung giàu ngữ cảnh, tiếng Việt, có mã đơn/bàn/số tiền.
   Ví dụ: `Thêm 2 × Trà sữa trân châu - M vào đơn POS-261125-0004`.
2. **Middleware dự phòng** – mọi request `POST/PATCH/PUT/DELETE` đã đăng nhập mà controller chưa ghi log sẽ được ghi tự động với action `system.request`. Nhờ vậy, khi thêm tính năng mới, không thao tác nào bị "lọt" khỏi nhật ký.

Ghi log **không bao giờ làm hỏng thao tác bán hàng**: mọi lỗi ghi log đều được bắt và ghi vào `storage/logs/laravel.log`.

### Danh mục hành động hiện có

- `order.create` – mở bàn / tạo đơn mang về
- `order.item.add`, `order.item.update`, `order.item.remove` – thêm/sửa/xóa món
- `order.discount` – giảm giá (kèm số tiền giảm)
- `order.note` – cập nhật tên khách, SĐT, ghi chú
- `order.transfer` – chuyển bàn (ghi rõ từ bàn nào sang bàn nào)
- `order.confirm` – gửi bếp (kèm số món)
- `order.checkout` – thanh toán (kèm tổng tiền, hình thức, tiền thừa)
- `order.cancel` – hủy đơn (kèm số món và tổng tiền)
- `kitchen.item` – bếp đổi trạng thái món (chờ pha → đang làm → xong → đã phục vụ)
- `print.prebill`, `print.receipt`, `print.kitchen_ticket`, `print.labels` – in tạm tính / bill / phiếu bếp / tem ly
- `auth.login`, `auth.login_failed`, `auth.logout` – đăng nhập, đăng nhập sai, đăng xuất

Mỗi bản ghi lưu **snapshot** tên + vai trò người dùng, nên đổi tên hay xóa tài khoản vẫn tra được lịch sử.

## Thêm một hành động mới

1. Thêm action vào `ActivityLog::ACTIONS` theo mẫu:
   ```php
   'order.something' => ['Nhãn tiếng Việt', self::CATEGORY_ORDER, 'bi-icon', 'tone'],
   ```
2. Gọi tại controller:
   ```php
   ActivityLogger::log(
       'order.something',
       'Mô tả tiếng Việt có mã đơn '.$order->code,
       [
           'order' => $order,
           'table' => $order->table,
           'subject' => $model,          // tùy chọn
           'amount' => (float) $amount,   // tùy chọn
           'meta' => ['quantity' => 2],   // hiện thành chip trong UI
           'dedupe' => 2,                 // tùy chọn: chống trùng trong N giây
       ],
   );
   ```
3. Nếu route đã được ghi tường minh, thêm tên route vào `LogStaffActivity::HANDLED_ROUTES` để middleware không ghi lặp.

## Màn hình quản trị

- URL: `/admin/activity` (chỉ `admin` và `manager`; nhân viên nhận 403).
- Lối vào: icon 📋 trên thanh topbar POS, hoặc nút **Lịch sử** trong màn hình đơn.
- Bộ lọc: khoảng ngày (hôm nay / hôm qua / 7 ngày / 30 ngày / tất cả / tùy chọn), nhân viên, nhóm, từ khóa (mã đơn, tên, bàn, nội dung).
- Thẻ thống kê: tổng thao tác, số nhân viên hoạt động, đơn tạo mới, doanh thu thu tiền, số đơn hủy, tổng giảm giá, lượt in phiếu.
- Bảng tổng hợp theo nhân viên: số thao tác, đơn tạo, đơn thu tiền, hủy, giảm giá, doanh thu; bấm để lọc riêng người đó.
- Xuất CSV (UTF-8, dấu `;` mở tốt bằng Excel tiếng Việt), tối đa 20.000 dòng theo bộ lọc hiện tại.
- Trang `/admin/activity/orders/{order}`: dòng thời gian riêng của một đơn.

## Ghi chú vận hành

- Bảng chỉ có `created_at`, không có `updated_at`: nhật ký là **append-only**, không sửa.
- Dữ liệu nhạy cảm không được ghi vào `meta`; middleware chỉ lưu tên route/phương thức/đường dẫn, không lưu giá trị input.
- Nên đặt lịch dọn dẹp định kỳ nếu bảng lớn:
  ```sql
  DELETE FROM activity_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL 12 MONTH);
  ```
