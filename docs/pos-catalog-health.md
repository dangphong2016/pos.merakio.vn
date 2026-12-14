# Cảnh báo thực đơn POS trống

## Vấn đề

Màn gọi món (`/pos/orders/{id}`) chỉ nạp danh mục và sản phẩm **đang bật**:

```php
ProductCategory::where('is_active', true)
    ->with(['products' => fn ($q) => $q->where('is_active', true) ...])
```

Nếu quản trị viên tắt hết danh mục (hoặc tắt hết sản phẩm, tắt hết biến thể)
thì menu trống. Trước đây nhân viên chỉ thấy dòng "Không tìm thấy món phù hợp"
mà không biết lý do, dễ tưởng POS lỗi.

## Giải pháp

`App\Modules\Order\Support\CatalogHealth::check()` kiểm tra nhanh trạng thái
thực đơn và trả về một mảng:

| Khóa | Ý nghĩa |
| --- | --- |
| `ok` | `true` khi còn ít nhất 1 món hiển thị được và có giá bán |
| `reason` | `categories_off`, `products_off`, `products_hidden`, `no_price`, `no_categories`, `no_products` |
| `title` / `message` | Câu cảnh báo tiếng Việt hiển thị trên UI |
| `counts` | Số danh mục/sản phẩm tổng, đang bật, bán được, có giá |
| `can_fix` / `fix_url` / `fix_label` | Nút mở trang quản trị tương ứng (chỉ `role=admin` mới có) |

Các trường hợp được coi là "thực đơn trống":

1. **Chưa có danh mục nào** (`no_categories`) hoặc **toàn bộ danh mục đang tắt** (`categories_off`).
2. **Chưa có sản phẩm nào** (`no_products`) hoặc **toàn bộ sản phẩm đang tắt** (`products_off`).
3. Sản phẩm đang bật nhưng **tất cả nằm trong danh mục đã tắt** (`products_hidden`).
4. Món hiện trong menu nhưng **không còn biến thể/giá bán đang bật** (`no_price`).

## Hiển thị

Partial dùng chung: `app/Modules/Order/Views/pos/partials/catalog-alert.blade.php`.

- **Sơ đồ bàn `/pos`**: banner đỏ ngay dưới banner ca làm việc, trên cảnh báo tồn kho.
- **Màn gọi món `/pos/orders/{id}`**: banner đỏ phía trên thanh tab danh mục; ô
  trống của lưới món cũng đổi câu thành "Thực đơn đang trống… báo quản trị viên".
- **Quản trị `/admin/products` và `/admin/products/categories`**: dùng partial
  riêng `app/Modules/Product/Views/partials/catalog-alert.blade.php` — banner đỏ
  kèm dòng tóm tắt "Danh mục x/y đang bật · Sản phẩm a/b đang bật · n món bán
  được" và nút đi thẳng tới trang cần bật lại. Cạnh tiêu đề luôn có chip
  `Menu POS: n món` (xanh khi có món, đỏ khi 0 món) để admin nắm tình hình ngay
  cả lúc thực đơn khoẻ.

Banner gồm: tiêu đề, mô tả nguyên nhân kèm số liệu, nút **Tải lại** (nhân viên
bấm sau khi quản trị viên sửa), và với admin là nút **Mở quản lý danh mục /
sản phẩm** trỏ đúng trang cần bật lại. Nhân viên không thấy link quản trị
(route `admin.only` sẽ 403), chỉ thấy lời nhắc báo quản trị viên.

CSS: khối `.pos-catalog-alert` cuối phần banner trong `public/assets/css/pos.css`
(tự đổi màu theo dark mode qua biến `--pos-red` / `--pos-red-soft`, mobile
xuống dòng và chia đôi nút).

## Kiểm thử

`tests/Feature/CatalogHealthTest.php` — 9 ca, chạy trên MySQL:

```powershell
$env:DB_CONNECTION="mysql"; $env:DB_DATABASE="admin_sieuthitrasua"
php artisan test --filter=CatalogHealthTest
```

Bao phủ: catalog khoẻ (không cảnh báo), tắt hết danh mục, tắt hết sản phẩm,
sản phẩm nằm trong danh mục tắt, mất biến thể/giá bán, nhân viên không có
link quản trị, và banner hiện/ẩn đúng trên hai trang admin.

## Cách xử lý khi thấy cảnh báo

1. Nhân viên: báo quản trị viên, không tự sửa.
2. Quản trị viên: mở `/admin/products/categories` bật lại danh mục, hoặc
   `/admin/products` bật lại sản phẩm/biến thể.
3. Nhân viên bấm **Tải lại** trên banner để kiểm tra lại; cảnh báo tự mất khi
   có ít nhất một món bán được.
