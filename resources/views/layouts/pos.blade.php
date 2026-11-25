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
    @stack('head')
</head>
<body>
    <header class="pos-topbar">
        <a href="{{ route('order.pos') }}" class="pos-brand">
            <span class="pos-brand__mark"><i class="bi bi-cup-hot-fill"></i></span>
            <span>
                <span class="pos-brand__name d-block">Siêu Thị Trà Sữa</span>
                <span class="pos-brand__sub">POS bán hàng</span>
            </span>
        </a>

        <div class="pos-topbar__spacer"></div>

        <a href="{{ route('shift.index') }}" class="pos-fs" title="Ca làm việc" aria-label="Ca làm việc">
            <i class="bi bi-clock-history" aria-hidden="true"></i>
        </a>

        @if (auth()->user()?->isAdmin())
            <a href="{{ route('admin.reports.index') }}" class="pos-fs" title="Thống kê doanh số" aria-label="Thống kê doanh số">
                <i class="bi bi-graph-up-arrow" aria-hidden="true"></i>
            </a>
        @endif

        @if (auth()->user()?->canManageStore())
            <a href="{{ route('admin.activity.index') }}" class="pos-fs" title="Nhật ký hoạt động nhân viên" aria-label="Nhật ký hoạt động nhân viên">
                <i class="bi bi-clipboard-data" aria-hidden="true"></i>
            </a>
        @endif

        <div class="pos-clock">
            <div class="pos-clock__time" id="posClockTime">{{ now()->format('H:i') }}</div>
            <div class="pos-clock__date" id="posClockDate">{{ now()->translatedFormat('l, d/m/Y') }}</div>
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
                <i class="bi bi-chevron-down" style="font-size:11px;opacity:.6"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li class="px-3 py-2">
                    <div class="fw-bold" style="font-size:13px">{{ auth()->user()?->name }}</div>
                    <div class="text-muted" style="font-size:11.5px">{{ '@'.auth()->user()?->username }} · {{ auth()->user()?->role_label }}</div>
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
    <script defer src="{{ asset('assets/js/alpine.min.js') }}"></script>
    @stack('scripts')
</body>
</html>
