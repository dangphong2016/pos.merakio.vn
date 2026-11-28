# Sao lưu database & xuất dữ liệu định kỳ

Tự động **sao lưu toàn bộ MySQL** hằng ngày và **xuất dữ liệu nghiệp vụ ra CSV** theo ngày,
kèm dọn dẹp bản cũ.

## Thành phần

| Thành phần | Vị trí |
|---|---|
| Lệnh sao lưu | `app/Console/Commands/BackupDatabase.php` (`pos:backup-db`) |
| Lệnh xuất dữ liệu | `app/Console/Commands/ExportData.php` (`pos:export-data`) |
| Cấu hình | `config/backup.php` (biến `BACKUP_*` trong `.env`) |
| Lịch chạy | `routes/console.php` |
| Script chạy scheduler (Windows) | `scripts/schedule-run.bat` |
| Nơi lưu bản sao lưu | `storage/app/backups/db_<database>_<Ymd_His>.sql.gz` |
| Nơi lưu export | `storage/app/exports/YYYY-MM-DD/*.csv` |

## Sao lưu database

```sh
php artisan pos:backup-db
php artisan pos:backup-db --keep=30      # giữ 30 ngày
php artisan pos:backup-db --no-prune     # không xóa bản cũ
```

- Dùng `mysqldump --single-transaction` → không khóa bảng InnoDB, chạy được khi quán đang bán.
- Mật khẩu truyền qua file `--defaults-extra-file` tạm (tự xóa sau khi chạy), không lộ trên command line.
- Kết quả nén gzip (~ vài trăm KB với dữ liệu hiện tại). Lỗi được ghi vào `storage/logs/laravel.log`.
- Tự dò `mysqldump` trong PATH và các đường dẫn MySQL phổ biến; ghi đè bằng `BACKUP_MYSQLDUMP_PATH`.

Khôi phục:

```sh
# Linux/macOS
gunzip -c db_admin_sieuthitrasua_YYYYmmdd_HHMMSS.sql.gz | mysql -u root -p admin_sieuthitrasua

# Windows (PowerShell, cần mysql client trong PATH)
& "C:\Program Files\MySQL\MySQL Server 5.7\bin\mysql.exe" -u root -p admin_sieuthitrasua < dump.sql
```

Có thể giải nén bằng 7-Zip/WinRAR rồi import bằng phpMyAdmin nếu không có `gunzip`.

## Xuất dữ liệu định kỳ

```sh
php artisan pos:export-data                          # hôm qua
php artisan pos:export-data --date=2026-11-27
php artisan pos:export-data --from=2026-11-01 --to=2026-11-27
php artisan pos:export-data --keep=60 --no-prune
```

Mỗi lần xuất tạo một thư mục `storage/app/exports/<ngày>/` gồm:

- `orders.csv`, `order_items.csv`, `order_refunds.csv`,
  `customer_point_transactions.csv`, `stock_movements.csv` — dữ liệu thô theo khoảng ngày.
- `summary.csv` — số đơn hoàn tất, doanh thu (đã trừ hoàn trả), giảm giá, đơn huỷ, số dòng hàng, biến động kho.

CSV có BOM UTF-8 nên mở trực tiếp bằng Excel không lỗi tiếng Việt. Bảng/cột xuất cấu hình trong
`config/backup.php` mục `export.tables`.

## Lịch chạy

Mặc định (timezone `Asia/Ho_Chi_Minh`):

- `02:30` — `pos:backup-db`
- `03:00` — `pos:export-data`
- `03:15` — `loyalty:expire-points` (đã có từ trước)

Đổi giờ bằng `BACKUP_TIME` / `BACKUP_EXPORT_TIME`; tắt toàn bộ bằng `BACKUP_ENABLED=false`.

### Windows (máy dev này)

Đã tạo Scheduled Task **POS Scheduler** chạy mỗi phút:

```powershell
schtasks /query /tn "POS Scheduler" /fo LIST /v
schtasks /run   /tn "POS Scheduler"
```

Task gọi `scripts/schedule-run.bat` → `php artisan schedule:run`, log tại `storage/logs/schedule.log`
(tự xóa khi vượt 5 MB). Nếu đổi phiên bản PHP, sửa đường dẫn trong file `.bat`.

> Scheduled Task không có = không có gì chạy tự động. Kiểm tra lại sau khi đổi máy/đổi PHP.

### Linux server

```cron
* * * * * cd /var/www/pos.sieuthitrasua.vn && php artisan schedule:run >> /dev/null 2>&1
```

## Biến môi trường

```dotenv
BACKUP_ENABLED=true
BACKUP_TIME=02:30
BACKUP_EXPORT_TIME=03:00
BACKUP_KEEP_DAYS=14
BACKUP_EXPORT_KEEP_DAYS=30
# BACKUP_MYSQLDUMP_PATH=C:\Program Files\MySQL\MySQL Server 5.7\bin\mysqldump.exe
```
