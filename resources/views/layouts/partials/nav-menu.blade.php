{{--
    Menu chức năng đa cấp của topbar.

    Cách mở rộng: thêm một phần tử vào $navMenu bên dưới.
      - Mỗi "section" là một nhóm cột trong panel (title, icon, items).
      - Mỗi "item" có thể là link (route/href) hoặc có 'children' để tạo cấp con.
      - 'can' => 'admin' | 'manage' | null  để giới hạn quyền hiển thị.
      - 'match' => 'route.prefix.*' để tự bôi đậm khi đang ở trang đó.
--}}
@php
    $navUser = auth()->user();

    // Cảnh báo tồn kho dùng chung cho mọi vai trò: số mặt hàng đã hết + sắp hết
    // (tính trên khả dụng = tồn thực - lượng đang giữ bởi đơn chưa thanh toán).
    $stockAlertCounts = $navUser
        ? \App\Modules\Stock\Support\StockAlertService::counts()
        : ['out' => 0, 'low' => 0];
    $stockBadge = ($stockAlertCounts['out'] + $stockAlertCounts['low']) > 0
        ? (string) ($stockAlertCounts['out'] + $stockAlertCounts['low'])
        : null;

    $navMenu = [
        [
            'title' => 'Bán hàng',
            'icon' => 'bi-bag-check',
            'items' => [
                [
                    'label' => 'Màn hình bán hàng',
                    'icon' => 'bi-grid-1x2-fill',
                    'route' => 'order.pos',
                    'desc' => 'Sơ đồ bàn, mở order mới',
                    'match' => 'order.pos',
                    'can' => 'staff',
                ],
                [
                    'label' => 'Màn hình pha chế',
                    'icon' => 'bi-cup-hot',
                    'route' => 'order.kitchen.index',
                    'desc' => 'Theo dõi hàng đợi pha chế',
                    'match' => 'order.kitchen.*',
                ],
                [
                    'label' => 'Đơn hôm nay',
                    'icon' => 'bi-receipt',
                    'route' => 'order.history',
                    'desc' => 'Tra cứu, in và gửi lại bill',
                    'match' => 'order.history',
                    'can' => 'staff',
                ],
                [
                    'label' => 'Khách hàng thân thiết',
                    'icon' => 'bi-people-fill',
                    'route' => 'customers.index',
                    'desc' => 'Hồ sơ, điểm tích luỹ, lịch sử mua',
                    'match' => 'customers.*',
                    'can' => 'staff',
                ],
            ],
        ],
        [
            'title' => 'Vận hành',
            'icon' => 'bi-sliders2',
            'items' => [
                [
                    'label' => 'Ca làm việc',
                    'icon' => 'bi-clock-history',
                    'can' => 'staff',
                    'match' => 'shift.*',
                    'children' => [
                        [
                            'label' => 'Ca đang mở',
                            'icon' => 'bi-play-circle',
                            'route' => 'shift.index',
                            'match' => 'shift.index',
                        ],
                        [
                            'label' => 'Lịch sử ca',
                            'icon' => 'bi-journal-text',
                            'route' => 'shift.history',
                            'match' => 'shift.history*',
                        ],
                    ],
                ],
                [
                    'label' => 'Hoàn tiền sau thanh toán',
                    'icon' => 'bi-arrow-counterclockwise',
                    'route' => 'order.refunds.index',
                    'can' => 'manage',
                    'match' => 'order.refunds.*',
                ],
                [
                    'label' => 'Bàn & khu vực',
                    'icon' => 'bi-grid-3x3-gap',
                    'can' => 'admin',
                    'match' => 'admin.dining.*',
                    'children' => [
                        [
                            'label' => 'Sơ đồ bàn',
                            'icon' => 'bi-grid-1x2',
                            'route' => 'admin.dining.index',
                            'match' => 'admin.dining.index',
                        ],
                        [
                            'label' => 'Danh sách bàn',
                            'icon' => 'bi-list-ul',
                            'route' => 'admin.dining.tables.index',
                            'match' => 'admin.dining.tables.*',
                        ],
                        [
                            'label' => 'Khu vực',
                            'icon' => 'bi-diagram-3',
                            'route' => 'admin.dining.areas.index',
                            'match' => 'admin.dining.areas.*',
                        ],
                        [
                            'label' => 'In mã QR gọi món',
                            'icon' => 'bi-qr-code',
                            'route' => 'admin.dining.qr',
                            'match' => 'admin.dining.qr',
                        ],
                    ],
                ],
            ],
        ],
        [
            'title' => 'Thực đơn',
            'icon' => 'bi-cup-straw',
            'items' => [
                [
                    'label' => 'Sản phẩm & thực đơn',
                    'icon' => 'bi-cup-straw',
                    'can' => 'admin',
                    'match' => 'admin.products.*',
                    'children' => [
                        [
                            'label' => 'Danh sách sản phẩm',
                            'icon' => 'bi-list-ul',
                            'route' => 'admin.products.index',
                            'match' => 'admin.products.index',
                        ],
                        [
                            'label' => 'Thêm sản phẩm',
                            'icon' => 'bi-plus-square',
                            'route' => 'admin.products.create',
                            'match' => 'admin.products.create',
                        ],
                        [
                            'label' => 'Danh mục món',
                            'icon' => 'bi-collection',
                            'route' => 'admin.products.categories.index',
                            'match' => 'admin.products.categories.*',
                        ],
                    ],
                ],
                [
                    'label' => 'Công thức pha chế',
                    'icon' => 'bi-journal-richtext',
                    'route' => 'recipe.index',
                    'desc' => 'Chỉ xem: biến thể, nguyên liệu, định lượng',
                    'match' => 'recipe.*',
                    'can' => 'staff',
                ],
            ],
        ],
        [
            'title' => 'Kho hàng',
            'icon' => 'bi-boxes',
            'items' => [
                [
                    'label' => 'Tồn kho nhanh',
                    'icon' => 'bi-speedometer2',
                    'route' => 'stock.overview',
                    'desc' => 'Chỉ đọc: tồn, đang giữ, khả dụng',
                    'match' => 'stock.overview',
                    'badge' => $stockBadge,
                ],
                [
                    'label' => 'Tồn kho & điều chỉnh',
                    'icon' => 'bi-clipboard-check',
                    'route' => 'admin.stock.inventory',
                    'desc' => 'Tồn nguyên liệu và sản phẩm direct',
                    'match' => 'admin.stock.inventory',
                    'can' => 'admin',
                    'badge' => $stockBadge,
                ],
                [
                    'label' => 'Nhập kho',
                    'icon' => 'bi-box-arrow-in-down',
                    'route' => 'admin.stock.receipts.index',
                    'desc' => 'Phiếu nhập nguyên liệu / sản phẩm',
                    'match' => 'admin.stock.receipts.*',
                    'can' => 'admin',
                ],
                [
                    'label' => 'Quản lý kho',
                    'icon' => 'bi-building',
                    'route' => 'admin.warehouses.index',
                    'desc' => 'Danh mục kho chứa hàng',
                    'match' => 'admin.warehouses.*',
                    'can' => 'admin',
                ],
                [
                    'label' => 'Nhà cung cấp',
                    'icon' => 'bi-truck',
                    'route' => 'admin.stock.suppliers.index',
                    'desc' => 'Danh mục đối tác cung cấp hàng',
                    'match' => 'admin.stock.suppliers.*',
                    'can' => 'admin',
                ],
                [
                    'label' => 'Xuất kho',
                    'icon' => 'bi-box-arrow-up',
                    'route' => 'admin.stock.issues.index',
                    'desc' => 'Hao hụt, hết hạn, dùng nội bộ',
                    'match' => 'admin.stock.issues.*',
                    'can' => 'admin',
                ],
                [
                    'label' => 'Nhật ký biến động kho',
                    'icon' => 'bi-journal-text',
                    'route' => 'admin.stock.movements.index',
                    'desc' => 'Mọi thay đổi tồn theo từng mặt hàng',
                    'match' => 'admin.stock.movements.*',
                    'can' => 'admin',
                ],
            ],
        ],
        [
            'title' => 'Kho nguyên liệu',
            'icon' => 'bi-box-seam',
            'items' => [
                [
                    'label' => 'Nguyên liệu',
                    'icon' => 'bi-box-seam',
                    'can' => 'admin',
                    'match' => 'admin.ingredients.*',
                    'children' => [
                        [
                            'label' => 'Danh sách nguyên liệu',
                            'icon' => 'bi-list-ul',
                            'route' => 'admin.ingredients.index',
                            'match' => 'admin.ingredients.index',
                        ],
                        [
                            'label' => 'Thêm nguyên liệu',
                            'icon' => 'bi-plus-square',
                            'route' => 'admin.ingredients.create',
                            'match' => 'admin.ingredients.create',
                        ],
                        [
                            'label' => 'Nhóm nguyên liệu',
                            'icon' => 'bi-collection',
                            'route' => 'admin.ingredients.groups.index',
                            'match' => 'admin.ingredients.groups.*',
                        ],
                        [
                            'label' => 'Đơn vị tính',
                            'icon' => 'bi-rulers',
                            'route' => 'admin.ingredients.units.index',
                            'match' => 'admin.ingredients.units.*',
                        ],
                    ],
                ],
            ],
        ],
        [
            'title' => 'Quản trị',
            'icon' => 'bi-shield-lock',
            'items' => [
                [
                    'label' => 'Tài khoản & phân quyền',
                    'icon' => 'bi-people',
                    'can' => 'admin',
                    'match' => 'admin.users.*',
                    'children' => [
                        [
                            'label' => 'Danh sách tài khoản',
                            'icon' => 'bi-person-lines-fill',
                            'route' => 'admin.users.index',
                            'match' => 'admin.users.index',
                        ],
                        [
                            'label' => 'Tạo tài khoản mới',
                            'icon' => 'bi-person-plus',
                            'route' => 'admin.users.create',
                            'match' => 'admin.users.create',
                        ],
                    ],
                ],
                [
                    'label' => 'Cấu hình hệ thống',
                    'icon' => 'bi-gear',
                    'route' => 'admin.settings.index',
                    'can' => 'admin',
                    'desc' => 'Cửa hàng, hoá đơn, bán hàng, thuế, kho',
                    'match' => 'admin.settings.*',
                ],
                [
                    'label' => 'Khuyến mãi',
                    'icon' => 'bi-ticket-perforated',
                    'can' => 'admin',
                    'match' => 'admin.promotions.*',
                    'children' => [
                        [
                            'label' => 'Danh sách khuyến mãi',
                            'icon' => 'bi-list-check',
                            'route' => 'admin.promotions.index',
                            'match' => 'admin.promotions.index',
                        ],
                        [
                            'label' => 'Tạo khuyến mãi',
                            'icon' => 'bi-plus-square',
                            'route' => 'admin.promotions.create',
                            'match' => 'admin.promotions.create',
                        ],
                    ],
                ],
                [
                    'label' => 'Tùy chọn món',
                    'icon' => 'bi-sliders',
                    'can' => 'admin',
                    'match' => 'admin.modifiers.*',
                    'children' => [
                        [
                            'label' => 'Danh sách nhóm tùy chọn',
                            'icon' => 'bi-list-ul',
                            'route' => 'admin.modifiers.index',
                            'match' => 'admin.modifiers.index',
                        ],
                        [
                            'label' => 'Tạo nhóm tùy chọn',
                            'icon' => 'bi-plus-square',
                            'route' => 'admin.modifiers.create',
                            'match' => 'admin.modifiers.create',
                        ],
                    ],
                ],
                [
                    'label' => 'Thống kê doanh số',
                    'icon' => 'bi-graph-up-arrow',
                    'route' => 'admin.reports.index',
                    'can' => 'admin',
                    'desc' => 'Báo cáo theo ngày, món, nhân viên',
                    'match' => 'admin.reports.*',
                ],
                [
                    'label' => 'Nhật ký hoạt động',
                    'icon' => 'bi-clipboard-data',
                    'can' => 'manage',
                    'match' => 'admin.activity.*',
                    'children' => [
                        [
                            'label' => 'Nhật ký nhân viên',
                            'icon' => 'bi-clock-history',
                            'route' => 'admin.activity.index',
                            'match' => 'admin.activity.index',
                        ],
                        [
                            'label' => 'Xuất Excel',
                            'icon' => 'bi-file-earmark-excel',
                            'route' => 'admin.activity.export',
                            'match' => 'admin.activity.export',
                        ],
                    ],
                ],
            ],
        ],
    ];

    // ---- Lọc theo quyền, giữ cấu trúc nhiều cấp ----
    $navCanSee = function (?string $scope = null) use ($navUser) {
        if ($scope === null) {
            return true;
        }
        if (! $navUser) {
            return false;
        }
        return match ($scope) {
            'admin' => $navUser->isAdmin(),
            'manage' => $navUser->canManageStore(),
            'staff' => ! $navUser->isKitchen(),
            default => true,
        };
    };

    $navFilter = function (array $items) use (&$navFilter, $navCanSee) {
        $out = [];
        foreach ($items as $item) {
            if (! $navCanSee($item['can'] ?? null)) {
                continue;
            }
            if (! empty($item['children'])) {
                $children = $navFilter($item['children']);
                if ($children === []) {
                    continue;
                }
                $item['children'] = $children;
                // Nhóm con: chỉ cần quyền của nhóm, link bên trong không bắt buộc route.
                if (empty($item['route'])) {
                    $item['branch'] = true;
                }
            }
            $out[] = $item;
        }
        return $out;
    };

    $navSections = [];
    foreach ($navMenu as $section) {
        $items = $navFilter($section['items']);
        if ($items !== []) {
            $section['items'] = $items;
            $navSections[] = $section;
        }
    }
@endphp

@php
    // Đánh dấu mục đang active dựa trên route hiện tại.
    $navIsActive = function (array $item) {
        $pattern = $item['match'] ?? $item['route'] ?? null;
        if (! $pattern) {
            return false;
        }
        try {
            return request()->routeIs($pattern) || request()->routeIs($pattern . '.*');
        } catch (\Throwable $e) {
            return false;
        }
    };
@endphp

<div class="dropdown pos-nav">
    <button class="pos-nav__toggle" type="button" data-bs-toggle="dropdown"
            data-bs-auto-close="outside" aria-expanded="false" aria-label="Mở menu chức năng">
        <i class="bi bi-grid-3x3-gap-fill" aria-hidden="true"></i>
        <span class="pos-nav__toggle-label">Chức năng</span>
        <i class="bi bi-chevron-down pos-nav__toggle-caret" aria-hidden="true"></i>
    </button>

    <div class="dropdown-menu dropdown-menu-end pos-nav__panel">
        <div class="pos-nav__grid">
            @foreach ($navSections as $section)
                <section class="pos-nav__section" aria-label="{{ $section['title'] }}">
                    <div class="pos-nav__section-head">
                        <i class="bi {{ $section['icon'] }}" aria-hidden="true"></i>
                        <span>{{ $section['title'] }}</span>
                    </div>

                    @include('layouts.partials.nav-tree', [
                        'items' => $section['items'],
                        'depth' => 1,
                        'navIsActive' => $navIsActive,
                    ])
                </section>
            @endforeach
        </div>

        <div class="pos-nav__foot">
            <span class="text-muted"><i class="bi bi-info-circle me-1"></i>Phím tắt: <kbd>F1</kbd> mở/đóng menu</span>
        </div>
    </div>
</div>
