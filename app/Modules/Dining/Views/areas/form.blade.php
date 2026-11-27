@extends('layouts.pos')

@section('title', $area->exists ? 'Sửa khu vực '.$area->name : 'Tạo khu vực')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/dining.css') }}?v={{ filemtime(public_path('assets/css/dining.css')) }}">
@endpush

@section('content')
@php
    $isEdit = $area->exists;
@endphp

<div class="pos-page dn-page dn-form-page">
    <a class="dn-back" href="{{ route('admin.dining.areas.index') }}">
        <i class="bi bi-arrow-left"></i> Danh sách khu vực
    </a>

    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-diagram-3"></i></span>
                {{ $isEdit ? 'Chỉnh sửa khu vực' : 'Tạo khu vực mới' }}
            </h1>
            <p class="pos-subtitle">
                Mã khu vực dùng để in kèm mã QR và tra cứu nhanh; không trùng với khu vực khác.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-soft" href="{{ route('admin.dining.areas.index') }}">Hủy</a>
            <button class="btn btn-brand" type="submit" form="dnAreaForm">
                <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo khu vực' }}
            </button>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger dn-flash" role="alert">
            <strong>Có {{ $errors->count() }} thông tin cần kiểm tra lại</strong>
            <ul class="mb-0 mt-1 ps-3">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form id="dnAreaForm" method="POST"
          action="{{ $isEdit ? route('admin.dining.areas.update', $area) : route('admin.dining.areas.store') }}">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <div class="dn-form-grid">
            <section class="dn-section">
                <header class="dn-section__head">
                    <span class="dn-section__step"><i class="bi bi-geo-alt"></i></span>
                    <div>
                        <h2>Thông tin khu vực</h2>
                        <p>Tên hiển thị trên sơ đồ bàn và menu QR của khách.</p>
                    </div>
                </header>

                <div class="dn-field-grid">
                    <div class="dn-field dn-field--grow">
                        <label class="dn-label" for="dnAreaName">Tên khu vực <span class="dn-req">*</span></label>
                        <input id="dnAreaName" type="text" name="name" value="{{ old('name', $area->name) }}"
                               class="form-control @error('name') is-invalid @enderror"
                               maxlength="100" placeholder="VD: Tầng trệt, Sân vườn…" autocomplete="off" autofocus>
                        @error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>

                    <div class="dn-field">
                        <label class="dn-label" for="dnAreaCode">Mã khu vực <span class="dn-req">*</span></label>
                        <input id="dnAreaCode" type="text" name="code" value="{{ old('code', $area->code) }}"
                               class="form-control dn-mono @error('code') is-invalid @enderror"
                               maxlength="50" placeholder="KV001" autocomplete="off"
                               style="text-transform:uppercase">
                        <div class="dn-help">Chữ in hoa, số, dấu chấm, gạch ngang.</div>
                        @error('code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>

                    <div class="dn-field">
                        <label class="dn-label" for="dnAreaSort">Thứ tự hiển thị</label>
                        <input id="dnAreaSort" type="number" name="sort_order" value="{{ old('sort_order', $area->sort_order) }}"
                               class="form-control @error('sort_order') is-invalid @enderror" min="0" max="9999" step="1">
                        <div class="dn-help">Số nhỏ hiện trước.</div>
                        @error('sort_order')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="dn-field">
                    <span class="dn-label">Trạng thái</span>
                    <label class="dn-switch">
                        <input type="hidden" name="status" value="inactive">
                        <input type="checkbox" name="status" value="active"
                               @checked(old('status', $area->status) === 'active')>
                        <span class="dn-switch__track"><span class="dn-switch__thumb"></span></span>
                        <span class="dn-switch__text">Đang sử dụng</span>
                    </label>
                    <div class="dn-help">Tắt để tạm ẩn cả khu vực khỏi sơ đồ bàn và menu QR.</div>
                </div>
            </section>

            <aside class="dn-aside">
                <div class="dn-note-card">
                    <h3><i class="bi bi-info-circle me-1"></i> Lưu ý</h3>
                    <ul>
                        <li>Khu vực còn bàn thì <strong>không thể xóa</strong>; hãy chuyển bàn sang khu khác trước.</li>
                        <li>Tạm ẩn khu vực sẽ chặn khách gọi món QR ở mọi bàn thuộc khu vực đó.</li>
                        <li>Đơn đang mở không bị ảnh hưởng khi đổi tên khu vực.</li>
                    </ul>
                </div>

                @if ($isEdit)
                    <div class="dn-danger">
                        <h3><i class="bi bi-exclamation-triangle me-1"></i> Vùng nguy hiểm</h3>
                        @if ($area->tables_count > 0)
                            <div class="dn-danger__note">
                                <i class="bi bi-lock me-1"></i>
                                Khu vực còn {{ $area->tables_count }} bàn nên không thể xóa.
                            </div>
                        @else
                            <p>Xóa khu vực này sẽ không thể hoàn tác.</p>
                            <form method="POST" action="{{ route('admin.dining.areas.destroy', $area) }}"
                                  onsubmit="return confirm('Xóa khu vực {{ $area->name }}?');">
                                @csrf @method('DELETE')
                                <button class="btn btn-outline-danger btn-sm" type="submit">
                                    <i class="bi bi-trash3 me-1"></i> Xóa khu vực
                                </button>
                            </form>
                        @endif
                    </div>
                @endif
            </aside>
        </div>

        <div class="dn-savebar">
            <span class="dn-savebar__hint"><i class="bi bi-info-circle"></i> Thay đổi có hiệu lực ngay trên sơ đồ bàn.</span>
            <div class="d-flex gap-2">
                <a class="btn btn-soft" href="{{ route('admin.dining.areas.index') }}">Hủy</a>
                <button class="btn btn-brand" type="submit">
                    <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo khu vực' }}
                </button>
            </div>
        </div>
    </form>
</div>
@endsection
