{{--
    Hộp thoại "Tài khoản của tôi": đổi tên hiển thị / tên đăng nhập và mật khẩu.
    Mở từ menu người dùng ở góc phải topbar.
--}}
@php
    $profileUser = auth()->user();
    $profileErrors = $errors->profile;
    $profileTab = ($profileErrors->has('current_password') || $profileErrors->has('password')) ? 'password' : 'name';
    $profileHasFeedback = session('profile_status') || $profileErrors->any();
@endphp

@auth
<div class="modal fade" id="profileModal" tabindex="-1" aria-labelledby="profileModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title mb-0" id="profileModalLabel">Tài khoản của tôi</h5>
                    <div class="text-muted" style="font-size:14px">
                        {{ '@'.$profileUser->username }} · {{ $profileUser->role_label }}
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>

            <div class="modal-body">
                @if (session('profile_status'))
                    <div class="alert alert-success py-2 px-3 mb-3" style="font-size:14px">
                        <i class="bi bi-check2-circle me-1"></i> {{ session('profile_status') }}
                    </div>
                @endif

                @if ($profileErrors->any())
                    <div class="alert alert-danger py-2 px-3 mb-3" style="font-size:14px">
                        <i class="bi bi-exclamation-circle me-1"></i> {{ $profileErrors->first() }}
                    </div>
                @endif

                <ul class="nav nav-pills nav-fill mb-3" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link {{ $profileTab === 'name' ? 'active' : '' }}" id="profileTabNameBtn"
                                data-bs-toggle="pill" data-bs-target="#profileTabName" type="button"
                                role="tab" aria-controls="profileTabName"
                                aria-selected="{{ $profileTab === 'name' ? 'true' : 'false' }}">
                            <i class="bi bi-person-badge me-1"></i> Thông tin
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link {{ $profileTab === 'password' ? 'active' : '' }}" id="profileTabPasswordBtn"
                                data-bs-toggle="pill" data-bs-target="#profileTabPassword" type="button"
                                role="tab" aria-controls="profileTabPassword"
                                aria-selected="{{ $profileTab === 'password' ? 'true' : 'false' }}">
                            <i class="bi bi-shield-lock me-1"></i> Mật khẩu
                        </button>
                    </li>
                </ul>

                <div class="tab-content">
                    <div class="tab-pane fade {{ $profileTab === 'name' ? 'show active' : '' }}" id="profileTabName" role="tabpanel" aria-labelledby="profileTabNameBtn">
                        <form method="POST" action="{{ route('profile.name') }}">
                            @csrf
                            <div class="mb-3">
                                <label class="form-label" for="profileName">Tên hiển thị</label>
                                <input type="text" class="form-control @if ($profileErrors->has('name')) is-invalid @endif"
                                       id="profileName" name="name" maxlength="100" required
                                       value="{{ $profileUser->name }}">
                                @if ($profileErrors->has('name'))
                                    <div class="invalid-feedback">{{ $profileErrors->first('name') }}</div>
                                @endif
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="profileUsername">Tên đăng nhập</label>
                                <input type="text" class="form-control" id="profileUsername"
                                       value="{{ $profileUser->username }}" readonly disabled>
                                <div class="form-text">Tên đăng nhập không thể thay đổi.</div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="profileEmail">Email</label>
                                <input type="email" class="form-control" id="profileEmail"
                                       value="{{ $profileUser->email ?: '—' }}" readonly disabled>
                                <div class="form-text">Email không thể thay đổi. Liên hệ quản trị viên nếu cần cập nhật.</div>
                            </div>
                            <div class="d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Đóng</button>
                                <button type="submit" class="btn btn-brand">
                                    <i class="bi bi-save me-1"></i> Lưu thay đổi
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="tab-pane fade {{ $profileTab === 'password' ? 'show active' : '' }}" id="profileTabPassword" role="tabpanel" aria-labelledby="profileTabPasswordBtn">
                        <form method="POST" action="{{ route('profile.password') }}">
                            @csrf
                            <div class="mb-3">
                                <label class="form-label" for="profileCurrentPassword">Mật khẩu hiện tại</label>
                                <input type="password" class="form-control @if ($profileErrors->has('current_password')) is-invalid @endif"
                                       id="profileCurrentPassword" name="current_password" required
                                       autocomplete="current-password">
                                @if ($profileErrors->has('current_password'))
                                    <div class="invalid-feedback">{{ $profileErrors->first('current_password') }}</div>
                                @endif
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="profileNewPassword">Mật khẩu mới</label>
                                <input type="password" class="form-control @if ($profileErrors->has('password')) is-invalid @endif"
                                       id="profileNewPassword" name="password" required minlength="6"
                                       autocomplete="new-password">
                                @if ($profileErrors->has('password'))
                                    <div class="invalid-feedback">{{ $profileErrors->first('password') }}</div>
                                @endif
                                <div class="form-text">Tối thiểu 6 ký tự.</div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="profileNewPasswordConfirm">Nhập lại mật khẩu mới</label>
                                <input type="password" class="form-control" id="profileNewPasswordConfirm"
                                       name="password_confirmation" required minlength="6"
                                       autocomplete="new-password">
                            </div>
                            <div class="d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Đóng</button>
                                <button type="submit" class="btn btn-brand">
                                    <i class="bi bi-shield-lock me-1"></i> Đổi mật khẩu
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@if ($profileHasFeedback)
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var el = document.getElementById('profileModal');
        if (!el || !window.bootstrap) return;
        window.bootstrap.Modal.getOrCreateInstance(el).show();
        @if (session('profile_status'))
            if (typeof window.posToast === 'function') {
                window.posToast(@json(session('profile_status')));
            }
        @endif
    });
</script>
@endif

<script>
    (function () {
        // Mở modal "Tài khoản của tôi" đúng tab khi bấm từ menu người dùng.
        function openProfile(tab) {
            var el = document.getElementById('profileModal');
            if (!el || !window.bootstrap) return;
            window.bootstrap.Modal.getOrCreateInstance(el).show();
            if (tab) {
                var btn = document.getElementById('profileTab' + (tab === 'password' ? 'Password' : 'Name') + 'Btn');
                if (btn) window.bootstrap.Tab.getOrCreateInstance(btn).show();
            }
        }

        document.addEventListener('click', function (event) {
            var link = event.target.closest('[data-profile-open]');
            if (!link) return;
            event.preventDefault();
            openProfile(link.getAttribute('data-profile-open'));
        });
    })();
</script>
@endauth
