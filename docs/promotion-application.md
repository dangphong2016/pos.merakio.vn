# Áp dụng khuyến mãi vào đơn POS

## Luồng sử dụng

1. Thu ngân mở đơn tại `/pos/orders/{order}`.
2. Bấm nút **Khuyến mãi** ở khối tổng tiền (hoặc mở hộp thoại khuyến mãi).
3. Hệ thống liệt kê các chương trình đang phát hành kèm mức giảm tính sẵn cho đơn hiện tại.
   Chương trình không đủ điều kiện vẫn hiển thị kèm lý do (đơn tối thiểu, ngoài khung giờ, hết lượt...).
4. Chọn **Áp dụng**. Mức giảm do server tính, client không gửi số tiền.
5. Đơn thay đổi món thì mức giảm được tính lại tự động. Nếu khuyến mãi không còn đủ điều kiện,
   hệ thống bỏ khuyến mãi khỏi đơn và hiện thông báo.
6. Khi bấm **Thanh toán**, server kiểm tra lại lần cuối; khuyến mãi hết hiệu lực sẽ chặn thanh toán
   để thu ngân xử lý, tránh âm thầm mất giảm giá.
7. Thanh toán thành công mới ghi nhận lượt dùng (`used_count`, bảng `promotion_usages`).

## Quy tắc tính

| Loại | Điều kiện | Mức giảm |
| --- | --- | --- |
| `voucher_percent` | Đang chạy, trong ngày, đủ đơn tối thiểu, còn lượt, đúng SĐT nếu giới hạn/khách | `%` × tiền các món áp dụng (toàn menu hoặc món chỉ định), chặn bởi mức giảm tối đa |
| `combo` | Đơn có đủ từng món với số lượng yêu cầu | Giá lẻ của nhóm món − giá combo; không áp dụng nếu không rẻ hơn giá lẻ |
| `happy_hour` | Đúng thứ trong tuần và trong khung giờ | Như voucher `%` |

Mức giảm làm tròn tới 100đ. Giảm giá thủ công và giảm giá khuyến mãi tách riêng:
`orders.discount_amount` (thủ công) + `orders.promotion_discount` (khuyến mãi).
Tổng đơn = `subtotal − discount_amount − promotion_discount`.

## Dữ liệu

- `orders.promotion_id`, `promotion_code`, `promotion_name`, `promotion_discount`: chương trình đang gắn.
- `promotion_usages`: một dòng/đơn đã thanh toán, dùng để chặn `per_customer_limit`.
- `used_count` tăng khi thanh toán; báo cáo doanh thu và tổng kết ca cộng cả `promotion_discount`.

## API nội bộ (auth)

- `GET /pos/orders/{order}/promotions` — danh sách + đánh giá điều kiện.
- `POST /pos/orders/{order}/promotions` — `{ promotion_id }`, áp dụng.
- `DELETE /pos/orders/{order}/promotions` — bỏ khuyến mãi.

Logic tập trung tại `app/Modules/Promotion/Support/PromotionEngine.php`.
