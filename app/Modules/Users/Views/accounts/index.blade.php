@extends('layouts.pos')

@section('title', 'Quản lý tài khoản')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/users.css') }}?v={{ filemtime(public_path('assets/css/users.css')) }}">
@endpush

@section('content')
@php
    $hasFilters = $filters['q'] !== '' || $filters['role'] !== '' || $filters['status'] !== '' || $filters['sort'] !== 'newest';
    $tabLink = fn (array $overrides = []) => route('admin.users.index', array_filter(array_merge([
        'q' => $filters['q'] ?: null,
        'role' => $filters['role'] ?: null,
        'status' => $filters['status'] ?: null,
        'sort' => $filters['sort'] === 'newest' ? null : $filters['sort'],
    ], $overrides), fn ($value) => $value !== null && $value !== ''));
@endphp

<div class="pos-page um-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-people"></i></span>
                Quản lý tài khoản
            </h1>
            <p class="pos-subtitle">
                Thêm, sửa, khóa và lưu trữ tài khoản nội bộ. Tài khoản đã phát sinh đơn hàng,
                nhật ký hay ca làm sẽ được <strong>lưu trữ</strong> thay vì xóa, để lịch sử luôn còn người chịu trách nhiệm.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('admin.activity.index') }}">
                <i class="bi bi-clipboard-data me-1"></i> Nhật ký hoạt động
            </a>
            <a class="btn btn-brand" href="{{ route('admin.users.import') }}">
                <i class="bi bi-filetype-csv me-1"></i> Nhập CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.users.export', array_filter(request()->query(), fn ($value) => $value !== '' && $value !== null)) }}">
                <i class="bi bi-download me-1"></i> Xuất CSV
            </a>
            <a class="btn btn-brand" href="{{ route('admin.users.create') }}">
                <i class="bi bi-person-plus me-1"></i> Tạo tài khoản
            </a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show um-flash" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show um-flash" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-people"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($counts['total'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Tổng tài khoản</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-person-check"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($counts['active'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Đang hoạt động</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-person-lock"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($counts['inactive'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Đang khóa đăng nhập</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-archive"></i></div>
            <div>
                <div class="stat-card__value">{{ number_format($counts['archived'], 0, ',', '.') }}</div>
                <div class="stat-card__label">Đã lưu trữ</div>
            </div>
        </div>
    </div>

    <section class="um-panel">
        <form class="um-filters" method="GET" action="{{ route('admin.users.index') }}" id="umFilterForm">
            <div class="um-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control"
                       placeholder="Tìm theo tên, tên đăng nhập hoặc email…" aria-label="Tìm tài khoản">
                @if ($filters['q'] !== '')
                    <a href="{{ $tabLink(['q' => null]) }}" class="um-search__clear" title="Xóa từ khóa"><i class="bi bi-x-lg"></i></a>
                @endif
            </div>

            <select name="role" class="form-select um-select" aria-label="Vai trò" data-auto-submit>
                <option value="">Mọi vai trò</option>
                @foreach ($roles as $key => $role)
                    <option value="{{ $key }}" @selected($filters['role'] === $key)>{{ $role['label'] }}</option>
                @endforeach
            </select>

            <select name="sort" class="form-select um-select" aria-label="Sắp xếp" data-auto-submit>
                <option value="newest" @selected($filters['sort'] === 'newest')>Mới tạo gần đây</option>
                <option value="name" @selected($filters['sort'] === 'name')>Tên A → Z</option>
                <option value="last_login" @selected($filters['sort'] === 'last_login')>Đăng nhập gần nhất</option>
                <option value="role" @selected($filters['sort'] === 'role')>Theo vai trò</option>
            </select>

            @if ($filters['status'] !== '')
                <input type="hidden" name="status" value="{{ $filters['status'] }}">
            @endif

            <button class="btn btn-soft" type="submit"><i class="bi bi-funnel me-1"></i> Lọc</button>

            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('admin.users.index') }}">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Đặt lại
                </a>
            @endif
        </form>

        <div class="um-chips" role="tablist" aria-label="Trạng thái tài khoản">
            <a class="um-chip {{ $filters['status'] === '' ? 'is-active' : '' }}" href="{{ $tabLink(['status' => null]) }}">
                Tất cả <span class="um-chip__count">{{ number_format($counts['total'], 0, ',', '.') }}</span>
            </a>
            <a class="um-chip um-chip--green {{ $filters['status'] === 'active' ? 'is-active' : '' }}" href="{{ $tabLink(['status' => 'active']) }}">
                <i class="bi bi-person-check"></i> Hoạt động <span class="um-chip__count">{{ number_format($counts['active'], 0, ',', '.') }}</span>
            </a>
            <a class="um-chip um-chip--amber {{ $filters['status'] === 'inactive' ? 'is-active' : '' }}" href="{{ $tabLink(['status' => 'inactive']) }}">
                <i class="bi bi-person-lock"></i> Đã khóa <span class="um-chip__count">{{ number_format($counts['inactive'], 0, ',', '.') }}</span>
            </a>
            <a class="um-chip um-chip--violet {{ $filters['status'] === 'archived' ? 'is-active' : '' }}" href="{{ $tabLink(['status' => 'archived']) }}">
                <i class="bi bi-archive"></i> Lưu trữ <span class="um-chip__count">{{ number_format($counts['archived'], 0, ',', '.') }}</span>
            </a>
        </div>
    </section>

    <section class="um-table-card">
        <header class="um-table-head">
            <div>
                <h2 class="um-table-title">Danh sách tài khoản</h2>
                <span class="um-table-sub">
                    {{ $accounts->total() }} tài khoản
                    @if ($hasFilters) · đang áp dụng bộ lọc @endif
                </span>
            </div>
            <span class="um-table-hint"><i class="bi bi-info-circle me-1"></i>Nhấn vào dòng để chỉnh sửa</span>
        </header>

        <div class="um-table-wrap">
            <table class="um-table">
                <thead>
                    <tr>
                        <th class="um-col-user">Tài khoản</th>
                        <th class="um-col-role">Vai trò</th>
                        <th class="um-col-status">Trạng thái</th>
                        <th class="um-col-login">Đăng nhập gần nhất</th>
                        <th class="um-col-footprint">Dấu vết dữ liệu</th>
                        <th class="um-col-actions"><span class="visually-hidden">Thao tác</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($accounts as $account)
                        @php
                            $isSelf = $account->id === auth()->id();
                            $isArchived = $account->trashed();
                            $footprint = $footprints[$account->id] ?? 0;
                            $isLastAdmin = ! $isArchived && $account->isAdmin() && $account->is_active && $activeAdminCount <= 1;
                        @endphp
                        <tr class="um-row" data-href="{{ route('admin.users.edit', $account->id) }}" tabindex="0"
                            aria-label="Chỉnh sửa tài khoản {{ $account->username }}">
                            <td class="um-col-user">
                                <div class="um-person">
                                    <span class="um-avatar um-avatar--{{ $account->role_tone }}">{{ $account->initials }}</span>
                                    <div class="um-person__body">
                                        <div class="um-person__name">
                                            {{ $account->name }}
                                            @if ($isSelf)
                                                <span class="um-tag">Bạn</span>
                                            @endif
                                        </div>
                                        <div class="um-person__meta">
                                            <span class="um-username">&#64;{{ $account->username }}</span>
                                            @if ($account->email)
                                                <span class="um-dot" aria-hidden="true">•</span>
                                                <span class="um-email">{{ $account->email }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="um-col-role">
                                <span class="um-role um-role--{{ $account->role_tone }}">
                                    <i class="bi {{ $account->role_icon }}"></i> {{ $account->role_label }}
                                </span>
                            </td>
                            <td class="um-col-status">
                                @if ($isArchived)
                                    <span class="um-state um-state--violet"><i class="bi bi-archive"></i> Lưu trữ</span>
                                    <div class="um-state__hint">Đã xóa mềm {{ $account->deleted_at?->format('d/m/Y') }}</div>
                                @elseif ($account->is_active)
                                    <span class="um-state um-state--green"><i class="bi bi-check-circle"></i> Hoạt động</span>
                                    <div class="um-state__hint">Được đăng nhập hệ thống</div>
                                @else
                                    <span class="um-state um-state--amber"><i class="bi bi-lock"></i> Đã khóa</span>
                                    <div class="um-state__hint">Chặn đăng nhập, giữ dữ liệu</div>
                                @endif
                            </td>
                            <td class="um-col-login">
                                @if ($account->last_login_at)
                                    <div class="um-login">{{ $account->last_login_at->format('H:i · d/m/Y') }}</div>
                                    <div class="um-login__hint">{{ $account->last_login_at->diffForHumans() }}</div>
                                @else
                                    <div class="um-login um-login--empty">Chưa đăng nhập</div>
                                @endif
                            </td>
                            <td class="um-col-footprint">
                                @if ($footprint > 0)
                                    <span class="um-foot um-foot--has" title="Số bản ghi đang tham chiếu tới tài khoản này">
                                        <i class="bi bi-link-45deg"></i> {{ number_format($footprint, 0, ',', '.') }}
                                    </span>
                                    <div class="um-foot__hint">{{ $isArchived ? 'Không thể xóa vĩnh viễn' : 'Giữ nguyên khi lưu trữ' }}</div>
                                @else
                                    <span class="um-foot um-foot--none"><i class="bi bi-dash-lg"></i></span>
                                    <div class="um-foot__hint">{{ $isArchived ? 'Có thể xóa vĩnh viễn' : 'Chưa phát sinh' }}</div>
                                @endif
                            </td>
                            <td class="um-col-actions" onclick="event.stopPropagation()">
                                <div class="um-actions">
                                    @if ($isArchived)
                                        <form method="POST" action="{{ route('admin.users.restore', $account->id) }}">
                                            @csrf @method('PATCH')
                                            <button class="um-icon-btn um-icon-btn--on" type="submit" title="Khôi phục tài khoản"
                                                    aria-label="Khôi phục {{ $account->username }}">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @elseif ($account->is_active)
                                        <form method="POST" action="{{ route('admin.users.status', $account->id) }}">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="is_active" value="0">
                                            <button class="um-icon-btn" type="submit" title="Khóa đăng nhập"
                                                    aria-label="Khóa {{ $account->username }}"
                                                    @disabled($isSelf || $isLastAdmin)>
                                                <i class="bi bi-lock"></i>
                                            </button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('admin.users.status', $account->id) }}">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="is_active" value="1">
                                            <button class="um-icon-btn um-icon-btn--on" type="submit" title="Kích hoạt đăng nhập"
                                                    aria-label="Kích hoạt {{ $account->username }}">
                                                <i class="bi bi-unlock"></i>
                                            </button>
                                        </form>
                                    @endif

                                    <a class="um-icon-btn" href="{{ route('admin.users.edit', $account->id) }}"
                                       title="Chỉnh sửa" aria-label="Chỉnh sửa {{ $account->username }}">
                                        <i class="bi bi-pencil"></i>
                                    </a>

                                    <div class="dropdown">
                                        <button class="um-icon-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false"
                                                title="Thêm thao tác" aria-label="Thêm thao tác cho {{ $account->username }}">
                                            <i class="bi bi-three-dots"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end um-menu">
                                            <li>
                                                <a class="dropdown-item" href="{{ route('admin.users.edit', $account->id) }}">
                                                    <i class="bi bi-pencil-square"></i> Chỉnh sửa
                                                </a>
                                            </li>
                                            @if ($isArchived)
                                                <li>
                                                    <form method="POST" action="{{ route('admin.users.restore', $account->id) }}">
                                                        @csrf @method('PATCH')
                                                        <button class="dropdown-item" type="submit">
                                                            <i class="bi bi-arrow-counterclockwise"></i> Khôi phục
                                                        </button>
                                                    </form>
                                                </li>
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <button class="dropdown-item text-danger" type="button"
                                                            data-bs-toggle="modal" data-bs-target="#umDeleteModal"
                                                            data-delete-mode="purge"
                                                            data-delete-action="{{ route('admin.users.purge', $account->id) }}"
                                                            data-delete-name="{{ $account->name }} (&#64;{{ $account->username }})"
                                                            data-delete-footprint="{{ $footprint }}">
                                                        <i class="bi bi-trash3"></i> Xóa vĩnh viễn
                                                    </button>
                                                </li>
                                            @else
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <button class="dropdown-item text-danger" type="button"
                                                            data-bs-toggle="modal" data-bs-target="#umDeleteModal"
                                                            data-delete-mode="archive"
                                                            data-delete-action="{{ route('admin.users.archive', $account->id) }}"
                                                            data-delete-name="{{ $account->name }} (&#64;{{ $account->username }})"
                                                            data-delete-footprint="{{ $footprint }}"
                                                            @disabled($isSelf || $isLastAdmin)>
                                                        <i class="bi bi-archive"></i> Lưu trữ tài khoản
                                                    </button>
                                                </li>
                                            @endif
                                        </ul>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="um-empty">
                                    <div class="um-empty__icon"><i class="bi bi-people"></i></div>
                                    <h3>Không có tài khoản nào</h3>
                                    <p>
                                        @if ($hasFilters)
                                            Không tìm thấy tài khoản phù hợp với bộ lọc hiện tại. Thử xóa bộ lọc để xem tất cả.
                                        @else
                                            Chưa có tài khoản nội bộ nào được tạo.
                                        @endif
                                    </p>
                                    <a class="btn btn-brand" href="{{ route('admin.users.create') }}">
                                        <i class="bi bi-person-plus me-1"></i> Tạo tài khoản đầu tiên
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($accounts->hasPages())
            <div class="um-pagination">{{ $accounts->links() }}</div>
        @endif
    </section>
</div>

{{-- Modal xác nhận lưu trữ / xóa vĩnh viễn --}}
<div class="modal fade" id="umDeleteModal" tabindex="-1" aria-labelledby="umDeleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content um-modal">
            <form method="POST" data-delete-form action="#">
                @csrf
                @method('DELETE')
                <div class="modal-header">
                    <h2 class="modal-title h5" id="umDeleteTitle">Xác nhận thao tác</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">
                        <span data-delete-lead>Bạn đang thao tác trên tài khoản</span>
                        <strong data-delete-name>—</strong>.
                    </p>
                    <div class="um-modal__note" data-delete-note>—</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-danger" data-delete-submit>Xác nhận</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        // Nhấn vào dòng để mở trang chỉnh sửa (bỏ qua khi bấm nút/thao tác).
        document.querySelectorAll('.um-row').forEach(function (row) {
            row.addEventListener('click', function () {
                window.location.href = row.dataset.href;
            });
            row.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' && !event.target.closest('button, a, input, select, form')) {
                    window.location.href = row.dataset.href;
                }
            });
        });

        // Modal xác nhận dùng chung cho "Lưu trữ" và "Xóa vĩnh viễn".
        var modal = document.getElementById('umDeleteModal');
        if (modal) {
            modal.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                if (!button) return;

                var form = modal.querySelector('[data-delete-form]');
                var mode = button.dataset.deleteMode;
                var footprint = parseInt(button.dataset.deleteFootprint || '0', 10);
                var nameEl = modal.querySelector('[data-delete-name]');
                var noteEl = modal.querySelector('[data-delete-note]');
                var submit = modal.querySelector('[data-delete-submit]');

                form.setAttribute('action', button.dataset.deleteAction);
                nameEl.textContent = button.dataset.deleteName;

                if (mode === 'purge') {
                    modal.querySelector('#umDeleteTitle').textContent = 'Xóa vĩnh viễn tài khoản';
                    submit.textContent = 'Xóa vĩnh viễn';
                    submit.disabled = footprint > 0;
                    noteEl.className = 'um-modal__note um-modal__note--danger';
                    noteEl.innerHTML = footprint > 0
                        ? '<i class="bi bi-shield-exclamation"></i> Tài khoản còn <strong>' + footprint.toLocaleString('vi-VN') +
                          '</strong> bản ghi nghiệp vụ tham chiếu nên <strong>không thể xóa vĩnh viễn</strong>. Hãy giữ ở dạng lưu trữ để bảo toàn lịch sử.'
                        : '<i class="bi bi-info-circle"></i> Tài khoản chưa phát sinh giao dịch. Hành động này <strong>không thể hoàn tác</strong>.';
                } else {
                    modal.querySelector('#umDeleteTitle').textContent = 'Lưu trữ tài khoản';
                    submit.textContent = 'Lưu trữ';
                    submit.disabled = false;
                    noteEl.className = 'um-modal__note';
                    noteEl.innerHTML = footprint > 0
                        ? '<i class="bi bi-shield-check"></i> Tài khoản đang được <strong>' + footprint.toLocaleString('vi-VN') +
                          '</strong> bản ghi tham chiếu (đơn hàng, nhật ký, ca làm). Tài khoản sẽ bị <strong>khóa đăng nhập và ẩn khỏi danh sách</strong>, nhưng toàn bộ lịch sử vẫn giữ nguyên.'
                        : '<i class="bi bi-info-circle"></i> Tài khoản chưa phát sinh giao dịch. Sau khi lưu trữ, bạn có thể <strong>xóa vĩnh viễn</strong> trong thẻ "Lưu trữ".';
                }
            });
        }

        // Tự gửi form khi đổi bộ lọc.
        document.querySelectorAll('[data-auto-submit]').forEach(function (select) {
            select.addEventListener('change', function () {
                var form = select.closest('form');
                if (form) form.submit();
            });
        });
    })();
</script>
@endpush
