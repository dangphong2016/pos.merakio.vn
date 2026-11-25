# Lộ trình nâng cấp giao diện POS

Tài liệu gợi ý nâng cấp cho màn hình POS đầu tiên (sơ đồ bàn + gọi món). Sắp theo mức ưu tiên.

## Giai đoạn 1 — Hoàn thiện vận hành tại quầy (1–2 tuần)

1. **Chuyển bàn / gộp bàn / tách đơn**
   - Kéo-thả đơn giữa 2 bàn, gộp nhiều đơn cùng bàn, tách 1 số món sang đơn mới.
   - UI: modal "Chuyển bàn" hiển thị sơ đồ bàn thu nhỏ, bàn đích phải trống.
2. **In tạm tính & in bill**
   - Mẫu phiếu 80mm, in qua `window.print()` với CSS `@media print` riêng, hoặc máy in nhiệt qua ESC/POS.
   - Nút "In tạm tính" trước khi thanh toán, "In bill" sau khi hoàn tất.
3. **Trạng thái bàn theo thời gian thực**
   - Polling 10–15s hoặc Laravel Reverb + Echo để nhiều quầy cùng thấy trạng thái bàn.
   - Badge "đơn mở lâu" (quá 45 phút) đổi màu cảnh báo.
4. **Tìm món bằng mã vạch / phím tắt**
   - Ô quét mã vạch: nhập `product.code` + Enter là thêm món.
   - Phím tắt: `F2` tìm bàn, `F4` thanh toán, `F8` gửi bếp, `Esc` đóng modal.
5. **Phân quyền thao tác**
   - `staff`: tạo đơn, gửi bếp, thanh toán.
   - `manager`/`admin`: thêm giảm giá, hủy đơn, xem doanh thu, mở/đóng ca.
   - Middleware + gate theo `role`, ẩn/hiện nút tương ứng.

## Giai đoạn 2 — Tăng tốc thao tác (2–4 tuần)

6. **Tuỳ chọn món (topping, đá, đường, size)**
   - Bảng `product_options` + `product_option_values`, lưu snapshot vào `order_item_options`.
   - UI: bottom-sheet chọn nhanh "Ít đá / Không đường / Trân châu +5k" bằng chip.
7. **Màn hình bếp (KDS)**
   - Cột: Chờ làm → Đang làm → Xong. Card món theo đơn, đếm thời gian.
   - Module mới `Kitchen`, route `/kitchen`, màn hình riêng cho tablet.
8. **Quản lý ca & két tiền**
   - Mở ca (tiền đầu két), đóng ca (đối soát tiền mặt/chuyển khoản), báo cáo lệch.
   - Bảng `cash_shifts`, `cash_movements`.
9. **Khách hàng thân thiết**
   - Tra SĐT tại quầy, tích điểm, đổi điểm, hạng thành viên.
   - Gợi ý: dùng bảng `customers`, `loyalty_transactions`.
10. **Ưu đãi / voucher**
    - Mã giảm giá theo % hoặc số tiền, điều kiện đơn tối thiểu, giới hạn lượt dùng.

## Giai đoạn 3 — Quản trị & báo cáo (1–2 tháng)

11. **Dashboard doanh thu**
    - Doanh thu theo giờ/ngày/tuần, top món, tỉ lệ mang về vs tại bàn, giá trị đơn trung bình.
    - Biểu đồ nhỏ (sparkline) ngay trong màn hình POS, bấm mở báo cáo đầy đủ.
12. **Quản lý menu tại quầy**
    - Bật/tắt món "hết hàng" trong 1 chạm (đồng bộ `products.is_active` hoặc bảng `out_of_stock`).
    - Sắp xếp lại thứ tự món / danh mục bằng kéo-thả.
13. **Trừ kho tự động**
    - Khi thanh toán: trừ `stocks` theo recipe (`product_variant_recipes`) và ghi `stock_logs`.
    - Cảnh báo nguyên liệu sắp hết trên topbar.
14. **Đồng bộ nhiều chi nhánh**
    - `store_id` cho bàn/đơn/kho, chuyển đổi chi nhánh ở topbar, báo cáo hợp nhất.

## Gợi ý cải thiện giao diện ngay (không cần backend mới)

- **Thêm ảnh món**: hiện `products.image` trỏ tới file không còn tồn tại, POS đang fallback icon. Cần upload/đồng bộ ảnh vào `storage/app/public/products` và `php artisan storage:link`.
- **Nhóm bàn theo khu vực có tiêu đề**: thay vì chỉ tab, có thể hiển thị tiêu đề khu vực khi ở tab "Tất cả".
- **Hiển thị số khách**: thêm bước chọn số khách khi mở bàn (dùng `dining_tables.capacity` làm mặc định).
- **Skeleton loading** cho lần tải đầu và khi polling trạng thái bàn.
- **Chế độ màn hình lớn (Kiosk)**: ẩn topbar phụ, tăng kích thước thẻ bàn cho màn 21–24 inch.
- **Dark mode**: đã có biến CSS trong `:root`, chỉ cần bộ giá trị cho `[data-theme="dark"]`.
- **Âm thanh phản hồi**: tiếng "ting" khi thêm món / thanh toán thành công (tuỳ chọn trong cài đặt).

## Ghi chú kỹ thuật

- Toàn bộ API trả về payload đơn hàng qua `App\Modules\Order\Support\OrderPayload` → thêm field mới ở một chỗ, front-end nhận ngay.
- Giá tiền dùng `decimal(12,2)` và định dạng `vnd()` ở server, `money()` ở client.
- Nên bọc các thao tác gộp/tách/chuyển bàn trong `DB::transaction` và khóa đơn (`lockForUpdate`) để tránh tranh chấp khi nhiều quầy.
