# POS Siêu Thị Trà Sữa

Ứng dụng **POS tính tiền tại quầy** cho quán cà phê / trà sữa, xây dựng trên **Laravel 13** với kiến trúc multi-module.

- Domain dev: <https://dev_pos.sieuthitrasua.vn>
- Source: `D:\www\pos.sieuthitrasua.vn`
- Nginx: `D:\Software\nginx-1.28.3\nginx-1.28.3` (site: `conf/sites-enabled/dev_pos.sieuthitrasua.vn.conf`)
- PHP: `D:\Software\PHP\php-8.4.28-nts-Win32-vs17-x64`, php-cgi `127.0.0.1:9004`
- DB: `admin_sieuthitrasua` (MySQL `127.0.0.1:3306`, user `root`)

## Công nghệ

| Thành phần | Lựa chọn |
|---|---|
| Backend | Laravel 13.43 / PHP 8.4 |
| View | Blade + Alpine.js 3 |
| CSS | Bootstrap 5.3 (self-hosted trong `public/assets`) |
| Icon | Bootstrap Icons |
| AJAX | Fetch API + JSON |
| Auth | Session guard tuỳ biến theo `username` |

Không cần build frontend (không dùng Vite cho UI POS).

## Kiến trúc multi-module

```
app/
├─ Modules/
│  ├─ Users/                    # Module đăng nhập / đăng xuất
│  │  ├─ Controllers/AuthController.php
│  │  ├─ Requests/LoginRequest.php
│  │  ├─ Routes/web.php
│  │  └─ Views/auth/login.blade.php
│  └─ Order/                    # Module bán hàng (sơ đồ bàn + order)
│     ├─ Controllers/PosController.php
│     ├─ Controllers/OrderController.php   # AJAX API
│     ├─ Models/*.php
│     ├─ Routes/web.php
│     ├─ Support/OrderPayload.php
│     └─ Views/pos/{index,order}.blade.php
├─ Providers/ModuleServiceProvider.php   # tự nạp Views + Routes của mọi module
├─ Support/helpers.php                   # vnd(), vnd_short()
└─ Models/User.php
```

`ModuleServiceProvider` quét `app/Modules/*` và tự động:

1. `loadViewsFrom(Modules/<X>/Views, '<x>')` → dùng `view('order::pos.index')`.
2. Nạp `Modules/<X>/Routes/web.php` trong middleware `web`.

**Thêm module mới**: tạo thư mục `app/Modules/<Ten>/` với `Controllers/`, `Models/`, `Routes/web.php`, `Views/`. Không cần sửa file cấu hình nào.

## Cơ sở dữ liệu

Tận dụng schema sẵn có của backend:

- `users` (role: `admin` | `manager` | `staff`, `is_active`, `last_login_at`)
- `dining_areas`, `dining_tables` (trạng thái bàn: `available`, `occupied`, `reserved`)
- `product_categories`, `products`, `product_variants` (giá bán nằm ở biến thể)
- `ingredients`, `stocks`, `warehouses`… (dùng cho module kho sau này)

Bổ sung cho POS (migration `2026_11_24_100001_create_orders_table`):

- `orders`: `code`, `type` (`dine_in` / `takeaway`), `dining_table_id`, `status`
  (`draft`, `pending`, `completed`, `cancelled`), `subtotal`, `discount_amount`, `total`,
  `payment_method`, `paid_amount`, `change_amount`, `customer_name`, `customer_phone`,
  `note`, `created_by`, `checked_out_at`
- `order_items`: `order_id`, `product_id`, `product_variant_id`, `name`, `unit_price`,
  `quantity`, `line_total`, `note`

Mã đơn tự sinh dạng `POS-YYMMDD-0001` (`Order::generateCode()`).

## Luồng sử dụng

1. `/auth/login` → đăng nhập bằng `username` + `password` (mặc định seed: `admin` / `123456`).
2. `/pos` → **sơ đồ bàn**: tab theo khu vực, thẻ bàn hiển thị trạng thái / số món / tổng tiền / thời gian mở đơn.
3. Chọn bàn trống → tạo đơn nháp, bàn chuyển `occupied`.
4. Tab **Mang về** → tạo đơn `takeaway` (tên, SĐT, ghi chú).
5. Trang order: chọn món theo danh mục, thêm biến thể (M/L…), tăng/giảm số lượng, ghi chú món, giảm giá.
6. **Gửi bếp / tạm tính** (`pending`) hoặc **Thanh toán** (tiền mặt / chuyển khoản, tính tiền thừa) → đơn `completed`, bàn trả về `available`.
7. **Hủy đơn** → `cancelled`, bàn trả về `available`.

## Route chính

| Method | URI | Tên | Chức năng |
|---|---|---|---|
| GET | `/auth/login` | `auth.login` | Form đăng nhập |
| POST | `/auth/login` | `auth.login.store` | Xử lý đăng nhập |
| POST | `/auth/logout` | `auth.logout` | Đăng xuất |
| GET | `/pos` | `order.pos` | Sơ đồ bàn |
| GET | `/pos/tables/{table}/order` | `order.table.open` | Mở/tạo đơn theo bàn |
| POST | `/pos/takeaway` | `order.takeaway.store` | Tạo đơn mang về |
| GET | `/pos/orders/{order}` | `order.edit` | Màn hình gọi món |
| POST | `/pos/orders/{order}/items` | `order.items.store` | Thêm món (AJAX) |
| PATCH | `/pos/orders/{order}/items/{item}` | `order.items.update` | Sửa số lượng / ghi chú |
| DELETE | `/pos/orders/{order}/items/{item}` | `order.items.destroy` | Xóa món |
| POST | `/pos/orders/{order}/discount` | `order.discount` | Giảm giá |
| POST | `/pos/orders/{order}/confirm` | `order.confirm` | Gửi bếp |
| POST | `/pos/orders/{order}/checkout` | `order.checkout` | Thanh toán |
| POST | `/pos/orders/{order}/cancel` | `order.cancel` | Hủy đơn |

## Cài đặt / chạy lại

```powershell
# 1. PHP-CGI cho nginx (port 9004)
D:\www\start-php8.4.bat

# 2. Nginx
D:\www\start-nginx.bat
```

Nếu sửa code PHP, không cần restart (opcache tắt ở CLI/CGI mặc định của bản NTS này).
Nếu sửa `.env`: `php artisan config:clear`.
Nếu sửa Blade: `php artisan view:clear`.

## Realtime (Laravel Reverb)

Sơ đồ bàn và danh sách **Đơn mang về đang mở** tự cập nhật qua websocket, nhân viên không cần F5.

- Server: `laravel/reverb` (giao thức Pusher), bind `0.0.0.0:8080`.
- Kênh công khai `pos.board`, event `BoardUpdated`; payload là snapshot đầy đủ (bàn + đơn mang về + số liệu) nên client lỡ event vẫn không lệch trạng thái.
- Nguồn dữ liệu chung: `app/Modules/Order/Support/BoardState.php`; phát sự kiện: `BoardBroadcaster::push()` (lỗi broadcast được nuốt, không làm hỏng request POS).
- Client: `public/assets/js/pusher.min.js`, cấu hình `window.POS.realtime` trong `resources/views/layouts/pos.blade.php`, subscribe tại `posBoard().connectRealtime()` trong `public/assets/js/pos.js`.
- Nginx: `location /app` (websocket) và `location /apps` (HTTP API nội bộ) proxy về `127.0.0.1:8080` trong `dev_pos.sieuthitrasua.vn.conf`.
- Env: `BROADCAST_CONNECTION=reverb`, `REVERB_APP_ID/KEY/SECRET`, `REVERB_HOST=dev_pos.sieuthitrasua.vn`, `REVERB_PORT=443`, `REVERB_SCHEME=https`, `REVERB_SERVER_HOST=0.0.0.0`, `REVERB_SERVER_PORT=8080`.
- Khởi động lại Reverb: `D:\www\start-reverb.bat` (hoặc `php artisan reverb:start --host=0.0.0.0 --port=8080`). `start-nginx.bat` đã gọi kèm script này.
- Production: chạy Reverb dưới supervisor/systemd (hoặc NSSM trên Windows), giữ proxy TLS `/app` như dev.

Composer:

```powershell
php D:\Software\composer.phar install
php artisan migrate
```

## Ghi chú thiết kế UI

- Tông màu caramel (`#b45309` → `#f59e0b`) trên nền giấy ấm, phù hợp trà sữa.
- Topbar tối, đồng hồ + tài khoản + phân quyền hiển thị rõ cho nhân viên ca.
- Thẻ bàn: trạng thái bằng màu + chấm, bàn có khách có viền gradient và vạch màu bên trái.
- Màn hình order chia 2 cột: catalog bên trái, giỏ hàng cố định bên phải (sticky, cao bằng viewport).
- Toàn bộ icon/CSS self-hosted → chạy được cả khi mất internet.

## Hướng nâng cấp đề xuất

Xem `docs/pos-upgrade-roadmap.md`.
