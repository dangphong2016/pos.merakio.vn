<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'POS') · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}?v={{ filemtime(public_path('favicon.ico')) }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap-icons.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/pos.css') }}?v={{ filemtime(public_path('assets/css/pos.css')) }}">
    <script>
        // Áp chế độ hiển thị trước khi vẽ để tránh nháy màu.
        (function () {
            var mode = 'light';
            try {
                var saved = localStorage.getItem('pos-ui');
                if (saved === 'contrast' || saved === 'dark') mode = saved;
            } catch (e) {}
            document.documentElement.setAttribute('data-pos-ui', mode);
        })();
    </script>
    @stack('head')
</head>
<body>
    <div class="pos-offline-banner" id="posOfflineBanner" role="alert" aria-live="assertive" hidden>
        <i class="bi bi-wifi-off" aria-hidden="true"></i>
        <span>Mất kết nối mạng — thao tác thêm món / thanh toán sẽ không được lưu. Kiểm tra Wi-Fi/Internet rồi thử lại.</span>
    </div>

    <header class="pos-topbar">
        <a href="{{ route(auth()->user()?->isKitchen() ? 'order.kitchen.index' : 'order.pos') }}" class="pos-brand">
            <span class="pos-brand__mark"><i class="bi bi-cup-hot-fill"></i></span>
            <span>
                <span class="pos-brand__name d-block">Siêu Thị Trà Sữa</span>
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

        <div class="dropdown pos-view">
            <button class="pos-fs pos-view__btn" id="posViewBtn" type="button"
                    data-bs-toggle="dropdown" aria-expanded="false"
                    title="Chế độ hiển thị" aria-label="Chế độ hiển thị">
                <i class="bi bi-circle-half" aria-hidden="true"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="posViewBtn">
                <li><h6 class="dropdown-header">Chế độ hiển thị</h6></li>
                <li>
                    <button class="dropdown-item" type="button" data-pos-ui-set="light">
                        <i class="bi bi-sun me-2"></i>Sáng (mặc định)
                    </button>
                </li>
                <li>
                    <button class="dropdown-item" type="button" data-pos-ui-set="contrast">
                        <i class="bi bi-circle-half me-2"></i>Tương phản cao
                    </button>
                </li>
                <li>
                    <button class="dropdown-item" type="button" data-pos-ui-set="dark">
                        <i class="bi bi-moon-stars me-2"></i>Tối (ca đêm)
                    </button>
                </li>
            </ul>
        </div>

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
                time.textContent = pad(d.getHours()) + ':' + pad(d.getMinutes());
                date.textContent = days[d.getDay()] + ', ' + pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + '/' + d.getFullYear();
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

            function sync() {
                const on = !!active();
                btn.setAttribute('aria-pressed', on ? 'true' : 'false');
                btn.title = on ? 'Thoát toàn màn hình' : 'Bật toàn màn hình';
                btn.setAttribute('aria-label', btn.title);
                icon.className = 'bi ' + (on ? 'bi-fullscreen-exit' : 'bi-arrows-fullscreen');
            }

            btn.addEventListener('click', function () {
                if (!request) {
                    alert('Trình duyệt chưa hỗ trợ toàn màn hình. Vui lòng nhấn F11.');
                    return;
                }

                if (active()) {
                    if (exit) exit.call(document);
                    return;
                }

                try {
                    const result = request.call(root);
                    if (result && typeof result.catch === 'function') {
                        result.catch(function () {
                            alert('Không thể bật toàn màn hình. Vui lòng nhấn F11.');
                        });
                    }
                } catch (e) {
                    alert('Không thể bật toàn màn hình. Vui lòng nhấn F11.');
                }
            });

            ['fullscreenchange', 'webkitfullscreenchange', 'MSFullscreenChange'].forEach(function (evt) {
                document.addEventListener(evt, sync);
            });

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
                if (window.posToast) window.posToast('Mất kết nối mạng. Thao tác sẽ không được lưu.', 'error');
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
            var ICONS = { light: 'bi-sun', contrast: 'bi-circle-half', dark: 'bi-moon-stars' };

            function apply(mode) {
                if (mode !== 'contrast' && mode !== 'dark') mode = 'light';
                root.setAttribute('data-pos-ui', mode);
                try { localStorage.setItem(KEY, mode); } catch (e) {}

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
    <script defer src="{{ asset('assets/js/alpine.min.js') }}"></script>
    @stack('scripts')
</body>
</html>
