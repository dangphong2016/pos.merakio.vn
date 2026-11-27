# Menu chức năng trên topbar

Topbar POS dùng **một menu xổ xuống đa cấp** thay cho dãy icon rời, để khi thêm chức năng mới không phải nới rộng header.

## Tệp liên quan

| Tệp | Vai trò |
| --- | --- |
| `resources/views/layouts/partials/nav-menu.blade.php` | Khai báo toàn bộ cấu trúc menu (mảng `$navMenu`) + lọc theo quyền |
| `resources/views/layouts/partials/nav-tree.blade.php` | Render đệ quy danh sách mục, hỗ trợ nhiều cấp tùy ý |
| `resources/views/layouts/pos.blade.php` | Nhúng menu vào topbar + JS mở/đóng nhánh, phím tắt `F1` |
| `public/assets/css/pos.css` | Khối `/* Chức năng (menu đa cấp) */` |

## Thêm một chức năng mới

Mở `nav-menu.blade.php`, thêm phần tử vào `items` của section phù hợp:

```php
[
    'label' => 'Tên chức năng',
    'icon'  => 'bi-file-earmark-text',   // Bootstrap Icons
    'route' => 'admin.something.index',  // hoặc 'href' => 'https://...'
    'desc'  => 'Mô tả ngắn (tùy chọn)',
    'match' => 'admin.something.*',      // tự bôi đậm khi đang ở trang đó
    'can'   => 'admin',                  // admin | manage | staff | null
],
```

Thêm cấp con: thêm khóa `children` với mảng item cùng cấu trúc (lồng bao nhiêu cấp cũng được), khi đó mục cha tự render thành nút mở/đóng nhánh:

```php
[
    'label'    => 'Nhóm chức năng',
    'icon'     => 'bi-folder',
    'can'      => 'manage',
    'children' => [
        ['label' => 'Trang A', 'icon' => 'bi-dot', 'route' => 'admin.a.index'],
        ['label' => 'Trang B', 'icon' => 'bi-dot', 'route' => 'admin.b.index'],
    ],
],
```

## Quy tắc quyền

`can` được lọc đệ quy; nhóm chỉ hiển thị khi còn ít nhất một mục con được phép.

- `admin` → chỉ role `admin` (`isAdmin()`)
- `manage` → `admin` + `manager` (`canManageStore()`)
- `staff` → mọi role trừ `kitchen`
- `null` → ai đăng nhập cũng thấy

Section nào không còn mục nào sẽ tự ẩn. Tài khoản `kitchen` không render menu (chỉ có màn hình pha chế).

## Hành vi

- Mở/đóng bằng nút **Chức năng** hoặc phím `F1`.
- Nhánh con mở bằng click (hoạt động cả trên tablet), đóng hết khi menu đóng.
- `< 768px`: panel ghim theo viewport, một cột, cuộn dọc; nhãn nút thu về icon.
