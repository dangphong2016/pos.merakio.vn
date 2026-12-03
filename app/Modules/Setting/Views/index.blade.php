@extends('layouts.pos')

@section('title', 'Cấu hình hệ thống')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/setting.css') }}?v={{ filemtime(public_path('assets/css/setting.css')) }}">
@endpush

@section('content')
@php
    $group = $groups[$activeGroup];
    $overriddenGroups = collect($overrides)->filter(fn ($total) => (int) $total > 0)->count();
    $totalOverrides = (int) collect($overrides)->sum();
    $activeOverrides = (int) ($overrides[$activeGroup] ?? 0);
@endphp
<div class="pos-page st-page">
    <header class="st-hero">
        <div class="st-hero__main">
            <span class="st-hero__icon" aria-hidden="true"><i class="bi bi-sliders2"></i></span>
            <div>
                <div class="st-hero__eyebrow">Quản trị hệ thống</div>
                <h1 class="st-hero__title">Cấu hình POS</h1>
                <p class="st-hero__desc">
                    Thiết lập dùng chung cho mọi máy bán hàng: thông tin cửa hàng, hoá đơn,
                    quy tắc bán hàng, thuế, tích điểm và kho.
                </p>
            </div>
        </div>
        <div class="st-hero__stats">
            <div class="st-chip">
                <strong>{{ $overriddenGroups }}<span>/{{ count($groups) }}</span></strong>
                <span>nhóm đã tuỳ chỉnh</span>
            </div>
            <div class="st-chip">
                <strong>{{ $totalOverrides }}</strong>
                <span>giá trị ghi đè</span>
            </div>
        </div>
    </header>

    @if (session('status'))
        <div class="st-alert st-alert--success" role="status">
            <i class="bi bi-check2-circle" aria-hidden="true"></i>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @if ($errors->any())
        <div class="st-alert st-alert--danger" role="alert">
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            <div>
                <strong>{{ $errors->count() }} trường chưa hợp lệ.</strong>
                <ul class="st-alert__list">
                    @foreach ($errors->keys() as $errorKey)
                        <li>
                            <a href="#st_{{ $errorKey }}">{{ $errors->first($errorKey) }}</a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <div class="st-layout">
        <aside class="st-side">
            <div class="st-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" id="stFilter" autocomplete="off"
                       placeholder="Tìm thiết lập…" aria-label="Tìm thiết lập trong nhóm đang mở">
                <kbd>/</kbd>
            </div>

            <nav class="st-nav" aria-label="Nhóm cấu hình">
                @foreach ($groups as $key => $item)
                    @php
                        $count = (int) ($overrides[$key] ?? 0);
                        $isActive = $key === $activeGroup;
                    @endphp
                    <a class="st-nav__item {{ $isActive ? 'is-active' : '' }}"
                       href="{{ route('admin.settings.index', ['g' => $key]) }}"
                       @if ($isActive) aria-current="page" @endif>
                        <span class="st-nav__icon"><i class="bi {{ $item['icon'] }}"></i></span>
                        <span class="st-nav__text">
                            <span class="st-nav__label">{{ $item['title'] }}</span>
                            <span class="st-nav__desc">{{ count($item['fields']) }} thiết lập</span>
                        </span>
                        @if ($count > 0)
                            <span class="st-nav__badge" title="{{ $count }} giá trị đã tuỳ chỉnh">{{ $count }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>

            <div class="st-side__note">
                <i class="bi bi-shield-check" aria-hidden="true"></i>
                Chỉ quản trị viên xem được trang này. Mọi thay đổi đều được ghi nhật ký.
            </div>
        </aside>

        <section class="st-panel">
            <header class="st-panel__head">
                <div class="st-panel__title-wrap">
                    <span class="st-panel__icon"><i class="bi {{ $group['icon'] }}"></i></span>
                    <div>
                        <h2 class="st-panel__title">{{ $group['title'] }}</h2>
                        <p class="st-panel__desc">{{ $group['desc'] }}</p>
                    </div>
                </div>
                <span class="st-pill {{ $activeOverrides > 0 ? 'st-pill--active' : '' }}">
                    @if ($activeOverrides > 0)
                        <i class="bi bi-pencil-square" aria-hidden="true"></i> {{ $activeOverrides }} tuỳ chỉnh
                    @else
                        <i class="bi bi-sliders" aria-hidden="true"></i> Đang dùng mặc định
                    @endif
                </span>
            </header>

            <form method="POST" action="{{ route('admin.settings.update', ['group' => $activeGroup]) }}"
                  enctype="multipart/form-data" class="st-form" id="settingsForm" novalidate>
                @csrf
                @method('PUT')

                <div class="st-panel__body" id="stFields">
                    @foreach ($sections as $sectionKey => $section)
                        <section class="st-section" data-st-section>
                            <div class="st-section__head">
                                <h3 class="st-section__title">{{ $section['title'] }}</h3>
                                @if (! empty($section['desc']))
                                    <p class="st-section__desc">{{ $section['desc'] }}</p>
                                @endif
                            </div>
                            <div class="row g-3">
                                @foreach ($section['keys'] as $fieldKey)
                                    @php($field = $fields[$fieldKey] ?? null)
                                    @if ($field)
                                        @include('setting::_field', [
                                            'field' => $field,
                                            'value' => $values[$field['key']] ?? null,
                                        ])
                                    @endif
                                @endforeach
                            </div>
                        </section>
                    @endforeach

                    <div class="st-noresult" id="stNoResult" hidden>
                        <i class="bi bi-search" aria-hidden="true"></i>
                        Không tìm thấy thiết lập nào khớp từ khoá.
                    </div>
                </div>

                <footer class="st-savebar">
                    <div class="st-savebar__state" id="stDirtyState" aria-live="polite">
                        <span class="st-savebar__dot" aria-hidden="true"></span>
                        <span id="stDirtyText">Mọi thay đổi đã được lưu</span>
                    </div>
                    <div class="st-savebar__actions">
                        @if ($activeOverrides > 0)
                            <button class="btn btn-ghost st-reset" type="submit"
                                    form="settingsResetForm" data-confirm-reset>
                                <i class="bi bi-arrow-counterclockwise me-1"></i> Khôi phục mặc định
                            </button>
                        @endif
                        <button class="btn btn-brand st-save" type="submit" id="stSaveBtn">
                            <i class="bi bi-check2 me-1"></i> Lưu thay đổi
                            <kbd>Ctrl S</kbd>
                        </button>
                    </div>
                </footer>
            </form>

            <form method="POST" action="{{ route('admin.settings.reset', ['group' => $activeGroup]) }}"
                  id="settingsResetForm">
                @csrf
            </form>
        </section>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        var form = document.getElementById('settingsForm');
        if (!form) return;

        // ---- Định dạng số tiền / phần trăm ----------------------------------
        form.querySelectorAll('[data-money]').forEach(function (input) {
            input.addEventListener('blur', function () {
                var digits = input.value.replace(/\D+/g, '');
                input.value = digits ? Number(digits).toLocaleString('vi-VN') : '';
            });
        });

        form.querySelectorAll('[data-percent]').forEach(function (input) {
            input.addEventListener('blur', function () {
                input.value = input.value.replace(/\s+/g, '').replace(/,/g, '.');
            });
        });

        // Giờ HH:MM luôn hiển thị 24 giờ, không phụ thuộc locale trình duyệt.
        form.querySelectorAll('[data-time]').forEach(function (input) {
            input.addEventListener('input', function () {
                var digits = input.value.replace(/\D+/g, '').slice(0, 4);
                input.value = digits.length > 2 ? digits.slice(0, 2) + ':' + digits.slice(2) : digits;
            });

            input.addEventListener('blur', function () {
                if (/^\d{1,2}:\d{2}$/.test(input.value)) {
                    var parts = input.value.split(':');
                    input.value = parts[0].padStart(2, '0') + ':' + parts[1];
                }
            });
        });

        // ---- Trạng thái "chưa lưu" ------------------------------------------
        var dirty = false;
        var submitting = false;
        var saveBtn = document.getElementById('stSaveBtn');
        var state = document.getElementById('stDirtyState');
        var stateText = document.getElementById('stDirtyText');

        function markDirty() {
            if (dirty) return;
            dirty = true;
            state.classList.add('is-dirty');
            stateText.textContent = 'Có thay đổi chưa lưu';
        }

        form.addEventListener('input', markDirty);
        form.addEventListener('change', markDirty);

        form.addEventListener('submit', function (event) {
            // Chan gui trung khi bam Luu nhieu lan / giu Ctrl+S.
            if (submitting) {
                event.preventDefault();
                return;
            }

            submitting = true;
            dirty = false;

            if (saveBtn) {
                saveBtn.disabled = true;
            }

            // Neu dieu huong that bai (mang rot), mo lai nut sau 15 giay.
            setTimeout(function () {
                submitting = false;
                if (saveBtn) saveBtn.disabled = false;
            }, 15000);
        });

        window.addEventListener('beforeunload', function (event) {
            if (!dirty) return;
            event.preventDefault();
            event.returnValue = '';
        });

        // ---- Ctrl/Cmd + S để lưu --------------------------------------------
        document.addEventListener('keydown', function (event) {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
                event.preventDefault();
                if (submitting) return;
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            }
        });

        // ---- Tìm nhanh trong nhóm đang mở -----------------------------------
        var filter = document.getElementById('stFilter');
        var empty = document.getElementById('stNoResult');

        if (filter) {
            filter.addEventListener('input', function () {
                var term = filter.value.trim().toLowerCase();
                var visible = 0;

                document.querySelectorAll('[data-st-section]').forEach(function (section) {
                    var shown = 0;

                    section.querySelectorAll('[data-st-field]').forEach(function (field) {
                        var haystack = (field.getAttribute('data-label') || '').toLowerCase();
                        var match = term === '' || haystack.indexOf(term) !== -1;
                        field.hidden = !match;
                        if (match) shown++;
                    });

                    section.hidden = shown === 0;
                    visible += shown;

                    var head = section.querySelector('.st-section__head');
                    if (head) head.hidden = shown === 0;
                });

                empty.hidden = visible !== 0;
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === '/' && !/^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName)) {
                    event.preventDefault();
                    filter.focus();
                }
            });
        }

        // ---- Xác nhận khôi phục mặc định ------------------------------------
        document.querySelectorAll('[data-confirm-reset]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                if (!window.confirm('Xoá mọi tuỳ chỉnh của nhóm này và quay về giá trị mặc định?')) {
                    event.preventDefault();
                }
            });
        });
    })();
</script>
@endpush
