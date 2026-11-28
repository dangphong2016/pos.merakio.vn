# POS offline / PWA — hàng đợi thao tác khi mất Wi-Fi

Cập nhật: 2026-11-28. Quán hay rớt Wi-Fi, nên POS vẫn cho thu ngân thao tác
tiếp và tự đồng bộ khi có mạng.

## Người dùng thấy gì

- Cài được như app (PWA): mở `/pos` bằng Edge/Chrome → menu → **Cài đặt ứng dụng**.
- Mất mạng: banner đỏ dưới màn hình + nút vàng **“N thao tác chờ đồng bộ”** ở góc phải.
- Vẫn thêm món / tăng giảm số lượng / ghi chú món / ghi chú đơn / giảm giá được:
  thao tác lưu vào IndexedDB trên máy, món vừa thêm hiện chip **“Chờ đồng bộ”**.
- Có mạng lại: tự gửi lên máy chủ theo đúng thứ tự, xong thì làm mới đơn.
  Bấm nút vàng để xem danh sách, **Đồng bộ ngay**, **Thử lại** mục lỗi, hoặc **Bỏ**.
- **Thanh toán, chuyển bàn, tách/gộp đơn, gửi bếp, hủy đơn cần mạng** — sẽ bị chặn
  khi còn thao tác chưa đồng bộ (tránh lệch tiền, lệch bếp).
- Tạo đơn mới (form POST) khi offline bị chặn kèm thông báo.

## Kỹ thuật

| Thành phần | File |
| --- | --- |
| Manifest PWA | `public/manifest.json`, icon `public/assets/img/pwa-*.png` |
| Service worker (app shell) | `public/sw.js` |
| Hàng đợi IndexedDB + UI | `public/assets/js/offline-queue.js` (`window.POSQueue`) |
| Nối vào API POS | `public/assets/js/pos.js` (`api()`, `mutate()`, helper optimistic) |
| Trang trí | `resources/views/layouts/pos.blade.php`, `public/assets/css/pos.css` |
| Chống gửi trùng | `app/Http/Middleware/IdempotentRequest.php` |
| Cấp lại CSRF cho replay | `GET /pos/csrf-token` (`PosController@csrfToken`) |

- Cache: HTML điều hướng network-first (timeout 4,5s) → cache; `/assets/*`
  stale-while-revalidate khớp **chính xác** URL có `?v=filemtime`; request JSON/AJAX
  và mọi method khác GET không qua service worker.
- IndexedDB DB `pos-offline`, store `actions`: mỗi bản ghi có `key` (idempotency),
  `op`, `url`, `body`, `orderId`, `userId`, `localId` (ID âm cho món mới), `status`.
- Gộp thao tác: sửa/xóa món vừa thêm lúc offline được gộp vào bản ghi thêm;
  sửa số lượng liên tiếp gộp thành một PATCH; giảm giá/ghi chú đơn chỉ giữ bản mới nhất.
- Replay: gắn `X-Idempotency-Key`; middleware cache response JSON 30 phút theo
  user + method + path + key, nên gửi lại không nhân đôi dữ liệu.
- 419 (CSRF hết hạn): gọi `/pos/csrf-token` lấy token mới rồi thử lại một lần;
  phiên hết hạn → giữ hàng đợi, báo đăng nhập lại.
- Hàng đợi gắn `userId`; đăng nhập tài khoản khác thì bản ghi bị đánh dấu lỗi
  thay vì ghi nhầm người.

## Kiểm thử nhanh

1. Mở một đơn đang mở, DevTools → Network → Offline.
2. Thêm món, tăng số lượng: thấy chip “Chờ đồng bộ”, nút vàng hiện số.
3. Bật mạng lại: nút vàng biến mất, reload đơn thấy món đúng số lượng.
4. DevTools → Application → Service Workers: có `sw.js` active; tắt mạng rồi F5
   vẫn mở được trang đã xem.

Đã kiểm tra bằng Edge CDP (2026-11-28): thêm/sửa offline + flush thành công,
idempotency replay trả `X-Idempotent-Replay: 1`, reload offline vẫn render
`.order-shell`, modal hàng đợi hiển thị đúng.
