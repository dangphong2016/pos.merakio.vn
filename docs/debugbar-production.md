# Debugbar trên production

## Vì sao production không hiện Debugbar

`barryvdh/laravel-debugbar` v4 chỉ tự bật khi **cả hai** điều kiện đúng:

1. `APP_DEBUG=true`
2. `APP_ENV` không phải `production` / `testing`

→ Production mặc định `APP_DEBUG=false` + `APP_ENV=production` nên Debugbar **im lặng tắt**:
không có bar, không lỗi, không log. Đây là thiết kế bảo mật, không phải lỗi cài đặt.

Nguyên nhân thứ hai: package nằm trong `require-dev`. Nếu deploy bằng
`composer install --no-dev` thì package **không có trên server** → cũng không có bar.

## Kiểm tra nhanh trên server

```bash
# 1. Package có mặt không?
composer show barryvdh/laravel-debugbar

# 2. Laravel thấy cấu hình gì?
php artisan tinker --execute="var_dump(config('debugbar.enabled'), config('debugbar.force_allow_enable'), config('debugbar.allow_ips'), app()->environment(), app()->hasDebugModeEnabled());"

# 3. Response có chèn bar không?
curl -s https://<domain>/auth/login | grep -c phpdebugbar
```

## Bật an toàn trên production (chỉ IP + admin)

Dự án đã có middleware `App\Http\Middleware\DebugbarGate` (đăng ký trong
`bootstrap/app.php`, cuối nhóm `web`) làm đúng việc này:

- Chỉ chạy khi `DEBUGBAR_FORCE_ALLOW_ENABLE=true`.
- Bật Debugbar khi **IP request nằm trong `DEBUGBAR_ALLOW_IPS`** và **user đang đăng nhập là `admin`**.
- Mọi trường hợp khác đều `Debugbar::disable()` → không lộ SQL/session/ENV ra ngoài.

### Các bước

1. Cài package (nếu server deploy `--no-dev`):

   ```bash
   composer install            # tạm bỏ --no-dev
   # hoặc: composer require --dev barryvdh/laravel-debugbar
   ```

2. Sửa `.env` trên production:

   ```dotenv
   DEBUGBAR_FORCE_ALLOW_ENABLE=true
   DEBUGBAR_ALLOW_IPS=203.0.113.10
   ```

   Nhiều IP thì phân tách bằng dấu phẩy. **Để trống = tắt hoàn toàn** (fail closed).
   Không cần bật `APP_DEBUG=true`; middleware tự `Debugbar::enable()` cho request hợp lệ.

3. Xóa config cache và reload PHP-FPM đúng version:

   ```bash
   php8.4 artisan config:clear
   php8.4 artisan optimize:clear
   systemctl reload php8.4-fpm
   ```

4. Kiểm tra: đăng nhập admin từ IP trong danh sách → bar hiện ở đáy trang.
   Người khác (kể cả admin ở IP khác) không thấy gì.

5. **Debug xong phải tắt lại**: xóa 2 dòng `DEBUGBAR_*` trong `.env`, chạy
   `php artisan config:clear` + reload FPM. Có thể `composer install --no-dev` lại
   để gỡ package khỏi production.

## Lưu ý

- Production đứng sau Cloudflare; `trustProxies` trong `bootstrap/app.php` đã tin
  `X-Forwarded-For` của Cloudflare nên `$request->ip()` là IP thật của bạn.
  Nếu không qua Cloudflare, đặt `TRUSTED_PROXIES` phù hợp.
- Không bật `DEBUGBAR_OPEN_STORAGE` trên production: cho phép người khác đọc
  request của người khác nếu biết id.
- Debugbar làm chậm request và ghi file vào `storage/debugbar` (đã gitignore).
- Cần debug lâu dài thì ưu tiên dựng staging cùng cấu hình/DB thay vì bật trên production.
