# Quản lý ca làm việc (Shift Management)

Module `app/Modules/Shift` quản lý vòng đời ca làm việc của nhân viên POS: mở ca → bán hàng → kiểm đếm → bàn giao → đóng ca → đối soát → lịch sử.

## Quy trình nghiệp vụ

1. **Mở ca** (`/shifts/open`)
   - Nhân viên đếm tiền đầu ca theo mệnh giá (500.000 → 500đ), hệ thống cộng thành `opening_cash`.
   - Mỗi nhân viên chỉ có **một ca mở** tại một thời điểm. Nếu đã có ca mở, vào `/shifts` sẽ thấy bảng điều khiển ca.
   - Ca được gắn mã `CA-YYMMDD-XXX`.

2. **Bán hàng**
   - Mọi đơn tạo trong lúc có ca mở được gắn `orders.shift_id` (tại bàn, mang về, và cả đơn cũ chưa gắn ca khi thanh toán).
   - Doanh thu ca = tổng đơn `completed` thuộc ca, tách **tiền mặt** / **chuyển khoản**.
   - POS hiển thị banner nhắc nếu chưa mở ca.

3. **Kiểm đếm giữa ca** (`POST /shifts/{shift}/spot`)
   - Đếm tiền thực tế, so với `opening_cash + tiền mặt bán được`; lưu vào `shift_cash_counts` (phase `spot`) và dòng thời gian.
   - Không đóng ca.

4. **Bàn giao ca** (`POST /shifts/{shift}/handover`)
   - Chọn nhân viên nhận ca (đang hoạt động, chưa có ca mở), đếm tiền bàn giao, ghi chú.
   - Ghi `shift_handovers`, đổi `shifts.user_id` sang người nhận; đơn cũ vẫn thuộc ca.
   - Người nhận tiếp tục bán hàng và có thể đóng ca.

5. **Đóng ca** (`POST /shifts/{shift}/close`)
   - Chặn đóng nếu còn đơn `draft/pending` chưa thanh toán.
   - Kiểm đếm lần cuối theo mệnh giá; chốt snapshot: doanh thu, tiền mặt, chuyển khoản, giảm giá, số đơn, số hủy, `expected_cash`, `counted_cash`, `difference`.
   - `difference = counted_cash − expected_cash` (dương = thừa, âm = thiếu).

6. **Đối soát** (`POST /shifts/{shift}/reconcile`, chỉ admin/manager)
   - Chọn `ok` (khớp) hoặc `disputed` (có chênh lệch) kèm ghi chú; lưu người/thời điểm đối soát.
   - Chỉ đối soát ca đã đóng.

7. **Lịch sử ca** (`/shifts/history`)
   - Admin/manager xem toàn bộ ca; nhân viên chỉ thấy ca mình mở/đóng/nhận.
   - Lọc theo thời gian, nhân viên, trạng thái, trạng thái đối soát, từ khóa; xuất CSV (`/shifts/history/export`).

## Bảng dữ liệu

| Bảng | Vai trò |
| --- | --- |
| `shifts` | Thông tin ca + snapshot số liệu khi đóng + trạng thái đối soát |
| `shift_cash_counts` | Chi tiết kiểm đếm theo mệnh giá, phase `opening/spot/handover/closing` |
| `shift_events` | Dòng thời gian ca (mở, kiểm đếm, bàn giao, đóng, đối soát) |
| `shift_handovers` | Lịch sử bàn giao (người giao, người nhận, tiền mặt, ghi chú) |
| `orders.shift_id` | Liên kết đơn hàng với ca (null nếu bán ngoài ca) |

## Route

| Method | URI | Name | Quyền |
| --- | --- | --- | --- |
| GET | `/shifts` | `shift.index` | Đăng nhập |
| GET | `/shifts/open` | `shift.open` | Đăng nhập |
| POST | `/shifts` | `shift.store` | Đăng nhập |
| GET | `/shifts/history` | `shift.history` | Đăng nhập (nhân viên chỉ thấy ca của mình) |
| GET | `/shifts/history/export` | `shift.history.export` | Đăng nhập |
| GET | `/shifts/{shift}` | `shift.show` | Người phụ trách / người mở / người đóng / quản lý |
| POST | `/shifts/{shift}/spot` | `shift.spot` | Người phụ trách / quản lý |
| POST | `/shifts/{shift}/handover` | `shift.handover` | Người phụ trách / quản lý |
| POST | `/shifts/{shift}/close` | `shift.close` | Người phụ trách / quản lý |
| POST | `/shifts/{shift}/reconcile` | `shift.reconcile` | Admin / quản lý |

## Ghi chú kỹ thuật

- Số liệu ca đang mở tính trực tiếp từ `orders` (`Shift::liveSummary()`); ca đã đóng đọc snapshot trong bảng `shifts` để lịch sử không thay đổi.
- Mọi thao tác ca đều ghi `activity_logs` với nhóm `shift` (`shift.open`, `shift.spot`, `shift.handover`, `shift.close`, `shift.reconcile`).
- UI dùng chung design tokens `pos.css`; CSS riêng `public/assets/css/shift.css`, JS đếm tiền `public/assets/js/shift.js` (Alpine `cashCounter`).
- Biên bản ca in được bằng nút **In biên bản** (print CSS ẩn topbar/nút, hiện tiêu đề biên bản).
- Asset có cache 7 ngày nên mọi `<link>/<script>` dùng `?v={{ filemtime(...) }}`.
