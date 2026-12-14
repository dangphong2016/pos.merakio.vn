# Module Product — Quản lý sản phẩm / thực đơn POS

Quản trị menu cho app POS: sản phẩm, biến thể, công thức pha chế và danh mục món.
Trang quản trị (`/admin/products*`) chỉ dành cho `role=admin` (`auth` + `admin.only`).
Trang **xem công thức pha chế** `/recipes` chỉ đọc, mọi tài khoản đã đăng nhập đều tra cứu được
(riêng tài khoản `kitchen` vẫn bị `RestrictKitchenDevice` giữ ở màn hình bếp theo chính sách fail-closed).

## Bảng dữ liệu

| Bảng | Vai trò |
| --- | --- |
| `products` | Món bán. `type` = `recipe` (pha chế) \| `direct` (bán trực tiếp) \| `none` (không quản kho). |
| `product_categories` | Danh mục món (Trà sữa, Cà phê, Topping…). |
| `product_variants` | Biến thể của món (Size M/S/L…). Mỗi sản phẩm bắt buộc ≥ 1 biến thể. `recipe_note` = ghi chú công thức riêng cho biến thể. |
| `product_variant_recipes` | Công thức của từng biến thể: `ingredient_id`, `unit_id`, `quantity` và `base_quantity` quy về đơn vị cơ sở. |
| `product_modifier_group` | Gán nhóm tùy chọn (topping, mức đường…) cho sản phẩm. |

`base_quantity = quantity × conversion_factor`, lấy hệ số từ `ingredient_units`
(đơn vị cơ sở của nguyên liệu có hệ số 1). Dùng để trừ kho và tính giá vốn:
`base_quantity × ingredients.reference_price`.

`product_variants.recipe_note` (text, nullable) là ghi chú công thức riêng của từng
biến thể — ví dụ cách ủ trà, thứ tự cho nguyên liệu, mẹo pha — không thay thế định
lượng trong `product_variant_recipes`. Form tạo/sửa sản phẩm hiển thị ô "Ghi chú
công thức" trong phần công thức pha chế của mỗi biến thể khi `type=recipe`.

## Giao diện biến thể (2026-12-14)

Form sản phẩm hiển thị mỗi biến thể thành một thẻ có **màu nhận diện riêng** (6 màu lặp lại theo
`variant.color`, gán ổn định khi tạo): badge chữ cái đầu, viền trái, chip giá/giá vốn và dòng công thức
cùng màu. Khi có **>2 biến thể**, các thẻ tự thu gọn (chỉ mở biến thể đầu) và có thanh chip dính dưới
topbar để nhảy nhanh tới từng biến thể; nút “Mở rộng/Thu gọn tất cả” nằm trên header mục.
Khi validate lỗi ở `variants.*`, tất cả thẻ tự mở để thấy ô sai. Logic ở `window.productForm`
(`variantClasses()`, `navChipClasses()`, `toggleVariant()`, `focusVariant()`), CSS `pd-accent-*`,
`pd-variant-nav*` trong `public/assets/css/product.css`.

## Cấu hình upload ảnh

`config/uploads.php` đọc từ `.env`:

```
UPLOAD_DIR=public/uploads                                  # thư mục gốc (tương đối base_path hoặc tuyệt đối)
UPLOAD_BASE_URL=https://dev_admin.sieuthitrasua.vn/uploads  # URL công khai
PRODUCT_IMAGE_DIR=products                                  # thư mục con ảnh sản phẩm
PRODUCT_VARIANT_IMAGE_DIR=variants                          # thư mục con ảnh biến thể
SETTING_IMAGE_DIR=settings                                  # thư mục con ảnh module Cấu hình (logo…)
# PRODUCT_IMAGE_BASE_URL / PRODUCT_VARIANT_IMAGE_BASE_URL   # (tuỳ chọn) ghi đè base URL từng loại
# SETTING_IMAGE_BASE_URL                                     # (tuỳ chọn) ghi đè base URL ảnh cấu hình
```

Dev hiện tại dùng chung thư mục `public/uploads` của app admin
(`D:/www/admin.sieuthitrasua.vn/public/uploads`) nên ảnh phục vụ đúng domain
`dev_admin.sieuthitrasua.vn`. Khi triển khai độc lập, đổi `UPLOAD_DIR` về
`public/uploads` của app này.

Giá trị lưu trong DB là đường dẫn tương đối `products/<file>` hoặc
`variants/<file>`; URL đầy đủ do `App\Modules\Product\Support\ImageStore::url()`
ghép từ `UPLOAD_BASE_URL`. Ảnh cũ dạng URL tuyệt đối được giữ nguyên.

## Luồng xử lý

- `ProductController` — CRUD sản phẩm, đồng bộ biến thể + công thức, gán nhóm tùy chọn.
  Ảnh mới lưu trước, transaction DB sau; lỗi thì xóa ảnh vừa lưu. Ảnh cũ bị thay/xóa
  được dọn sau khi commit.
- `ProductCategoryController` — CRUD danh mục, chặn xóa khi còn sản phẩm.
- `ProductRequest` — chuẩn hóa mã tự sinh (`SP###`), giá, định lượng; validate
  ≥ 1 biến thể, mỗi biến thể recipe phải có ≥ 1 nguyên liệu, đơn vị phải thuộc
  nguyên liệu đã chọn, tên biến thể không trùng (không phân biệt hoa thường).
- Chuyển `type` khỏi `recipe` sẽ xóa công thức của mọi biến thể.

## Xem công thức pha chế (chỉ đọc)

`RecipeController@index` → `GET /recipes` (route `recipe.index`, middleware `auth`).
Mục menu topbar **Thực đơn → Công thức pha chế**. Luồng hiển thị: sản phẩm
(`products.type=recipe`) → biến thể & công thức → bảng nguyên liệu + định lượng
+ ghi chú công thức của từng biến thể (`product_variants.recipe_note`).

- Chỉ đọc: không có route tạo/sửa/xoá; không hiện nút quản trị.
- Bộ lọc `q` (tên/mã sản phẩm) và `category`; `?product=<id>` tự mở sản phẩm đó.
- Nút **In công thức** mở toàn bộ thẻ trước khi gọi `window.print()`; CSS in ẩn
  topbar/bộ lọc/thống kê.
- Định lượng hiện theo đơn vị đã khai báo (`quantity_label`), kèm cột **Quy đổi**
  sang đơn vị cơ sở khi đơn vị khác đơn vị gốc của nguyên liệu.
- View `Views/recipe/index.blade.php`, CSS `public/assets/css/recipe.css` (prefix `rc-`).

## Routes

`/admin/products` (index/create/store/edit/update/status/destroy/restore) và
`/admin/products/categories`; cập nhật nhanh giá biến thể:
`PATCH /admin/products/{product}/variants/{variant}/price` — xem `Routes/web.php`.

## Lưu trữ & toàn vẹn dữ liệu

Sản phẩm/biến thể dùng **soft delete**: xóa = lưu trữ, không mất liên kết với
`order_items`, `stocks`, `stock_logs` hay công thức. Chặn lưu trữ khi sản phẩm
còn nằm trong đơn chưa thanh toán. Chi tiết: `docs/product-data-integrity.md`.

## Ghi chú UI

- Blade + Alpine; component `window.productForm` khai báo trong `Views/form.blade.php`.
- Lựa chọn nguyên liệu/đơn vị được render sẵn phía server (`@foreach`) thay vì `x-for`
  trong `<select>`: option có sẵn ngay khi Alpine khởi tạo nên `x-model` chọn đúng giá trị.
  Đơn vị không thuộc nguyên liệu bị `x-bind:disabled`; khi đổi nguyên liệu, JS tự chọn
  đơn vị hợp lệ đầu tiên. (Nếu dùng `x-for` trong `<select>`, giá trị ban đầu sẽ rỗng và
  form có thể submit sai.)
- CSS: `public/assets/css/product.css` (prefix `pd-`).
