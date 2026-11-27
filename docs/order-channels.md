# Kênh bán của đơn (Online / Offline)

Đơn hàng được chia 2 nhóm để thống kê chi tiết:

- **Offline** – bán trực tiếp tại quán:
  - `dine_in` – khách ngồi tại bàn (nhân viên mở bàn hoặc khách tự gọi qua QR).
  - `takeaway` – khách ghé mua mang đi (take away tại quầy).
- **Online** – đơn đến từ ứng dụng giao đồ ăn:
  - `grabfood`, `shopeefood`, `befood`, `gofood`, `baemin`, `tiktokshop`, `other`.

## Dữ liệu

`orders` có 2 cột:

| Cột | Ý nghĩa |
| --- | --- |
| `channel` | Kênh cụ thể (`dine_in`, `takeaway`, `grabfood`, …) |
| `channel_type` | Nhóm `offline` / `online`, lưu sẵn để query/báo cáo nhanh |

Danh mục kênh nằm trong `App\Modules\Order\Models\Order::CHANNELS` (label, nhóm, icon, gợi ý).
`channel_type` luôn được suy ra từ `channel` trong model hook `saving`, nên không thể lệch nhau.

Đơn không truyền `channel` (QR, luồng cũ) tự nhận:
`takeaway` → `takeaway/offline`, còn lại → `dine_in/offline`.

## Tạo đơn

- POS → tab Mang về → **Tạo đơn mang về**: chọn nguồn đơn theo 2 nhóm Offline/Online.
  Mặc định là **Khách ghé mua** (offline), giữ thao tác 2 bước cũ.
- `PosController::storeTakeaway` chỉ nhận các kênh trong `Order::TAKEAWAY_CHANNELS`
  (không cho chọn `dine_in` cho đơn mang về).
- Mở bàn (`openTable`) và đơn QR (`PublicMenuController`) ghi `dine_in/offline`.

## Hiển thị

- Thẻ đơn mang về trên sơ đồ bàn: chip xanh (Offline) / tím (Online).
- Header màn hình đơn: chip `GrabFood · Online`.
- Bill in: thêm dòng `Kênh bán` với đơn online.
- Lịch sử đơn `/pos/orders`: chip kênh + lọc `Mọi kênh / Offline / Online`.
- Báo cáo doanh số `/admin/reports`: highlight Online/Offline và card **Chi tiết theo kênh bán**
  (số đơn, doanh thu đã trừ hoàn tiền, % doanh thu).

## Test

`tests/Feature/OrderChannelTest.php` – chạy trên MySQL thật (transaction rollback):

```powershell
$env:DB_CONNECTION='mysql'; $env:DB_DATABASE='admin_sieuthitrasua'
D:\laragon\bin\php\php-8.4.5-nts-Win32-vs17-x64\php.exe artisan test --filter=OrderChannelTest
```
