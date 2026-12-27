# POS Merakio — POS Siêu Thị Trà Sữa

Ứng dụng **POS tính tiền tại quầy** cho quán cà phê / trà sữa, xây dựng trên **Laravel 13** với kiến trúc multi-module.

- Repo: <https://github.com/dangphong2016/pos.merakio.vn>
- Domain dev: <https://dev.pos.merakio.vn>
- Source dev: `D:\WWW\pos.merakio.vn` (web root = `public/`)

## Môi trường dev (Windows)

| Thành phần | Giá trị |
|---|---|
| Source | `D:\WWW\pos.merakio.vn` — web root `D:/WWW/pos.merakio.vn/public` |
| Domain | `https://dev.pos.merakio.vn` — HTTP 80 → 301 HTTPS, `/` → 302 `/auth/login` |
| Nginx | `D:\SOFTWARE\nginx-1.28.3\nginx.exe`, cấu hình **gộp chung** trong `conf\nginx.conf` (không có `conf/sites-enabled`). Block của site bắt đầu bằng comment `# Source : D:/WWW/pos.merakio.vn` |
| SSL | `D:\SOFTWARE\nginx-1.28.3\conf\ssl\dev.pos.merakio.vn.crt` + `.key` |
| Log nginx | `D:\SOFTWARE\nginx-1.28.3\logs\dev.pos.merakio.vn.{access,error}.log` |
| PHP CLI | `D:\SOFTWARE\PHP\php-8.4.29\php.exe` — PHP 8.4.29 NTS |
| PHP-CGI | `D:\SOFTWARE\PHP\php-8.4.29\php-cgi.exe -b 127.0.0.1:9084` (`fastcgi_pass 127.0.0.1:9084`) |
| Reverb WS | `0.0.0.0:8080` — nginx proxy `/app` (websocket) + `/apps` (HTTP API) → `127.0.0.1:8080` |
| MySQL | `127.0.0.1:3306`, database `admin_sieuthitrasua`, user `root` (mật khẩu xem trong `.env`) |
| Uploads | `https://dev.pos.merakio.vn/uploads` → `public/uploads` |
| Scheduler | Windows Task Scheduler chạy `scripts\schedule-run.bat` mỗi phút |

### Khởi động môi trường dev

Các file `.bat` nằm trong `D:\WWW`:

| File | Việc |
|---|---|
| `start-nginx.bat` | Kiểm tra `nginx -t` rồi chạy Nginx 1.28.3 |
| `start-php-8.4.29.bat` | Chạy PHP-CGI 8.4.29 ở cổng `9084` |
| `start-reverb.bat` | Chạy Laravel Reverb `--host=0.0.0.0 --port=8080` (thêm `debug` để bật `--debug`) |
| `stop-nginx.bat` | Dừng Nginx |

Chạy artisan bằng PHP của project:

```sh
cd 'D:/WWW/pos.merakio.vn'
'D:/SOFTWARE/PHP/php-8.4.29/php.exe' artisan <lệnh>
```

- Sửa `.env` → `php artisan config:clear`.
- Sửa Blade → `php artisan view:clear`.
- Sửa code PHP **không cần restart** (bản PHP NTS, opcache tắt mặc định).
- Sửa `conf\nginx.conf` → `D:/SOFTWARE/nginx-1.28.3/nginx.exe -s reload` (chạy trong thư mục nginx).
- Kiểm tra site: `curl -sk -o /dev/null -w '%{http_code}' https://dev.pos.merakio.vn/` → mong đợi `302`.
- **KHÔNG chạy `migrate:fresh` / `db:wipe`** trên DB dev — DB đang có dữ liệu thật.

## Công nghệ

| Thành phần | Lựa chọn |
|---|---|
| Backend | Laravel 13.43 / PHP 8.4 |
| View | Blade + Alpine.js 3 |
| CSS | Bootstrap 5.3 (self-hosted trong `public/assets`) |
| Icon | Bootstrap Icons |
| AJAX | Fetch API + JSON |
| Realtime | Laravel Reverb (giao thức Pusher) |
| Auth | Session guard tuỳ biến theo `username` |
| Offline | PWA + hàng đợi thao tác (`public/sw.js`, `public/assets/js/offline-queue.js`) |

Không cần build frontend (không dùng Vite cho UI POS).

## Kiến trúc multi-module

`app/Providers/ModuleServiceProvider.php` quét mọi thư mục trong `app/Modules/*` và tự động:

1. `loadViewsFrom(Modules/<X>/Views, '<x>')` → dùng `view('order::pos.index')`.
2. Nạp `Modules/<X>/Routes/web.php` trong middleware `web`.
3. Cuối `boot()` gọi `Settings::applyToConfig()` để bảng `settings` ghi đè `config('pos.*')`, `config('loyalty.*')`, `config('backup.*')`.

**Thêm module mới**: tạo `app/Modules/<Ten>/` với `Controllers/`, `Models/`, `Routes/web.php`, `Views/` — không cần sửa file cấu hình nào.

### 14 module hiện có

| Module | Chức năng chính | Route prefix |
|---|---|---|
| **Users** | Đăng nhập/đăng xuất theo `username`, tài khoản, hồ sơ | `/auth/login`, `/admin/users`, `/profile` |
| **Order** | POS chính: sơ đồ bàn, gọi món, chuyển/gộp/tách bàn, giảm giá, KM, điểm, gửi bếp, thanh toán, in bill, hoàn tiền, lịch sử đơn, KDS | `/pos`, `/pos/orders/{order}`, `/kitchen`, `/bill/{order}` |
| **Dining** | Khu vực/bàn, sơ đồ bàn admin, QR token, menu QR công khai | `/admin/dining`, `/menu/{token}` |
| **Product** | Sản phẩm, danh mục, biến thể (giá ở biến thể), công thức recipe | `/admin/products`, `/admin/products/categories`, `/recipes` |
| **Ingredient** | Nguyên liệu, nhóm, đơn vị + quy đổi | `/admin/ingredients` |
| **Modifier** | Nhóm tuỳ chọn món (topping, đá, đường, size) | `/admin/modifiers` |
| **Promotion** | Voucher %, combo, happy hour | `/admin/promotions` |
| **Customer** | Khách thân thiết: hồ sơ, điểm, hạng, lịch sử mua | `/customers` |
| **Shift** | Ca làm việc: mở ca, kiểm đếm, bàn giao, đóng ca, đối soát, lịch sử | `/shifts` |
| **Stock** | Kho: nhập/xuất/kiểm kê/điều chỉnh, nhật ký biến động, NCC, tồn nhanh | `/admin/stock`, `/stock/overview` |
| **Warehouse** | Danh mục kho | `/admin/warehouses` |
| **Setting** | Cấu hình hệ thống theo schema nhóm/field, helper `setting()` | `/admin/settings` |
| **Report** | Báo cáo doanh số (chỉ admin) | `/admin/reports` |
| **Audit** | Nhật ký hoạt động (ActivityLog), geo IP, xuất CSV | `/admin/activity` |

Phân quyền (`User::ROLES`): `admin` (Quản trị viên), `manager` (Quản lý), `staff` (Nhân viên), `kitchen` (Bếp pha chế — chỉ KDS).
Middleware: `auth`, `admin.only`, `store.manager` (admin + manager), `RestrictKitchenDevice`, `IdempotentRequest`, `LogStaffActivity`.

## Tính năng chính

- **Bán hàng tại quầy** (`/pos`): sơ đồ bàn theo khu vực, đơn mang về, đơn QR tại bàn, kênh online (GrabFood, ShopeeFood, BeFood, GoFood, Baemin, TikTok Shop…), chuyển/gộp/tách bàn, giảm giá, khuyến mãi, dùng/ tích điểm, gửi bếp, thanh toán, in bill/tem ly, hoàn tiền.
- **Bếp (KDS)** (`/kitchen`): hàng đợi món theo `kitchen_status`, in phiếu bếp.
- **QR gọi món** (`/menu/{token}`): khách tự gọi món tại bàn, giá chốt từ DB.
- **Kho & nguyên liệu**: `StockService` là điểm duy nhất ghi tồn + `stock_movements`; công thức recipe theo biến thể; nhập/xuất/kiểm kê; nhập CSV kèm file mẫu.
- **Ca làm việc**: mở ca → bán → bàn giao → đóng ca → đối soát.
- **Khách thân thiết**: tích điểm, hạng Mới/Bạc/Vàng/Kim cương, hạn điểm 12 tháng.
- **Cấu hình hệ thống**: schema nhóm/field, ghi đè `config()`, có **VietQR** in trên hoá đơn (BIN + số tài khoản + tên chủ tài khoản) và mã QR động trong hộp thoại Thanh toán → Chuyển khoản.
- **Báo cáo doanh số**, **nhật ký hoạt động** (kèm geo IP, xuất CSV), **sao lưu DB / xuất dữ liệu định kỳ**, **PWA offline**.

Chi tiết từng tính năng: xem thư mục [`docs/`](docs).

## Cơ sở dữ liệu

MySQL `admin_sieuthitrasua`, 33 migration trong `database/migrations`.

- `users` (role: `admin` | `manager` | `staff` | `kitchen`, `is_active`, `last_login_at`)
- `dining_areas`, `dining_tables` (trạng thái bàn: `available`, `occupied`, `reserved`; `qr_token`)
- `product_categories`, `products`, `product_variants` (giá bán nằm ở biến thể), `product_variant_recipes`
- `ingredients`, `ingredient_units`, `warehouses`, `stocks`, `stock_movements`
- `orders`, `order_items`, `order_item_modifiers`, `order_refunds`, `order_code_sequences`
- `shifts`, `customers`, `customer_point_transactions`, `promotions`, `promotion_usages`, `settings`, `activity_logs`

Mã đơn tự sinh dạng `POS-YYMMDD-0001` (bảng `order_code_sequences`, `Order::generateCode()` / `createWithCode()`).

## Route chính

Tổng cộng 222 route (xem đầy đủ: `php artisan route:list --except-vendor`). Một số route cốt lõi:

| Method | URI | Tên | Chức năng |
|---|---|---|---|
| GET/POST | `/auth/login` | `auth.login`, `auth.login.store` | Đăng nhập bằng `username` |
| POST | `/auth/logout` | `auth.logout` | Đăng xuất |
| GET | `/pos` | `order.pos` | Sơ đồ bàn |
| GET | `/pos/orders/{order}` | `order.edit` | Màn hình gọi món |
| POST | `/pos/orders/{order}/items` | `order.items.store` | Thêm món (AJAX) |
| PATCH/DELETE | `/pos/orders/{order}/items/{item}` | `order.items.update` / `.destroy` | Sửa / xoá món |
| POST | `/pos/orders/{order}/discount` | `order.discount` | Giảm giá |
| POST | `/pos/orders/{order}/confirm` | `order.confirm` | Gửi bếp |
| POST | `/pos/orders/{order}/checkout` | `order.checkout` | Thanh toán |
| POST | `/pos/orders/{order}/cancel` | `order.cancel` | Huỷ đơn |
| GET | `/pos/orders/{order}/receipt` | `order.receipt` | In hoá đơn (kèm VietQR) |
| GET | `/bill/{order}` | `order.receipt.public` | Hoá đơn công khai (link ký) |
| GET | `/kitchen` | `order.kitchen.index` | Màn hình bếp (KDS) |
| GET | `/menu/{token}` | — | Menu QR gọi món tại bàn (public) |

## Cài đặt lại từ đầu (máy mới)

```sh
git clone https://github.com/dangphong2016/pos.merakio.vn.git D:/WWW/pos.merakio.vn
cd D:/WWW/pos.merakio.vn
cp .env.example .env          # rồi sửa DB_*, APP_URL, REVERB_* theo máy
php D:/SOFTWARE/composer.phar install
php artisan key:generate
php artisan migrate
php artisan storage:link
```

Sau đó thêm block nginx cho `dev.pos.merakio.vn` (copy từ `conf/nginx.conf` trên máy dev, hoặc dựng theo bảng môi trường ở trên: root `public/`, `fastcgi_pass 127.0.0.1:9084`, proxy `/app` + `/apps` → `127.0.0.1:8080`), trỏ hosts `dev.pos.merakio.vn` → `127.0.0.1`, rồi chạy các file `.bat` ở trên.

## Realtime (Laravel Reverb)

- Server: `laravel/reverb` (giao thức Pusher), bind `0.0.0.0:8080`.
- Kênh công khai `pos.board`, event `BoardUpdated`; payload là snapshot đầy đủ (bàn + đơn mang về + số liệu).
- Nguồn dữ liệu: `app/Modules/Order/Support/BoardState.php`; phát sự kiện: `BoardBroadcaster::push()` (lỗi broadcast được nuốt).
- Client: `public/assets/js/pusher.min.js`, cấu hình `window.POS.realtime` trong `resources/views/layouts/pos.blade.php`, subscribe tại `posBoard().connectRealtime()` trong `public/assets/js/pos.js`.
- Env: `BROADCAST_CONNECTION=reverb`, `REVERB_APP_ID/KEY/SECRET`, `REVERB_HOST=dev.pos.merakio.vn`, `REVERB_PORT=443`, `REVERB_SCHEME=https`, `REVERB_SERVER_HOST=0.0.0.0`, `REVERB_SERVER_PORT=8080`.
- Production: chạy Reverb dưới supervisor/systemd (hoặc NSSM trên Windows), giữ proxy TLS `/app` như dev.

## Scheduler

`routes/console.php`:

| Lệnh | Lịch |
|---|---|
| `pos:reconcile-tables` | mỗi phút |
| `loyalty:expire-points` | 03:15 hằng ngày |
| `pos:backup-db` | 02:30 hằng ngày (`config('backup.schedule.backup_at')`) |
| `pos:export-data` | 03:00 hằng ngày (`config('backup.schedule.export_at')`) |

Trên Windows: Task Scheduler gọi `scripts\schedule-run.bat` mỗi phút (log ở `storage/logs/schedule.log`, tự xoay vòng khi > 5 MB).

## Làm việc với Git / GitHub

Repo chỉ có nhánh `main`. Quy trình:

```sh
cd D:/WWW/pos.merakio.vn

git pull --rebase origin main      # lấy code mới nhất trước khi làm
git status                         # xem đã sửa gì
git add -A                         # hoặc git add <file>
git commit -m "feat(order): mô tả ngắn thay đổi"
git push origin main
```

- `.env` và mọi `.env.*` (trừ `.env.example`) đã được `.gitignore` — **không commit** file môi trường, `vendor/`, `storage/`, `node_modules/`, `public/uploads/`.
- Trước khi push: chạy `php artisan test --filter=<TenTest>` cho phần vừa sửa.
- Nhánh phụ (nếu cần): `git switch -c feat/<ten>` → push → mở Pull Request.

## Ghi chú thiết kế UI

- Tông màu caramel (`#b45309` → `#f59e0b`) trên nền giấy ấm, phù hợp trà sữa; có theme `light / contrast / dark / pastel / matcha` qua `data-pos-ui` (`public/assets/css/pos.css`).
- Topbar tối, đồng hồ + tài khoản + phân quyền hiển thị rõ cho nhân viên ca.
- Thẻ bàn: trạng thái bằng màu + chấm, bàn có khách có viền gradient và vạch màu bên trái.
- Màn hình order chia 2 cột: catalog bên trái, giỏ hàng cố định bên phải (sticky, cao bằng viewport).
- Toàn bộ icon/CSS self-hosted → chạy được cả khi mất internet. Asset luôn gắn `?v={{ filemtime(...) }}` (cache 7 ngày).
- Chữ nghiệp vụ tối thiểu 14px.

## Tài liệu

| File | Nội dung |
|---|---|
| `docs/activity-log.md` | Nhật ký hoạt động nhân viên |
| `docs/backup-export.md` | Sao lưu DB & xuất dữ liệu định kỳ |
| `docs/display-modes.md` | Chế độ hiển thị & cỡ chữ tại quầy |
| `docs/ingredient-management.md` | Module quản lý nguyên liệu |
| `docs/loyalty-customers.md` | Khách hàng thân thiết |
| `docs/navigation-menu.md` | Menu chức năng trên topbar |
| `docs/offline-pwa.md` | POS offline / PWA |
| `docs/order-channels.md` | Kênh bán của đơn (Online / Offline) |
| `docs/pos-catalog-health.md` | Cảnh báo thực đơn POS trống |
| `docs/pos-upgrade-roadmap.md` | Lộ trình nâng cấp giao diện POS |
| `docs/product-data-integrity.md` | Toàn vẹn dữ liệu sản phẩm & biến thể |
| `docs/promotion-application.md` | Áp dụng khuyến mãi vào đơn POS |
| `docs/sales-report.md` | Thống kê doanh số |
| `docs/shift-management.md` | Quản lý ca làm việc |
| `docs/stock-management.md` | Module quản lý kho |
| `docs/system-settings.md` | Cấu hình hệ thống (kèm VietQR) |
| `docs/table-qr-ordering.md` | Bàn & khu vực + QR gọi món tại bàn |
| `docs/table-status-reconcile.md` | Đồng bộ trạng thái bàn (`pos:reconcile-tables`) |
| `docs/user-account-integrity.md` | Quản lý tài khoản & toàn vẹn dữ liệu |
| `docs/debugbar-production.md` | Debugbar trên production |
| `docs/huong-dan-nhap-lieu-nguyen-lieu.pdf` | Hướng dẫn nhập liệu nguyên liệu |
