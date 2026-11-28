<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đăng nhập · {{ config('app.name') }}</title>
    @php($faviconUrl = setting_image_url('store_logo') ?: asset('favicon.ico').'?v='.filemtime(public_path('favicon.ico')))
    <link rel="icon" href="{{ $faviconUrl }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ $faviconUrl }}">
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap-icons.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/pos.css') }}">
</head>
<body>
<div class="auth-wrap">
    <aside class="auth-aside">
        <div class="auth-aside__brand">
            <span class="auth-aside__mark"><i class="bi bi-cup-hot-fill"></i></span>
            <span>
                <span class="auth-aside__name d-block">Siêu Thị Trà Sữa</span>
                <span class="auth-aside__tag">Point of Sale</span>
            </span>
        </div>

        <div class="auth-aside__hero">
            <h1>Bán nhanh hơn,<br>phục vụ tốt hơn.</h1>
            <p>Hệ thống tính tiền tại quầy dành cho quán cà phê &amp; trà sữa. Chọn bàn, gọi món, in tạm tính và thanh toán chỉ trong vài chạm.</p>
        </div>

        <div class="auth-features">
            <span class="auth-feature"><i class="bi bi-grid-3x3-gap"></i> Sơ đồ bàn trực quan</span>
            <span class="auth-feature"><i class="bi bi-lightning-charge"></i> Thao tác tức thì</span>
            <span class="auth-feature"><i class="bi bi-shield-check"></i> Phân quyền 3 cấp</span>
        </div>
    </aside>

    <main class="auth-panel">
        <div class="auth-card">
            <h2>Đăng nhập ca làm</h2>
            <p class="auth-lead">Nhập tài khoản được cấp để bắt đầu bán hàng.</p>

            @if ($errors->any())
                <div class="alert-soft-danger mb-3">
                    <i class="bi bi-exclamation-circle me-1"></i>{{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('auth.login.store') }}" autocomplete="off">
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="username">Tên đăng nhập</label>
                    <div class="input-icon">
                        <i class="bi bi-person"></i>
                        <input type="text" class="form-control" id="username" name="username"
                               value="{{ old('username') }}" placeholder="admin" autofocus required>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="password">Mật khẩu</label>
                    <div class="input-icon">
                        <i class="bi bi-lock"></i>
                        <input type="password" class="form-control pe-5" id="password" name="password"
                               placeholder="••••••••" required>
                        <button class="toggle-pass" type="button" id="togglePass" aria-label="Hiện mật khẩu">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="d-flex align-items-center justify-content-between mb-4">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" value="1" id="remember" name="remember">
                        <label class="form-check-label" for="remember" style="font-size:13px">Ghi nhớ đăng nhập</label>
                    </div>
                    <span class="text-muted" style="font-size:12px">Quên mật khẩu? Liên hệ quản lý</span>
                </div>

                <button type="submit" class="btn btn-brand w-100 btn-login">
                    <i class="bi bi-box-arrow-in-right me-1"></i> Vào quầy POS
                </button>
            </form>

            <div class="auth-foot">
                {{ config('app.name') }} · v{{ config('app.version', '1.0.0') }}
            </div>
        </div>
    </main>
</div>

<script>
    document.getElementById('togglePass')?.addEventListener('click', function () {
        const input = document.getElementById('password');
        const icon = this.querySelector('i');
        if (input.type === 'password') {
            input.type = 'text';
            icon.className = 'bi bi-eye-slash';
        } else {
            input.type = 'password';
            icon.className = 'bi bi-eye';
        }
    });
</script>
</body>
</html>
