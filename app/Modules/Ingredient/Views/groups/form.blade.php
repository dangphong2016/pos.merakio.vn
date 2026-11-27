@extends('layouts.pos')

@section('title', $group->exists ? 'Sửa nhóm nguyên liệu '.$group->name : 'Thêm nhóm nguyên liệu')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/ingredient.css') }}?v={{ filemtime(public_path('assets/css/ingredient.css')) }}">
@endpush

@php
    $isEdit = $group->exists;
@endphp

@section('content')
<div class="pos-page ig-page">
    <a class="ig-back" href="{{ route('admin.ingredients.groups.index') }}">
        <i class="bi bi-arrow-left"></i> Danh sách nhóm nguyên liệu
    </a>

    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-collection"></i></span>
                {{ $isEdit ? 'Chỉnh sửa nhóm nguyên liệu' : 'Thêm nhóm nguyên liệu' }}
            </h1>
            <p class="pos-subtitle">
                @if ($isEdit)
                    {{ $group->name }} · {{ $group->code }} · {{ $group->ingredients_count ?? $group->ingredients()->count() }} nguyên liệu
                @else
                    Nhóm giúp lọc nguyên liệu nhanh khi quản lý kho và xây dựng công thức.
                @endif
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-soft" href="{{ route('admin.ingredients.groups.index') }}">Hủy</a>
            <button class="btn btn-brand" type="submit" form="igGroupForm">
                <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo nhóm' }}
            </button>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger ig-flash" role="alert">
            <div class="d-flex align-items-start gap-2">
                <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                <div>
                    <strong>Có {{ $errors->count() }} thông tin cần kiểm tra lại</strong>
                    <ul class="mb-0 mt-1 ps-3">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    <form id="igGroupForm" method="POST"
          action="{{ $isEdit ? route('admin.ingredients.groups.update', $group) : route('admin.ingredients.groups.store') }}">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <div class="ig-form-grid">
            <div class="ig-form-main">
                <section class="ig-section">
                    <header class="ig-section__head">
                        <span class="ig-section__step"><i class="bi bi-tag"></i></span>
                        <div>
                            <h2 class="ig-section__title">Thông tin nhóm</h2>
                            <p class="ig-section__sub">Tên nhóm hiển thị trong bộ lọc nguyên liệu và báo cáo kho.</p>
                        </div>
                    </header>

                    <div class="ig-field-grid">
                        <div class="ig-field">
                            <label class="ig-label" for="igGroupCode">Mã nhóm <span class="ig-req">*</span></label>
                            <input id="igGroupCode" type="text" name="code"
                                   value="{{ old('code', $group->code) }}"
                                   class="form-control @error('code') is-invalid @enderror"
                                   maxlength="50" placeholder="VD: NLG001" autocomplete="off">
                            <div class="ig-help">Để trống để hệ thống tự sinh mã.</div>
                            @error('code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="ig-field">
                            <label class="ig-label" for="igGroupName">Tên nhóm <span class="ig-req">*</span></label>
                            <input id="igGroupName" type="text" name="name"
                                   value="{{ old('name', $group->name) }}"
                                   class="form-control @error('name') is-invalid @enderror"
                                   maxlength="150" placeholder="VD: Trà, Sữa, Đường…" autocomplete="off">
                            @error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="ig-field">
                        <label class="ig-label" for="igGroupDesc">Mô tả</label>
                        <input id="igGroupDesc" type="text" name="description"
                               value="{{ old('description', $group->description) }}"
                               class="form-control @error('description') is-invalid @enderror"
                               maxlength="255" placeholder="VD: Trà đen, trà xanh, trà oolong…">
                        @error('description')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>

                    <div class="ig-field-grid">
                        <div class="ig-field">
                            <label class="ig-label" for="igGroupSort">Thứ tự hiển thị</label>
                            <input id="igGroupSort" type="number" name="sort_order"
                                   value="{{ old('sort_order', $group->sort_order) }}"
                                   class="form-control @error('sort_order') is-invalid @enderror"
                                   min="0" max="9999" step="1">
                            <div class="ig-help">Số nhỏ hiện trước.</div>
                            @error('sort_order')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="ig-field">
                            <span class="ig-label">Trạng thái</span>
                            <label class="ig-switch">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" name="is_active" value="1"
                                       @checked(old('is_active', $group->is_active))>
                                <span class="ig-switch__track"><span class="ig-switch__thumb"></span></span>
                                <span class="ig-switch__text">
                                    {{ old('is_active', $group->is_active) ? 'Đang hoạt động' : 'Tạm ẩn' }}
                                </span>
                            </label>
                            <div class="ig-help">Nhóm tạm ẩn vẫn giữ nguyên liệu bên trong.</div>
                        </div>
                    </div>
                </section>
            </div>

            <aside class="ig-form-aside">
                <div class="ig-tips">
                    <h3><i class="bi bi-lightbulb me-1"></i> Gợi ý</h3>
                    <ul>
                        <li>Đặt tên ngắn, dễ lọc: <strong>Trà</strong>, <strong>Sữa</strong>, <strong>Đường</strong>, <strong>Topping</strong>.</li>
                        <li>Nhóm còn nguyên liệu <strong>không xóa được</strong> — hãy chuyển nguyên liệu sang nhóm khác trước.</li>
                        <li>Dùng <strong>thứ tự hiển thị</strong> để nhóm quan trọng lên đầu danh sách.</li>
                    </ul>
                </div>

                @if ($isEdit)
                    <div class="ig-danger">
                        <h3><i class="bi bi-exclamation-triangle me-1"></i> Vùng nguy hiểm</h3>
                        <p>Xóa nhóm là thao tác vĩnh viễn và chỉ thực hiện được khi nhóm rỗng.</p>

                        @if (($group->ingredients_count ?? $group->ingredients()->count()) > 0)
                            <div class="ig-danger__note">
                                <i class="bi bi-lock me-1"></i>
                                Nhóm đang chứa {{ $group->ingredients_count ?? $group->ingredients()->count() }} nguyên liệu nên không thể xóa.
                            </div>
                        @else
                            <button type="button" class="btn btn-outline-danger btn-sm"
                                    data-bs-toggle="modal" data-bs-target="#igGroupFormDeleteModal">
                                <i class="bi bi-trash3 me-1"></i> Xóa nhóm
                            </button>
                        @endif
                    </div>
                @endif
            </aside>
        </div>

        <div class="ig-save-bar">
            <div class="ig-save-bar__info">
                <i class="bi bi-info-circle"></i>
                <span>Nhóm đang hoạt động sẽ xuất hiện trong bộ lọc nguyên liệu ngay khi lưu.</span>
            </div>
            <div class="d-flex gap-2">
                <a class="btn btn-soft" href="{{ route('admin.ingredients.groups.index') }}">Hủy</a>
                <button class="btn btn-brand" type="submit">
                    <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo nhóm' }}
                </button>
            </div>
        </div>
    </form>
</div>

@if ($isEdit && ($group->ingredients_count ?? $group->ingredients()->count()) === 0)
    <div class="modal fade" id="igGroupFormDeleteModal" tabindex="-1" aria-labelledby="igGroupFormDeleteTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content ig-modal">
                <div class="modal-body">
                    <div class="ig-confirm__icon"><i class="bi bi-trash3"></i></div>
                    <h2 class="ig-confirm__title" id="igGroupFormDeleteTitle">Xóa nhóm nguyên liệu?</h2>
                    <p class="ig-confirm__text">
                        Nhóm <strong>{{ $group->name }}</strong> sẽ bị xóa vĩnh viễn.
                    </p>
                    <form method="POST" action="{{ route('admin.ingredients.groups.destroy', $group) }}">
                        @csrf @method('DELETE')
                        <div class="ig-confirm__actions">
                            <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                            <button type="submit" class="btn btn-danger">
                                <i class="bi bi-trash3 me-1"></i> Xóa nhóm
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection
