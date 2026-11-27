# Đồng bộ trạng thái bàn (pos:reconcile-tables)

## Vấn đề

`dining_tables.status` được ghi trong cùng transaction với đơn hàng, nhưng vẫn có
thể lệch thực tế khi một request rơi giữa chừng (timeout, process bị kill,
client ngắt kết nối, restore backup, sửa tay DB...). Khi đó bàn có thể kẹt
`occupied` vĩnh viễn dù không còn đơn mở, hoặc ngược lại.

## Cách chạy

```powershell
# Chỉ báo cáo, không ghi DB
php artisan pos:reconcile-tables --dry-run

# Sửa thật
php artisan pos:reconcile-tables

# Chỉ một bàn (id hoặc table_code)
php artisan pos:reconcile-tables --table=12
```

## Quy tắc

| Thực tế | Trạng thái cột `status` sau khi chạy |
| --- | --- |
| Có đơn mở (`draft`/`pending`) | `occupied` |
| Không có đơn mở, đang `occupied` | `available` |
| Không có đơn mở, đang `reserved` | giữ `reserved` |

Mỗi lần sửa được ghi vào nhật ký hoạt động với action `table.reconcile`
(category `system`), kèm danh sách bàn đã đổi.

## Lịch chạy

Khai báo trong `routes/console.php`: mỗi phút, `withoutOverlapping`, chạy nền.

Laravel scheduler phải có tiến trình chạy:

```powershell
D:\www\start-scheduler.bat          # cửa sổ thu nhỏ, dùng artisan schedule:work
# hoặc production: cron/systemd gọi `php artisan schedule:run` mỗi phút
```

Kiểm tra job đã nạp: `php artisan schedule:list`.

## Liên quan

- `app/Console/Commands/ReconcileTableStatuses.php`
- `app/Modules/Order/Support/BoardState.php` (số liệu bàn tính từ trạng thái
  hiển thị, nên không lệch với thẻ bàn kể cả trước khi job chạy)
