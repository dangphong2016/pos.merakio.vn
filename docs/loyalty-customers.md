# Khách hàng thân thiết (loyalty)

Tính năng tích điểm + lịch sử mua cho khách hàng. Trước đây đơn chỉ lưu `customer_name` / `customer_phone`; nay mỗi số điện thoại có một hồ sơ khách hàng với số dư điểm, hạng thành viên và toàn bộ đơn đã mua.

## Thành phần

- Module: `app/Modules/Customer`
  - `Models/Customer.php` – hồ sơ khách (hạng, điểm, tổng chi tiêu).
  - `Models/CustomerPointTransaction.php` – sổ cái điểm (earn / redeem / adjust / refund).
  - `Support/LoyaltyService.php` – chuẩn hoá SĐT, tạo/tìm khách, áp điểm, chốt điểm khi thanh toán, điều chỉnh thủ công.
  - `Controllers/CustomerController.php` – danh sách, tra cứu POS, hồ sơ, sửa, điều chỉnh điểm.
  - `Routes/web.php` – `/customers`, `/customers/search`, `/customers/{customer}`.
  - `Views/index.blade.php`, `Views/show.blade.php`.
- CSS: `public/assets/css/customer.css`.
- Cấu hình: `config/loyalty.php`.

## Luồng nghiệp vụ

1. **Gắn khách vào đơn**: khi thu ngân lưu “Ghi chú” (tên + SĐT) hoặc tạo đơn mang về có SĐT, hệ thống chuẩn hoá SĐT (`+84…` → `0…`), tìm hoặc tạo hồ sơ khách rồi gắn `orders.customer_id`.
2. **Dùng điểm**: nút “Điểm thưởng” ở màn hình bán hàng → `POST pos/orders/{order}/points`.
   - Tối thiểu `loyalty.redeem.min_points` (mặc định 10).
   - Tối đa 50% giá trị còn phải trả và không vượt số dư.
   - 1 điểm = 1.000đ (cấu hình `redeem.point_value`).
   - Điểm **chưa bị trừ** ở bước này — chỉ ghi `points_redeemed` / `points_discount` lên đơn.
3. **Thanh toán**: trong transaction checkout, `LoyaltyService::settle()`:
   - Trừ điểm đã dùng (kiểm tra lại số dư, khoá dòng khách).
   - Cộng điểm mới: `floor(tổng sau giảm / 10.000) × hệ số hạng`.
   - Cộng `total_spent`, `total_orders`, cập nhật `last_order_at` và hạng thành viên.
   - Ghi `orders.points_earned`, `orders.loyalty_settled_at` (idempotent, unique `order_id + type`).
4. **Lịch sử mua**: trang hồ sơ khách lấy `orders` theo `customer_id` (mã đơn, thời gian, số món, tổng, điểm cộng/trừ) + tab lịch sử điểm + món yêu thích.

## Hạng thành viên (config/loyalty.php)

| Hạng | Tổng chi tiêu | Hệ số điểm |
|---|---|---|
| Mới | 0đ | ×1 |
| Bạc | ≥ 2.000.000đ | ×1,2 |
| Vàng | ≥ 10.000.000đ | ×1,5 |
| Kim cương | ≥ 30.000.000đ | ×2 |

Có thể chỉnh ngưỡng/hệ số trong `config/loyalty.php` mà không cần sửa code.

## Bảng dữ liệu

- `customers`: `code`, `name`, `phone` (unique), `email`, `birthday`, `address`, `tier`, `points_balance`, `total_spent`, `total_orders`, `last_order_at`, `note`, `is_active`.
- `customer_point_transactions`: `customer_id`, `order_id` (nullable), `type`, `points` (có dấu), `balance_after`, `amount`, `note`, `created_by`; unique `(order_id, type)`.
- `orders`: thêm `customer_id`, `points_discount`, `points_redeemed`, `points_earned`, `loyalty_settled_at`.

Công thức tổng tiền mới:
`total = subtotal − discount_amount − promotion_discount − points_discount`.

## Phân quyền

- Xem danh sách / hồ sơ / tra cứu: mọi tài khoản không phải bếp (`staff` trở lên).
- Sửa hồ sơ, điều chỉnh điểm: `admin` + `manager` (middleware `store.manager`).
- Bếp bị chặn bởi `RestrictKitchenDevice`.

## Hoàn tiền và điểm

Khi duyệt một yêu cầu hoàn tiền (`RefundController::approve`), `LoyaltyService::applyRefund()` chạy trong cùng transaction:

- Tỷ lệ hoàn = tổng đã hoàn / tổng đơn (tính luỹ kế qua các lần hoàn).
- Hoàn lại điểm khách đã dùng: `round(points_redeemed × tỷ lệ)`.
- Thu hồi điểm khách đã tích: `round(points_earned × tỷ lệ)`; nếu khách đã tiêu mất thì chỉ trừ tối đa số dư, phần thiếu được ghi chú trong giao dịch.
- Giảm `total_spent` theo số tiền hoàn, tính lại hạng thành viên.
- Mỗi yêu cầu hoàn tiền lưu `points_restored`, `points_reversed`, `loyalty_applied_at` và sinh giao dịch `type=refund` gắn `order_refund_id`; gọi lại không nhân đôi.

Trang `/pos/refunds` hiển thị cột **Điểm** (+ hoàn / − thu) cho lịch sử hoàn tiền.

## Hết hạn điểm

Cấu hình `config/loyalty.php` → `expiry.enabled`, `expiry.months` (mặc định bật, 12 tháng).

- Mốc tính: lần mua gần nhất (`customers.last_order_at`), chưa từng mua thì dùng `created_at`.
- Quá hạn: toàn bộ số dư về 0, ghi giao dịch `type=expire` (giữ dấu vết trong lịch sử điểm).
- Cron: `loyalty:expire-points` chạy hằng ngày lúc **03:15** (`routes/console.php`).
- Chạy tay / xem trước: `php artisan loyalty:expire-points --dry-run` và `--months=6` để ghi đè số tháng.
- Hồ sơ khách hiển thị ngày điểm sẽ hết hạn nếu không phát sinh mua hàng.

## Bảng dữ liệu (bổ sung)

- `order_refunds`: `points_restored`, `points_reversed`, `loyalty_applied_at`.
- `customer_point_transactions`: thêm `order_refund_id`; bỏ unique `(order_id, type)` để một đơn có thể có nhiều giao dịch hoàn tiền, thay bằng index thường.

## Ghi chú / giới hạn

- Điểm chỉ bị trừ khi đơn thanh toán thành công; huỷ đơn không mất điểm.
- Hết hạn điểm theo chính sách **không mua hàng N tháng**, không phải hết hạn từng điểm theo FIFO.
- Hoàn tiền làm giảm `total_spent` và có thể hạ hạng thành viên; số đơn (`total_orders`) giữ nguyên.

## Gắn hồ sơ cho đơn cũ

Đơn tạo trước khi có tính năng chỉ có tên/SĐT. Chạy một lần:

```bash
php artisan loyalty:backfill --dry-run     # xem trước
php artisan loyalty:backfill               # tạo hồ sơ + gắn đơn + tính lại tổng chi tiêu
php artisan loyalty:backfill --with-points # kèm cộng điểm hồi tố cho đơn completed
```

Lệnh idempotent: chạy lại không nhân đôi điểm (unique `order_id + type`) và luôn tính lại tổng chi tiêu từ đơn `completed`.
