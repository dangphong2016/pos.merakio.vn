@php
    $posThemes = ['light', 'contrast', 'dark', 'pastel', 'matcha'];
    $posTheme = (string) config('pos.theme', 'light');
    if (! in_array($posTheme, $posThemes, true)) {
        $posTheme = 'light';
    }
    $posThemeSwitch = (bool) config('pos.theme_allow_switch', true);
    $posThemeColors = [
        'light' => '#7a4a2f',
        'contrast' => '#000000',
        'dark' => '#0f0e0c',
        'pastel' => '#4a2331',
        'matcha' => '#22301b',
    ];
@endphp
<!DOCTYPE html>
<html lang="vi" data-pos-ui="{{ $posTheme }}" data-pos-theme-default="{{ $posTheme }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'POS') · {{ config('app.name') }}</title>
    @php($faviconUrl = setting_image_url('store_logo') ?: asset('favicon.ico').'?v='.filemtime(public_path('favicon.ico')))
    <link rel="icon" href="{{ $faviconUrl }}" sizes="any">
    <link rel="manifest" href="{{ asset('manifest.json') }}?v={{ filemtime(public_path('manifest.json')) }}">
    <meta name="theme-color" content="{{ $posThemeColors[$posTheme] ?? '#7a4a2f' }}">
    <meta name="application-name" content="POS Siêu Thị Trà Sữa">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="POS Trà Sữa">
    <link rel="apple-touch-icon" href="{{ $faviconUrl }}">
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap-icons.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/pos.css') }}?v={{ filemtime(public_path('assets/css/pos.css')) }}">
    <script>
        // Áp giao diện trước khi vẽ để tránh nháy màu.
        // Giao diện trong cấu hình quản trị là mặc định; lựa chọn trên từng máy
        // chỉ có hiệu lực khi quản trị chưa đổi sang bộ giao diện khác.
        (function () {
            var root = document.documentElement;
            var server = root.getAttribute('data-pos-theme-default') || 'light';
            var allowSwitch = {{ $posThemeSwitch ? 'true' : 'false' }};
            var mode = server;
            try {
                var seen = localStorage.getItem('pos-ui-server');
                var saved = localStorage.getItem('pos-ui');
                if (allowSwitch && saved && seen === server) mode = saved;
                localStorage.setItem('pos-ui-server', server);
            } catch (e) {}
            root.setAttribute('data-pos-ui', mode);
        })();
    </script>
    @stack('head')
</head>
<body>
    <div class="pos-offline-banner" id="posOfflineBanner" role="alert" aria-live="assertive" hidden>
        <i class="bi bi-wifi-off" aria-hidden="true"></i>
        <span>Mất kết nối mạng — thêm món / sửa số lượng / ghi chú / giảm giá được lưu tạm trên máy và tự đồng bộ khi có Wi-Fi. Thanh toán và chuyển bàn cần mạng.</span>
    </div>

    <button class="pos-sync-pill" id="posSyncPill" type="button" hidden
            title="Xem các thao tác đang chờ đồng bộ" aria-label="Hàng đợi đồng bộ offline">
        <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>
        <span class="pos-sync-pill__count" id="posSyncCount">0</span>
        <span class="pos-sync-pill__text" id="posSyncText"> thao tác chờ đồng bộ</span>
    </button>

    <div class="modal fade" id="posQueueModal" tabindex="-1" aria-labelledby="posQueueTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="posQueueTitle">
                            <i class="bi bi-cloud-arrow-up me-1"></i> Thao tác chờ đồng bộ
                        </h5>
                        <div class="text-muted" style="font-size:13px">
                            Thao tác lưu tạm trên máy khi mất Wi-Fi, tự gửi lại khi có mạng.
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body">
                    <div class="pos-queue__summary" id="posQueueSummary" hidden></div>
                    <ul class="pos-queue__list" id="posQueueList"></ul>
                    <div class="pos-queue__empty" id="posQueueEmpty" hidden>
                        <i class="bi bi-check2-circle"></i>
                        Không có thao tác nào đang chờ. Mọi thao tác đã được lưu lên máy chủ.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-soft text-danger" id="posQueueClearBtn">
                        <i class="bi bi-trash3 me-1"></i> Xóa hàng đợi
                    </button>
                    <button type="button" class="btn btn-checkout" id="posQueueSyncBtn">
                        <i class="bi bi-cloud-arrow-up me-1"></i> Đồng bộ ngay
                    </button>
                </div>
            </div>
        </div>
    </div>

    <header class="pos-topbar">
        @php($brandLogo = setting_image_url('store_logo'))
        <a href="{{ route(auth()->user()?->isKitchen() ? 'order.kitchen.index' : 'order.pos') }}" class="pos-brand">
            <span class="pos-brand__mark">
                @if ($brandLogo)
                    <img src="{{ $brandLogo }}" alt="" style="width:100%;height:100%;object-fit:contain;border-radius:inherit">
                @else
                    <i class="bi bi-cup-hot-fill"></i>
                @endif
            </span>
            <span>
                <span class="pos-brand__name d-block">{{ config('pos.store_name', 'Siêu Thị Trà Sữa') }}</span>
                <span class="pos-brand__sub">POS bán hàng</span>
            </span>
        </a>

        <div class="pos-topbar__spacer"></div>

        @if (! auth()->user()?->isKitchen())
            @include('layouts.partials.nav-menu')
        @endif

        <div class="pos-clock">
            <div class="pos-clock__time" id="posClockTime">{{ now()->format('H:i') }}</div>
            <div class="pos-clock__date" id="posClockDate">{{ now()->translatedFormat('l, d/m/Y') }}</div>
        </div>

        @if ($posThemeSwitch)
            <div class="dropdown pos-view">
                <button class="pos-fs pos-view__btn" id="posViewBtn" type="button"
                        data-bs-toggle="dropdown" aria-expanded="false"
                        title="Chế độ hiển thị" aria-label="Chế độ hiển thị">
                    <i class="bi bi-circle-half" aria-hidden="true"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="posViewBtn">
                    <li><h6 class="dropdown-header">Giao diện POS</h6></li>
                    <li>
                        <button class="dropdown-item" type="button" data-pos-ui-set="light">
                            <i class="bi bi-sun me-2"></i>Sáng — Nâu trà sữa
                        </button>
                    </li>
                    <li>
                        <button class="dropdown-item" type="button" data-pos-ui-set="contrast">
                            <i class="bi bi-circle-half me-2"></i>Tương phản cao
                        </button>
                    </li>
                    <li>
                        <button class="dropdown-item" type="button" data-pos-ui-set="dark">
                            <i class="bi bi-moon-stars me-2"></i>Tối — Ca đêm
                        </button>
                    </li>
                    <li>
                        <button class="dropdown-item" type="button" data-pos-ui-set="pastel">
                            <i class="bi bi-flower1 me-2"></i>Hồng đào — Pastel
                        </button>
                    </li>
                    <li>
                        <button class="dropdown-item" type="button" data-pos-ui-set="matcha">
                            <i class="bi bi-cup-straw me-2"></i>Matcha — Xanh trà
                        </button>
                    </li>
                </ul>
            </div>
        @endif

        <button class="pos-fs" id="posFullscreenBtn" type="button"
                title="Bật toàn màn hình" aria-label="Bật toàn màn hình" aria-pressed="false">
            <i class="bi bi-arrows-fullscreen" aria-hidden="true"></i>
        </button>

        <div class="dropdown">
            <button class="pos-user" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="d-none d-sm-block text-end">
                    <span class="pos-user__name d-block">{{ auth()->user()?->name }}</span>
                    <span class="pos-user__role">{{ auth()->user()?->role_label }}</span>
                </span>
                <span class="pos-user__avatar">{{ auth()->user()?->initials }}</span>
                <i class="bi bi-chevron-down" style="font-size:12px;opacity:.7"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li class="px-3 py-2">
                    <div class="fw-bold" style="font-size:14px">{{ auth()->user()?->name }}</div>
                    <div class="text-muted" style="font-size:13px">{{ '@'.auth()->user()?->username }} · {{ auth()->user()?->role_label }}</div>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <button class="dropdown-item" type="button" data-profile-open="name">
                        <i class="bi bi-person-gear me-1"></i> Tài khoản của tôi
                    </button>
                </li>
                <li>
                    <button class="dropdown-item" type="button" data-profile-open="password">
                        <i class="bi bi-shield-lock me-1"></i> Đổi mật khẩu
                    </button>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <form method="POST" action="{{ route('auth.logout') }}">
                        @csrf
                        <button class="dropdown-item text-danger" type="submit">
                            <i class="bi bi-box-arrow-right me-1"></i> Đăng xuất
                        </button>
                    </form>
                </li>
            </ul>
        </div>
    </header>

    @include('layouts.partials.profile-modal')

    @yield('content')

    <div class="toast-stack" id="toastStack"></div>

    <script src="{{ asset('assets/js/bootstrap.bundle.min.js') }}"></script>
    @if (config('broadcasting.default') === 'reverb' && config('broadcasting.connections.reverb.key'))
        <script src="{{ asset('assets/js/pusher.min.js') }}?v={{ filemtime(public_path('assets/js/pusher.min.js')) }}"></script>
    @endif
    <script>
        window.POS = {
            csrf: document.querySelector('meta[name="csrf-token"]').content,
            user: {!! json_encode(auth()->user()?->only(['id', 'name', 'username', 'role'])) !!},
            routes: {
                pos: {!! json_encode(route('order.pos')) !!},
                orders: {!! json_encode(route('order.history')) !!},
            },
            realtime: {
                enabled: {{ config('broadcasting.default') === 'reverb' && config('broadcasting.connections.reverb.key') ? 'true' : 'false' }},
                key: {!! json_encode(config('broadcasting.connections.reverb.key')) !!},
                host: {!! json_encode(config('broadcasting.connections.reverb.public.host') ?: request()->getHost()) !!},
                port: {{ (int) (config('broadcasting.connections.reverb.public.port') ?: 443) }},
                scheme: {!! json_encode(config('broadcasting.connections.reverb.public.scheme') ?: 'https') !!},
                channel: 'pos.board',
            },
        };
    </script>
    <script>
        (function () {
            const root = document.querySelector('.pos-nav');
            if (!root) return;

            const toggle = root.querySelector('.pos-nav__toggle');
            const panel = root.querySelector('.pos-nav__panel');

            // Mở/đóng nhánh con (hỗ trợ nhiều cấp, không phụ thuộc độ sâu).
            panel.addEventListener('click', function (e) {
                const branch = e.target.closest('[data-nav-branch]');
                if (!branch) return;
                e.preventDefault();
                e.stopPropagation();

                const row = branch.closest('.pos-nav__row--branch');
                if (!row) return;

                const willOpen = !row.classList.contains('is-open');
                row.classList.toggle('is-open', willOpen);
                branch.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            });

            // Đóng hết nhánh khi menu đóng lại.
            root.addEventListener('hidden.bs.dropdown', function () {
                root.querySelectorAll('.pos-nav__row--branch.is-open').forEach(function (row) {
                    row.classList.remove('is-open');
                    const btn = row.querySelector(':scope > [data-nav-branch]');
                    if (btn) btn.setAttribute('aria-expanded', 'false');
                });
            });

            // Phím tắt F1 mở/đóng menu chức năng.
            document.addEventListener('keydown', function (e) {
                if (e.key !== 'F1' || e.altKey || e.ctrlKey || e.metaKey) return;
                if (!window.bootstrap || !bootstrap.Dropdown) return;
                e.preventDefault();
                bootstrap.Dropdown.getOrCreateInstance(toggle).toggle();
            });
        })();
    </script>
    <script>
        (function () {
            const time = document.getElementById('posClockTime');
            const date = document.getElementById('posClockDate');
            if (!time) return;
            const pad = (n) => String(n).padStart(2, '0');
            const days = ['Chủ nhật', 'Thứ hai', 'Thứ ba', 'Thứ tư', 'Thứ năm', 'Thứ sáu', 'Thứ bảy'];
            function tick() {
                const d = new Date();
                const hm = pad(d.getHours()) + ':' + pad(d.getMinutes());
                const full = days[d.getDay()] + ', ' + pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + '/' + d.getFullYear();
                time.textContent = hm;
                date.textContent = full;
                document.querySelectorAll('[data-focus-clock]').forEach(function (el) { el.textContent = hm; });
                document.querySelectorAll('[data-focus-date]').forEach(function (el) { el.textContent = full; });
            }
            tick();
            setInterval(tick, 15000);
        })();
    </script>
    <script>
        (function () {
            const btn = document.getElementById('posFullscreenBtn');
            if (!btn) return;

            const icon = btn.querySelector('i');
            const root = document.documentElement;
            const request = root.requestFullscreen || root.webkitRequestFullscreen || root.msRequestFullscreen;
            const exit = document.exitFullscreen || document.webkitExitFullscreen || document.msExitFullscreen;
            const active = () => document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement;
            const KEY = 'pos-focus';

            // "Chế độ tập trung" chỉ áp dụng cho trang có .pos-layout (sơ đồ bàn).
            const canFocus = () => !!document.querySelector('.pos-layout');
            const isFocus = () => root.getAttribute('data-pos-focus') === '1';

            function setFocus(on, persist) {
                if (on && !canFocus()) return;
                root.setAttribute('data-pos-focus', on ? '1' : '0');
                if (persist !== false) {
                    try { localStorage.setItem(KEY, on ? '1' : '0'); } catch (e) {}
                }
                document.dispatchEvent(new CustomEvent('pos:focuschange', { detail: { on: on } }));
                sync();
            }

            function sync() {
                const on = !!active() || isFocus();
                btn.setAttribute('aria-pressed', on ? 'true' : 'false');
                btn.title = on ? 'Thoát chế độ tập trung' : 'Bật toàn màn hình';
                btn.setAttribute('aria-label', btn.title);
                icon.className = 'bi ' + (on ? 'bi-fullscreen-exit' : 'bi-arrows-fullscreen');
            }

            function leaveFocus() {
                if (active() && exit) {
                    try { exit.call(document); } catch (e) {}
                }
                // Đang ở toàn màn hình kiểu F11: đừng tự bật lại focus khi vẫn còn toàn màn hình.
                f11Suppressed = looksLikeF11();
                focusFromF11 = false;
                setFocus(false);
            }

            function enterFocus() {
                focusFromF11 = false;
                setFocus(true);
                if (!request) return; // Trình duyệt/iPad không hỗ trợ: vẫn dùng chế độ tập trung.
                try {
                    const result = request.call(root);
                    if (result && typeof result.catch === 'function') {
                        result.catch(function () { /* bỏ qua: vẫn ở chế độ tập trung */ });
                    }
                } catch (e) { /* bỏ qua */ }
            }

            btn.addEventListener('click', function () {
                if (isFocus() || active()) {
                    leaveFocus();
                    return;
                }
                enterFocus();
            });

            // Thoát toàn màn hình (Esc / nút của trình duyệt) => thoát luôn chế độ tập trung.
            ['fullscreenchange', 'webkitfullscreenchange', 'MSFullscreenChange'].forEach(function (evt) {
                document.addEventListener(evt, function () {
                    if (!active() && isFocus()) setFocus(false);
                    else sync();
                });
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && isFocus() && !active()) setFocus(false);
            });

            window.posEnterFocus = enterFocus;
            window.posExitFocus = leaveFocus;

            // ---- F11 / toàn màn hình của trình duyệt ---------------------------------
            // F11 không bắn fullscreenchange nên phải nhận biết qua kích thước viewport.
            let f11Suppressed = false;
            let focusFromF11 = false;
            let f11Timer = null;

            function looksLikeF11() {
                if (active()) return false;
                return window.innerWidth >= screen.width - 2 && window.innerHeight >= screen.height - 2;
            }

            function syncF11() {
                if (!canFocus()) return;
                if (looksLikeF11()) {
                    if (!isFocus() && !f11Suppressed) {
                        setFocus(true, false); // chỉ áp dụng cho phiên này, không ghi nhớ
                        focusFromF11 = true;
                    }
                } else {
                    f11Suppressed = false;
                    if (focusFromF11 && isFocus() && !active()) {
                        focusFromF11 = false;
                        setFocus(false, false);
                    }
                }
            }

            window.addEventListener('resize', function () {
                clearTimeout(f11Timer);
                f11Timer = setTimeout(syncF11, 220);
            });

            setTimeout(syncF11, 0);

            // Nhớ trạng thái trên máy quầy (máy POS cố định).
            try {
                if (localStorage.getItem(KEY) === '1' && canFocus()) setFocus(true);
            } catch (e) {}

            sync();
        })();
    </script>
    <script>
        (function () {
            const banner = document.getElementById('posOfflineBanner');
            if (!banner) return;

            function sync() {
                const offline = navigator.onLine === false;
                banner.hidden = !offline;
                document.documentElement.classList.toggle('is-offline', offline);
            }

            window.addEventListener('offline', function () {
                sync();
                if (window.posToast) window.posToast('Mất kết nối mạng. Thao tác thêm món / sửa đơn được lưu tạm trên máy.', 'warn');
            });

            window.addEventListener('online', function () {
                sync();
                if (window.posToast) window.posToast('Đã có kết nối mạng trở lại.');
            });

            sync();
        })();
    </script>
    <script>
        (function () {
            var root = document.documentElement;
            var KEY = 'pos-ui';
            var ICONS = {
                light: 'bi-sun',
                contrast: 'bi-circle-half',
                dark: 'bi-moon-stars',
                pastel: 'bi-flower1',
                matcha: 'bi-cup-straw'
            };
            var THEMES = ['light', 'contrast', 'dark', 'pastel', 'matcha'];

            function apply(mode) {
                if (THEMES.indexOf(mode) === -1) mode = 'light';
                root.setAttribute('data-pos-ui', mode);
                try {
                    localStorage.setItem(KEY, mode);
                    localStorage.setItem('pos-ui-server', root.getAttribute('data-pos-theme-default') || 'light');
                } catch (e) {}

                var btn = document.getElementById('posViewBtn');
                if (btn) {
                    var icon = btn.querySelector('i');
                    if (icon) icon.className = 'bi ' + ICONS[mode];
                }

                document.querySelectorAll('[data-pos-ui-set]').forEach(function (el) {
                    var on = el.getAttribute('data-pos-ui-set') === mode;
                    el.classList.toggle('active', on);
                    el.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
            }

            var saved = root.getAttribute('data-pos-ui') || 'light';
            apply(saved);

            document.addEventListener('click', function (e) {
                var opt = e.target.closest('[data-pos-ui-set]');
                if (!opt) return;
                apply(opt.getAttribute('data-pos-ui-set'));
                var toggle = opt.closest('.dropdown') && opt.closest('.dropdown').querySelector('[data-bs-toggle="dropdown"]');
                if (window.bootstrap && toggle) {
                    var dd = bootstrap.Dropdown.getInstance(toggle);
                    if (dd) dd.hide();
                }
            });
        })();
    </script>
    <script src="{{ asset('assets/js/offline-queue.js') }}?v={{ filemtime(public_path('assets/js/offline-queue.js')) }}"></script>
    <script>
        (function () {
            if (!('serviceWorker' in navigator) || !window.isSecureContext) return;

            window.addEventListener('load', function () {
                navigator.serviceWorker.register('{{ asset('sw.js') }}', { scope: '/' })
                    .then(function (registration) {
                        // Kiem tra ban moi moi khi mo man hinh POS.
                        registration.update().catch(function () {});
                    })
                    .catch(function () {
                        // Khong chan POS neu trinh duyet tu choi service worker.
                    });
            });

            // Dang xuat: xoa cac trang POS da cache tren may.
            document.addEventListener('submit', function (event) {
                var form = event.target;
                if (!form || form.tagName !== 'FORM') return;
                var action = form.getAttribute('action') || '';
                if (action.indexOf('/auth/logout') === -1) return;
                if (navigator.serviceWorker.controller) {
                    navigator.serviceWorker.controller.postMessage({ type: 'CLEAR_PAGES' });
                }
            }, true);
        })();
    </script>
    <script defer src="{{ asset('assets/js/alpine.min.js') }}"></script>
    @stack('scripts')
</body>
</html>
