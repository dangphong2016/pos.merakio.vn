# Toàn vẹn dữ liệu sản phẩm & biến thể

Tài liệu mô tả cách hệ thống bảo vệ dữ liệu khi người dùng xóa sản phẩm/biến thể
trong khi chúng đã gắn với đơn hàng, tồn kho và công thức.

## Vấn đề

`order_items`, `stocks`, `stock_logs`, `stock_receipt_items`, `stock_issue_items`,
`product_variant_recipes` đều tham chiếu `products` / `product_variants`:

| Bảng | Khóa ngoại | Hành vi cũ |
| --- | --- | --- |
| `order_items` | `product_id`, `product_variant_id` | `SET NULL` — mất liên kết biến thể đã bán |
| `stocks` | `product_variant_id` | `CASCADE` — xóa cứng biến thể là mất luôn tồn kho |
| `stock_logs`, `stock_receipt_items`, `stock_issue_items` | `product_variant_id` | `SET NULL` — mất dấu vết nhập/xuất |
| `product_variant_recipes` | `product_variant_id` | `CASCADE` — mất công thức |
| `promotion_items`, `product_modifier_group` | `product_id` | `CASCADE` — mất cấu hình khuyến mãi/tùy chọn |

Thêm vào đó, đơn hàng đang mở (`status` = `draft`/`pending`) vẫn cần
`product_variant_id` để sửa/xóa món. Xóa cứng sản phẩm trong lúc này làm thao
tác trên đơn trả 404 (`ProductVariant::findOrFail`).

## Giải pháp đang áp dụng

### 1. Lưu trữ mềm (soft delete)

- `products` và `product_variants` có cột `deleted_at`
  (`2026_11_26_210001_add_soft_deletes_to_product_tables.php`).
- `Product`, `ProductVariant` dùng trait `SoftDeletes`.
- "Xóa" sản phẩm = ẩn khỏi menu + danh sách bán, **không** xóa hàng. Biến thể
  và công thức vẫn nằm trong DB; `order_items` giữ nguyên khóa ngoại.
- Ảnh sản phẩm/biến thể **không** bị xóa khi lưu trữ, nên khôi phục lại là đủ
  hiển thị như trước.
- `OrderItem::product()` / `OrderItem::variant()` dùng `withTrashed()` để lịch
  sử đơn hàng vẫn tra cứu được sản phẩm đã lưu trữ.

### 2. Chặn lưu trữ khi còn đơn chưa thanh toán

`ProductController@destroy` đếm số đơn `draft`/`pending` có chứa sản phẩm. Nếu
> 0, từ chối và yêu cầu thanh toán/hủy đơn trước. Nhờ vậy các thao tác sửa món
trên đơn đang mở không bị 404.

### 3. Snapshot trong đơn hàng

`order_items` đã lưu sẵn `name` (tên món + biến thể), `unit_price`, `quantity`,
`line_total` tại thời điểm bán. Kể cả khi sản phẩm đổi giá/đổi tên về sau, hóa
đơn cũ vẫn đúng số tiền và đúng tên đã bán.

### 4. Biến thể bị bỏ khỏi form cũng chỉ lưu trữ

`ProductController@syncVariants` không xóa cứng biến thể nữa. Nếu người dùng
thêm lại biến thể trùng tên với biến thể đã lưu trữ, hệ thống **khôi phục**
dòng cũ (giữ id, công thức và liên kết đơn hàng) thay vì tạo dòng mới — tránh
vi phạm unique `product_variants(product_id, name)`.

### 5. Khôi phục

- Bộ lọc trạng thái **“Đã lưu trữ”** trên trang danh sách sản phẩm.
- Nút **Khôi phục** khôi phục sản phẩm và đúng các biến thể bị lưu trữ cùng
  thời điểm (`deleted_at` bằng nhau), không làm sống lại biến thể đã bị bỏ từ trước.
- Route: `PATCH /admin/products/{product}/restore` (`admin.products.restore`).

### 6. Nhật ký

Các hành động mới được ghi vào `activity_logs`:
`product.variant_price`, `product.archive`, `product.restore`.

## Đổi giá nhanh trên trang danh sách

- Mỗi biến thể hiển thị tên + ô giá + nút lưu ngay trong cột **Biến thể & giá bán**.
- Sửa giá → nút chuyển trạng thái “dirty”; bấm nút hoặc Enter để lưu.
- `PATCH /admin/products/{product}/variants/{variant}/price`
  (`admin.products.variants.price`) trả JSON, validate `price >= 0`.
- Server kiểm tra biến thể thuộc đúng sản phẩm, ghi audit log kèm giá cũ/mới.
- Lỗi mạng/validate: giá quay về giá trị cũ và hiện toast lỗi.

## Việc còn lại (khuyến nghị)

- Dữ liệu cũ đã bị xóa cứng trước bản này không thể khôi phục; chỉ áp dụng cho
  thao tác từ nay.
- Nếu cần xóa vĩnh viễn thật (dọn dữ liệu test), dùng `forceDelete()` có kiểm
  soát ở tầng vận hành — không đưa lên UI.
