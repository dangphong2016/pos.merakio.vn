# Module quản lý kho

Quản lý nhập – xuất – tồn cho **nguyên liệu** (theo đơn vị đa dạng) và **sản phẩm bán trực tiếp** (`products.type = direct`).
Mọi biến động đều ghi vào `stock_movements` (append-only), kèm số dư sau giao dịch để đối soát.

## Luồng nghiệp vụ

| Nguồn | Nhập kho | Xuất kho |
| --- | --- | --- |
| Nhân viên lập phiếu | `stock_receipts` + `stock_receipt_items` | `stock_issues` + `stock_issue_items` |
| Bán hàng (thanh toán đơn) | — | `OrderController@checkout` → `StockService::deductForOrder()` |
| Hoàn trả đơn (hoàn tiền toàn bộ) | `RefundController@approve` → `StockService::restockOrder()` | — |
| Kiểm kê / điều chỉnh | `StockService::adjust()` (delta dương) | `StockService::adjust()` (delta âm) |

- Sản phẩm `direct`: trừ/cộng `products.stock_quantity` theo số lượng món (đơn vị "phần").
- Sản phẩm `recipe`: trừ/cộng từng nguyên liệu theo `product_variant_recipes.base_quantity × số lượng món`.
- Sản phẩm `none`: không ảnh hưởng kho.
- Bán hàng **không bị chặn** khi thiếu tồn (tránh gián đoạn quầy); phiếu xuất tay **bị chặn** nếu vượt tồn.
- Hoàn tiền một phần không cộng kho vì không xác định được món khách trả; hoàn toàn bộ mới cộng lại toàn đơn.

## Bảng dữ liệu

| Bảng | Vai trò |
| --- | --- |
| `warehouses`, `suppliers` | Danh mục kho và nhà cung cấp (dùng cho đầu phiếu). |
| `stock_receipts`, `stock_receipt_items` | Phiếu nhập và dòng chi tiết. Đầu phiếu là chứng từ bất biến. |
| `stock_issues`, `stock_issue_items` | Phiếu xuất chủ động và dòng chi tiết. |
| `stock_movements` | Nhật ký mọi biến động: `item_type`, `direction`, `source`, `quantity`, `balance_after`, giá vốn, chứng từ, người thao tác. |
| `ingredients.stock_quantity` | Tồn nguyên liệu theo **đơn vị cơ sở** (`unit_id`). |
| `products.stock_quantity` | Tồn sản phẩm direct theo "phần". |
| `ingredients.low_stock_threshold`, `products.low_stock_threshold` | Ngưỡng cảnh báo sắp hết (0 = tắt). |

Quy đổi đơn vị: `ingredient_units.conversion_factor` = số đơn vị cơ sở cho 1 đơn vị nhập.
Ví dụ đường cơ sở `g`: `kg → 1000`, `bao → 5000`. Giá nhập lưu trên 1 đơn vị cơ sở, giá trị dòng = SL nhập × đơn giá nhập.

## Màn hình

| Route | Màn hình |
| --- | --- |
| `admin.stock.inventory` | Tồn kho nguyên liệu + sản phẩm direct, cảnh báo sắp hết/hết hàng, điều chỉnh kiểm kê, đặt ngưỡng cảnh báo. |
| `admin.stock.receipts.*` | Danh sách / lập / xem phiếu nhập. |
| `admin.stock.issues.*` | Danh sách / lập / xem phiếu xuất. |
| `admin.stock.movements.index` | Nhật ký biến động, lọc theo mặt hàng, nguồn, chiều, khoảng ngày. |
| `admin.stock.suppliers.*` | Danh mục nhà cung cấp (chỉ admin): danh sách, thêm/sửa, bật – tạm ngưng, xóa khi chưa có phiếu nhập. |

Nhân viên (trừ tài khoản bếp — `RestrictKitchenDevice` chặn mặc định) được thao tác. Menu: mục **Kho hàng** trong `resources/views/layouts/partials/nav-menu.blade.php`.

### Danh mục nhà cung cấp

- Chỉ `role = admin` truy cập (`admin.only` + `SupplierRequest::authorize()`), menu ẩn với nhân viên/quản lý.
- Mã tự sinh `NCC###` khi để trống; mã và tên là duy nhất.
- Nhà cung cấp `is_active = false` bị ẩn khỏi ô chọn khi lập phiếu nhập, dữ liệu phiếu cũ giữ nguyên.
- Không xóa được nhà cung cấp đã gắn phiếu nhập (`stock_receipts.supplier_id`); dùng **Tạm ngưng** để giữ lịch sử. Tên nhà cung cấp vẫn được chụp vào `stock_receipts.supplier` tại thời điểm lập phiếu.
- Mọi thao tác ghi `ActivityLogger` (`stock.supplier_*`).

## Mã nguồn

| Tập tin | Vai trò |
| --- | --- |
| `app/Modules/Stock/Support/StockService.php` | Điểm duy nhất ghi tồn + `stock_movements`; nhập, xuất, điều chỉnh, trừ kho khi bán, cộng kho khi hoàn đơn. |
| `app/Modules/Stock/Models/*` | `StockReceipt`, `StockReceiptItem`, `StockIssue`, `StockIssueItem`, `StockMovement`, `Warehouse`, `Supplier`. |
| `app/Modules/Stock/Controllers/*` | `InventoryController`, `ReceiptController`, `IssueController`, `MovementController`, `SupplierController`. |
| `app/Modules/Stock/Requests/*` | Validate phiếu nhập/xuất, điều chỉnh và ngưỡng; kiểm tra đơn vị thuộc nguyên liệu, sản phẩm phải là direct. |
| `app/Modules/Stock/Views/*` | Giao diện namespace `stock::`. |
| `public/assets/css/stock.css` | Khối `st-*`, dùng token màu của `pos.css` (sáng / tương phản / tối). |

## Ghi chú kỹ thuật

- Ghi kho chạy trong transaction và `lockForUpdate` từng mặt hàng, sắp xếp dòng theo `item_type + id` để tránh deadlock.
- `deductForOrder()` và `restockOrder()` idempotent theo `source + source_type + source_id`.
- Xóa nguyên liệu đang có tồn kho hoặc đã có biến động vẫn bị chặn bởi kiểm tra hiện có của module Ingredient; lịch sử kho không bị xóa theo.
- Chạy migration: `php artisan migrate` (migration `2026_11_26_230001_create_stock_management_tables`).
