# Bàn & khu vực + QR gọi món tại bàn

## Tổng quan

- **Quản lý bàn & khu vực**: sơ đồ bàn theo khu vực, sức chứa, thứ tự, đặt trước,
  tạm ẩn bàn, mã QR riêng cho từng bàn.
- **QR gọi món**: khách quét mã dán trên bàn → mở menu công khai → chọn món/tùy chọn
  → gửi đơn. Đơn đi thẳng vào **module Order sẵn có**: hiện trên sơ đồ bàn POS,
  xuống màn hình bếp (KDS), in phiếu bếp/tem ly và thanh toán như mọi đơn khác.

Không có bảng đơn hàng mới: QR chỉ là một **nguồn tạo đơn** (`orders.source = qr`).

## Cấu trúc

| Đường dẫn | Vai trò |
| --- | --- |
| `app/Modules/Dining/Controllers/DiningController.php` | Tổng quan sơ đồ bàn |
| `app/Modules/Dining/Controllers/AreaController.php` | CRUD khu vực |
| `app/Modules/Dining/Controllers/TableController.php` | CRUD bàn, đặt trước, tạm ẩn |
| `app/Modules/Dining/Controllers/QrController.php` | Trang in QR, tạo lại token |
| `app/Modules/Dining/Controllers/PublicMenuController.php` | Menu công khai + nhận đơn |
| `app/Modules/Dining/Support/MenuCatalog.php` | Danh mục món cho menu QR |
| `app/Modules/Dining/Requests/*` | Validate khu vực, bàn, đơn QR |
| `app/Modules/Order/Models/DiningArea.php`, `DiningTable.php` | Model dùng chung với POS |
| `public/assets/css/dining.css` | UI quản lý + CSS in QR |
| `public/assets/css/menu.css`, `js/menu.js` | Menu QR (Alpine.js) |
| `public/assets/js/qrcode.js` | Sinh QR phía client (offline, không gọi API ngoài) |

## Route

| Method | URI | Name | Quyền |
| --- | --- | --- | --- |
| GET | `/admin/dining` | `admin.dining.index` | admin |
| GET/POST | `/admin/dining/areas...` | `admin.dining.areas.*` | admin |
| PATCH | `/admin/dining/areas/{area}/status` | `admin.dining.areas.toggle` | admin |
| GET/POST/PUT/DELETE | `/admin/dining/tables...` | `admin.dining.tables.*` | admin |
| PATCH | `/admin/dining/tables/{table}/status` | `admin.dining.tables.status` | admin |
| PATCH | `/admin/dining/tables/{table}/active` | `admin.dining.tables.active` | admin |
| POST | `/admin/dining/tables/{table}/qr` | `admin.dining.tables.qr` | admin |
| GET | `/admin/dining/qr` | `admin.dining.qr` | admin |
| GET | `/menu/{token}` | `dining.menu.show` | công khai (throttle 60/phút) |
| POST | `/menu/{token}` | `dining.menu.order` | công khai (throttle 20/phút) |

Toàn bộ `/admin/dining/*` dùng middleware `auth` + `admin.only`: **chỉ role
`admin`** mới vào được. `manager`, `staff` và `kitchen` nhận 403 (manager/staff)
theo mặc định; mục **Bàn & khu vực** cũng bị ẩn khỏi menu chức năng topbar.
Manager, nhân viên và khách chỉ còn dùng được **menu QR gọi món công khai**
(`/menu/{token}` — mở bằng cách quét mã dán trên bàn, không cần tài khoản).
Nhân viên vẫn thấy đơn QR trên POS/KDS như đơn thường.

## Dữ liệu

Migration:

- `2026_11_24_090001_create_dining_layout_tables.php` — tạo `dining_areas`,
  `dining_tables` nếu còn thiếu (schema cũ được tạo tay trên máy chủ).
- `2026_11_27_100001_add_qr_ordering_columns.php` — thêm:
  - `dining_tables.qr_token` (48 ký tự, unique, tự sinh khi tạo bàn)
  - `dining_tables.is_active` (tạm ẩn bàn)
  - `orders.source` (`pos` mặc định, `qr` cho đơn khách tự gọi)

Bàn chưa có token sẽ được cấp token trong migration, nên QR hoạt động ngay sau khi migrate.

## Luồng QR

1. Khách quét QR → `GET /menu/{qr_token}`.
2. Server tìm bàn theo token; nếu bàn/khu vực đang tạm ẩn → hiện thông báo ngừng phục vụ.
3. Menu chỉ hiện danh mục/món/biến thể/tùy chọn **đang bật** (`MenuCatalog`).
4. Khách chọn món, gửi `POST /menu/{qr_token}` (JSON).
5. Server:
   - Kiểm tra token, bàn đang hoạt động, món/biến thể còn bán.
   - **Chốt giá từ DB** qua `ModifierSelection::resolve()` — không tin giá client.
   - Khóa bàn + đơn đang mở trong transaction.
   - Chưa có đơn mở → tạo `orders` (`type=dine_in`, `source=qr`, `status=pending`).
     Đã có đơn mở → **cộng món vào đúng đơn đó** (gọi thêm).
   - Món mới: `status=queued`, `sent_to_kitchen_at=now()` → xuất hiện ngay trên KDS.
   - Bàn chuyển `occupied`; ghi nhật ký `order.qr`; phát realtime `order.qr`.
6. Khách thấy mã đơn, tổng tiền; nhân viên phục vụ và thu tiền tại quầy như bình thường.

## Quy tắc nghiệp vụ

- Mỗi bàn chỉ có **một đơn mở** (unique index `orders_open_table_unique`, đã có sẵn).
- Bàn đang có đơn mở: không tạm ẩn, không đổi sang "Bàn trống"/"Đặt trước"
  (trạng thái do đơn quyết định).
- Khu vực còn bàn: không xóa. Bàn đã có lịch sử đơn: không xóa — dùng **tạm ẩn**.
- Tạm ẩn khu vực chặn QR của toàn bộ bàn trong khu; đang có đơn mở thì không cho tạm ẩn.
- Đơn QR không gắn ca (khách gọi ngoài giờ mở ca vẫn được); khi thu tiền vẫn bắt buộc
  có ca mở như quy tắc hiện hành.

## In mã QR

1. Vào **Chức năng → Bàn & khu vực → In mã QR**.
2. Chọn khu vực (hoặc tất cả) → **In N mã**.
3. Khổ A4, tỉ lệ 100%; mỗi bàn một thẻ, tự động ngắt trang hợp lý.

**Tạo lại mã**: trong trang sửa bàn, nút *Tạo lại mã* đổi `qr_token`; mọi bản in cũ
hết hiệu lực ngay. Dùng khi mã bị lộ hoặc in hỏng.

## Bảo mật

- Token 48 ký tự ngẫu nhiên (`Str::random`), không đoán được, thu hồi được.
- Giới hạn tần suất GET/POST; giới hạn 30 dòng món và 20 phần mỗi dòng.
- Giá, tùy chọn, trạng thái món đều kiểm tra lại phía server.
- Nội dung khách nhập bị cắt độ dài (`customer_name` 100, ghi chú 300/200 ký tự).
- Menu công khai đặt `noindex, nofollow`.

## Kiểm thử

```powershell
# Chạy trên MySQL hiện hữu (test tự rollback)
$env:DB_CONNECTION='mysql'; $env:DB_DATABASE='admin_sieuthitrasua'
D:\laragon\bin\php\php-8.4.5-nts-Win32-vs17-x64\php.exe artisan test --filter=DiningQrOrderingTest
```

Bộ test phủ: tạo khu vực/bàn + token QR, chặn xóa khu vực còn bàn, phân quyền staff,
khách gửi đơn QR (đơn vào bếp, bàn occupied), gọi thêm cộng dồn cùng đơn, thiếu tùy
chọn bắt buộc bị 422, bàn tạm ẩn không nhận đơn.

## Vận hành

- Sau khi deploy: `php artisan migrate --force`, `php artisan optimize:clear`.
- Job `pos:reconcile-tables` vẫn chạy mỗi phút để tự cân bằng trạng thái bàn.
- Sao lưu: `dining_areas`, `dining_tables` (chứa token QR) nằm chung DB POS.
