@extends('layouts.pos')

@section('title', $mode === 'create' ? 'Tạo tài khoản' : 'Sửa tài khoản '.$account->username)

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/users.css') }}?v={{ filemtime(public_path('assets/css/users.css')) }}">
@endpush

@php
    $isEdit = $mode === 'edit';
    $roles = $roles ?? \App\Models\User::ROLES;
    $selectedRole = old('role', $account->role ?: \App\Models\User::ROLE_STAFF);
    $isActive = (bool) old('is_active', $account->is_active ?? true);
    $isSelf = $isEdit && $account->id === auth()->id();
@endphp

@section('content')
<div class="pos-page um-page um-form-page">
    <a class="um-back" href="{{ route('admin.users.index') }}">
        <i class="bi bi-arrow-left"></i> Danh sách tài khoản
    </a>

    <div class="pos-page__head um-form-head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-person-gear"></i></span>
                {{ $isEdit ? 'Chỉnh sửa tài khoản' : 'Tạo tài khoản mới' }}
            </h1>
            <p class="pos-subtitle">
                @if ($isEdit)
                    &#64;{{ $account->username }} · {{ $account->role_label }} · tạo ngày {{ $account->created_at?->format('d/m/Y') }}
                @else
                    Tài khoản dùng để đăng nhập POS / màn hình bếp. Mật khẩu có thể đổi lại bất cứ lúc nào.
                @endif
            </p>
        </div>
        @if ($isEdit && $account->last_login_at)
            <span class="um-login-badge"><i class="bi bi-clock-history me-1"></i> Đăng nhập gần nhất {{ $account->last_login_at->format('H:i d/m/Y') }}</span>
        @endif
    </div>

    @if ($errors->any())
        <div class="alert alert-danger um-flash" role="alert">
            <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-2"></i>Vui lòng kiểm tra lại thông tin:</div>
            <ul class="mb-0 ps-4">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($isEdit && $account->trashed())
        <div class="um-notice um-notice--violet">
            <i class="bi bi-archive"></i>
            <div>
                <strong>Tài khoản đang ở trạng thái lưu trữ</strong>
                <p>
                    Đã xóa mềm ngày {{ $account->deleted_at?->format('d/m/Y H:i') }}. Chỉnh sửa không thể kích hoạt lại —
                    hãy <a href="{{ route('admin.users.index', ['status' => 'archived']) }}">khôi phục</a> tài khoản trước.
                </p>
            </div>
        </div>
    @endif

    <div class="um-form-grid">
        <form method="POST"
              action="{{ $isEdit ? route('admin.users.update', $account->id) : route('admin.users.store') }}"
              class="um-card um-form">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <section class="um-section">
                <h2 class="um-section__title"><i class="bi bi-person-vcard"></i> Thông tin đăng nhập</h2>

                <div class="um-field">
                    <label class="form-label" for="umName">Tên hiển thị <span class="um-req">*</span></label>
                    <input id="umName" type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                           value="{{ old('name', $account->name) }}" maxlength="100" autocomplete="name" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Tên hiện trên thanh POS, phiếu bếp và nhật ký hoạt động.</div>
                </div>

                <div class="um-field-row">
                    <div class="um-field">
                        <label class="form-label" for="umUsername">Tên đăng nhập @if (! $isEdit)<span class="um-req">*</span>@endif</label>
                        <div class="input-group">
                            <span class="input-group-text">&#64;</span>
                            @if ($isEdit)
                                {{-- Username là danh tính cố định sau khi tạo: nếu gõ nhầm hãy lưu trữ tài khoản rồi xóa vĩnh viễn (khi chưa phát sinh giao dịch), sau đó tạo lại. --}}
                                <input id="umUsername" type="text" class="form-control"
                                       value="{{ $account->username }}"
                                       readonly disabled aria-readonly="true" tabindex="-1">
                            @else
                                <input id="umUsername" type="text" name="username"
                                       class="form-control @error('username') is-invalid @enderror"
                                       value="{{ old('username', $account->username) }}" maxlength="50"
                                       autocomplete="username" autocapitalize="none" spellcheck="false" required>
                                @error('username')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            @endif
                        </div>
                        <div class="form-text">
                            {{ $isEdit
                                ? 'Tên đăng nhập không đổi được sau khi tạo. Gõ nhầm? Lưu trữ tài khoản này rồi xóa vĩnh viễn (nếu chưa có giao dịch) và tạo lại.'
                                : 'Chữ thường không dấu, số và . _ - (3–50 ký tự). Sẽ không đổi được sau khi tạo.' }}
                        </div>
                    </div>

                    <div class="um-field">
                        <label class="form-label" for="umEmail">Email</label>
                        <input id="umEmail" type="email" name="email" class="form-control @error('email') is-invalid @enderror"
                               value="{{ old('email', $account->email) }}" maxlength="150" autocomplete="email">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Không bắt buộc — dùng khi cần liên hệ.</div>
                    </div>
                </div>

                <div class="um-field-row">
                    <div class="um-field">
                        <label class="form-label" for="umPassword">
                            Mật khẩu @if (! $isEdit)<span class="um-req">*</span>@endif
                        </label>
                        <input id="umPassword" type="password" name="password"
                               class="form-control @error('password') is-invalid @enderror"
                               autocomplete="new-password" @if (! $isEdit) required @endif>
                        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">
                            {{ $isEdit ? 'Để trống nếu không đổi mật khẩu. Đổi mật khẩu sẽ đăng xuất mọi thiết bị.' : 'Tối thiểu 6 ký tự.' }}
                        </div>
                    </div>

                    <div class="um-field">
                        <label class="form-label" for="umPasswordConfirm">Xác nhận mật khẩu</label>
                        <input id="umPasswordConfirm" type="password" name="password_confirmation" class="form-control"
                               autocomplete="new-password" @if (! $isEdit) required @endif>
                    </div>
                </div>
            </section>

            <section class="um-section">
                <h2 class="um-section__title"><i class="bi bi-shield-check"></i> Vai trò &amp; quyền</h2>

                @if ($isSelf)
                    {{-- Input disabled khong duoc submit: gui role hien tai de server doi chieu (va chan neu co y tu doi quyen). --}}
                    <input type="hidden" name="role" value="{{ $account->role }}">
                @endif

                <div class="um-roles">
                    @foreach ($roles as $key => $role)
                        <label class="um-role-option">
                            <input type="radio" name="role" value="{{ $key }}" @checked($selectedRole === $key)
                                   @disabled($isSelf)>
                            <span class="um-role-option__body">
                                <span class="um-role-option__icon um-role-option__icon--{{ $role['tone'] }}">
                                    <i class="bi {{ $role['icon'] }}"></i>
                                </span>
                                <span class="um-role-option__text">
                                    <span class="um-role-option__label">{{ $role['label'] }}</span>
                                    <span class="um-role-option__hint">{{ $role['hint'] }}</span>
                                </span>
                                <span class="um-role-option__check"><i class="bi bi-check-circle-fill"></i></span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('role')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                @if ($isSelf)
                    <div class="form-text">Bạn không thể tự đổi vai trò của chính mình.</div>
                @endif
            </section>

            <section class="um-section">
                <h2 class="um-section__title"><i class="bi bi-toggle-on"></i> Trạng thái đăng nhập</h2>

                <label class="um-switch">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked($isActive) @disabled($isSelf || ($isEdit && $account->trashed()))>
                    @if ($isSelf)
                        {{-- Checkbox disabled khong duoc submit: giu trang thai dang dang nhap, server van chan tu khoa. --}}
                        <input type="hidden" name="is_active" value="1">
                    @endif
                    <span class="um-switch__track" aria-hidden="true"><span class="um-switch__dot"></span></span>
                    <span class="um-switch__text">
                        <strong>Cho phép đăng nhập</strong>
                        <span>Tắt để khóa tài khoản mà vẫn giữ toàn bộ lịch sử.</span>
                    </span>
                </label>
                @if ($isSelf)
                    <div class="form-text">Bạn không thể tự khóa tài khoản đang đăng nhập.</div>
                @endif
                @error('is_active')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
            </section>

            <div class="um-form-actions">
                <a class="btn btn-soft" href="{{ route('admin.users.index') }}">Hủy</a>
                <button class="btn btn-brand" type="submit">
                    <i class="bi {{ $isEdit ? 'bi-check2-circle' : 'bi-person-plus' }} me-1"></i>
                    {{ $isEdit ? 'Lưu thay đổi' : 'Tạo tài khoản' }}
                </button>
            </div>
        </form>

        <aside class="um-side">
            <div class="um-card um-side-card">
                <h2 class="um-side-card__title"><i class="bi bi-shield-lock"></i> Toàn vẹn dữ liệu</h2>
                @if ($isEdit)
                    <div class="um-side-stat">
                        <span class="um-side-stat__value">{{ number_format($footprintTotal, 0, ',', '.') }}</span>
                        <span class="um-side-stat__label">bản ghi tham chiếu tài khoản này</span>
                    </div>
                    <p class="um-side-text">
                        @if ($footprintTotal > 0)
                            Tài khoản đã phát sinh đơn hàng / nhật ký / ca làm nên <strong>không bao giờ bị xóa cứng</strong>.
                            Khi cần cho nghỉ việc, hãy <strong>khóa đăng nhập</strong> hoặc <strong>lưu trữ</strong>.
                        @else
                            Tài khoản chưa phát sinh giao dịch. Có thể lưu trữ và sau đó xóa vĩnh viễn nếu tạo nhầm.
                        @endif
                    </p>
                @else
                    <p class="um-side-text">
                        Nhân viên đã phát sinh giao dịch sẽ chỉ bị <strong>khóa / lưu trữ</strong>, không xóa cứng,
                        để đơn hàng và nhật ký luôn truy vết được người thực hiện.
                    </p>
                @endif
            </div>

            <div class="um-card um-side-card">
                <h2 class="um-side-card__title"><i class="bi bi-info-circle"></i> Quy tắc an toàn</h2>
                <ul class="um-rules">
                    <li>Tên đăng nhập không đổi được sau khi tạo — gõ nhầm thì lưu trữ rồi xóa vĩnh viễn và tạo lại.</li>
                    <li>Không thể tự khóa, tự xóa hoặc tự đổi vai trò của chính mình.</li>
                    <li>Luôn phải còn ít nhất một <strong>quản trị viên</strong> đang hoạt động.</li>
                    <li>Đổi mật khẩu sẽ đăng xuất tài khoản khỏi mọi thiết bị.</li>
                    <li>Tên đăng nhập của tài khoản đã lưu trữ vẫn được giữ chỗ để không trùng danh tính.</li>
                </ul>
            </div>
        </aside>
    </div>
</div>
@endsection
