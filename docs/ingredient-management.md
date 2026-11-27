# Module quản lý nguyên liệu

Danh mục nguyên liệu pha chế (đường, sữa, trà, topping…) kèm đơn vị cơ sở và quy đổi nhiều đơn vị.
Chỉ tài khoản `role=admin` truy cập được (`auth` + `admin.only`).

## Bảng dữ liệu

| Bảng | Vai trò |
| --- | --- |
| `ingredients` | Nguyên liệu. `unit_id` là **đơn vị cơ sở**; `stock_quantity` và `reference_price` luôn tính theo đơn vị này. |
| `ingredient_groups` | Nhóm nguyên liệu (Trà, Sữa, Đường, Topping…). |
| `ingredient_units` | Quy đổi: mỗi dòng là 1 đơn vị của nguyên liệu + `conversion_factor` = số đơn vị cơ sở cho 1 đơn vị đó. `is_default` chọn đơn vị hiển thị. |
| `units` | Danh mục đơn vị dùng chung (g, kg, ml, l, bao, thùng…), duy nhất theo cặp (`type`, `symbol`). |

Quy ước quy đổi: đường có đơn vị cơ sở `g` thì `kg → 1000`, `bao → 5000`. Mọi tồn kho, giá và công thức
(`product_variant_recipes.base_quantity`) đều quy về đơn vị cơ sở để cộng trừ chính xác.

## Mã nguồn

| Tập | Vai trò |
| --- | --- |
| `app/Modules/Ingredient/Models/*` | `Ingredient`, `IngredientGroup`, `IngredientUnit`, `Unit` (accessor hiển thị tồn kho/giá). |
| `app/Modules/Ingredient/Controllers/IngredientController.php` | Danh sách, thêm/sửa, bật-tắt, xóa nguyên liệu + đồng bộ bảng quy đổi. |
| `app/Modules/Ingredient/Controllers/IngredientGroupController.php` | CRUD nhóm nguyên liệu. |
| `app/Modules/Ingredient/Controllers/UnitController.php` | CRUD đơn vị tính. |
| `app/Modules/Ingredient/Requests/*` | Chuẩn hóa mã, hệ số quy đổi, chặn trùng đơn vị, ép dòng đơn vị cơ sở hệ số 1. |
| `app/Modules/Ingredient/Routes/web.php` | Prefix `admin/ingredients`, tên route `admin.ingredients.*`. |
| `app/Modules/Ingredient/Views/*` | `ingredients/index`, `ingredients/form`, `groups/*`, `units/*` (namespace `ingredient::`). |
| `public/assets/css/ingredient.css` | Khối `ig-*`, dùng token màu của `pos.css` (sáng/tối). |

Menu: mục **Kho nguyên liệu** trong `resources/views/layouts/partials/nav-menu.blade.php`.
Nhật ký: category `ingredient` + các action `ingredient.*` trong `App\Modules\Audit\Models\ActivityLog`.

## Quy tắc nghiệp vụ

- Đơn vị cơ sở **không đổi được** sau khi tạo: đổi sẽ làm sai lệch tồn kho, giá và công thức đã ghi.
- Form luôn gửi kèm dòng đơn vị cơ sở (`conversion_factor = 1`); server ép lại hệ số này và chỉ giữ 1 dòng `is_default`.
- Tồn kho **không sửa trực tiếp** ở trang sửa — chỉ thay đổi qua phiếu nhập/xuất kho.
- Xóa nguyên liệu bị chặn khi còn tham chiếu (công thức món, tồn kho, phiếu nhập/xuất, biến động kho) hoặc còn tồn kho → dùng "Tạm ẩn".
- Xóa nhóm bị chặn khi nhóm còn nguyên liệu; xóa đơn vị bị chặn khi đơn vị đang được dùng.
- Xóa nguyên liệu sẽ xóa kèm các dòng `ingredient_units` (FK `ON DELETE CASCADE`).
