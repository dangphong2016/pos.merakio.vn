# Quản lý tài khoản & toàn vẹn dữ liệu

Tài liệu này mô tả module quản trị tài khoản (`/admin/users`, chỉ `role=admin`) và
chính sách xử lý khi một tài khoản đã phát sinh giao dịch.

## 1. Vấn đề

Bảng `users` được tham chiếu bởi rất nhiều bảng nghiệp vụ:

| Bảng | Cột | Ý nghĩa |
| --- | --- | --- |
| `orders` | `created_by`, `refunded_by` | người tạo đơn / người hoàn tiền |
| `order_refunds` | `requested_by`, `approved_by` | người yêu cầu / duyệt hoàn |
| `activity_logs` | `user_id` | nhật ký thao tác |
| `shifts` | `user_id`, `opened_by`, `closed_by`, `reconciled_by` | ca làm & đối soát |
| `shift_events`, `shift_cash_counts`, `shift_handovers` | `user_id`, `counted_by`, `from_user_id`, `to_user_id` | diễn biến ca |

Tất cả khoá ngoại đều là `NULL ON DELETE`. Nếu xoá cứng, dữ liệu **không vỡ** nhưng
**mất người chịu trách nhiệm**: 955 đơn hàng và 3.202 dòng nhật ký sẽ thành
"không rõ ai làm". Với POS có tiền mặt và hoàn tiền, đây là rủi ro không chấp nhận được.

## 2. Giải pháp: 3 lớp

### Lớp 1 — Khoá đăng nhập (`users.is_active = false`)

Dùng khi nhân viên tạm nghỉ / bị đình chỉ. Tài khoản vẫn hiện trong danh sách,
vẫn giữ nguyên mọi tham chiếu, nhưng không đăng nhập được. Phiên đang mở bị xoá
khỏi bảng `sessions` ngay lập tức.

### Lớp 2 — Lưu trữ (`users.deleted_at`, soft delete)

Nút **Lưu trữ** = "xoá" theo nghĩa người dùng. Hàng `users` **vẫn còn**, nên:

- `orders.created_by`, `activity_logs.user_id`, `shifts.*` giữ nguyên id người thực hiện;
- báo cáo doanh thu theo nhân viên, nhật ký hoạt động, đối soát ca vẫn chính xác;
- tài khoản bị ẩn khỏi danh sách hoạt động và không thể đăng nhập (global scope của
  `SoftDeletes` chặn ở `Auth::attempt`);
- có thể **Khôi phục** bất cứ lúc nào (khôi phục xong vẫn ở trạng thái khoá, admin
  phải chủ động kích hoạt lại).

Username/email của tài khoản đã lưu trữ **vẫn giữ chỗ** để không ai tạo tài khoản
trùng danh tính với người cũ.

### Lớp 3 — Xoá vĩnh viễn (purge) chỉ khi chưa có dấu vết

Chỉ tài khoản đã lưu trữ **và** có `footprint = 0` (không đơn, không nhật ký,
không ca, không hoàn tiền) mới xoá cứng được — dùng để dọn tài khoản tạo nhầm.
Máy chủ kiểm tra lại `footprint` trước khi `forceDelete`, không tin vào UI.

`footprint` được đếm gộp bằng `User::footprints(array $ids)` (13 truy vấn
`GROUP BY` cho cả trang, không N+1).

## 3. Chốt chặn an toàn

- **Tên đăng nhập bất biến sau khi tạo**: form sửa hiển thị dạng chỉ-đọc và máy
  chủ bỏ qua mọi `username` gửi kèm khi cập nhật. Gõ nhầm tên đăng nhập thì lưu
  trữ tài khoản đó, xoá vĩnh viễn (khi chưa có giao dịch) rồi tạo lại.
- Không thể tự khoá, tự lưu trữ, tự đổi vai trò của chính mình.
- Luôn phải còn **ít nhất một admin đang hoạt động**; hạ quyền / khoá / lưu trữ
  admin cuối cùng bị từ chối.
- Đổi mật khẩu ⇒ `remember_token` bị xoá và mọi session của tài khoản bị huỷ.
- Chỉ `role=admin` vào được `/admin/users` (middleware `admin.only`); manager/staff
  nhận `403` kể cả khi gọi thẳng route.
- Mọi thao tác ghi nhật ký: `user.create`, `user.update`, `user.activate`,
  `user.deactivate`, `user.archive`, `user.restore`, `user.purge`
  (nhóm "Tài khoản" trong Nhật ký hoạt động).

## 4. Bốn vai trò

| Role | Quyền chính |
| --- | --- |
| `admin` | Toàn quyền: doanh thu, khuyến mãi, nhật ký, tài khoản |
| `manager` | Vận hành, ca làm, hoàn tiền, nhật ký; không xem doanh thu, không quản lý tài khoản |
| `staff` | POS, ca của mình |
| `kitchen` | Chỉ màn hình bếp (KDS) |

## 5. Kiểm thử

```powershell
$env:DB_CONNECTION='mysql'; $env:DB_DATABASE='admin_sieuthitrasua'
D:\laragon\bin\php\php-8.4.5-nts-Win32-vs17-x64\php.exe artisan test tests/Feature/UserAccountManagementTest.php
```

12 test bao phủ: phân quyền, tạo/sửa, username bất biến khi sửa, trùng username (kể cả tài khoản lưu trữ),
lưu trữ giữ nguyên `orders.created_by`, chặn đăng nhập sau lưu trữ, chặn purge khi
còn dấu vết, purge khi sạch, khôi phục, tự khoá mình, admin cuối cùng.
