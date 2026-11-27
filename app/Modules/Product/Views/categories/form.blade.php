@extends('layouts.pos')

@section('title', $category->exists ? 'Sửa danh mục '.$category->name : 'Thêm danh mục món')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/product.css') }}?v={{ filemtime(public_path('assets/css/product.css')) }}">
@endpush

@php
    $isEdit = $category->exists;
@endphp

@section('content')
<div class="pos-page pd-page">
    <a class="pd-back" href="{{ route('admin.products.categories.index') }}">
        <i class="bi bi-arrow-left"></i> Danh mục món
    </a>

    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-collection"></i></span>
                {{ $isEdit ? 'Chỉnh sửa danh mục' : 'Thêm danh mục món' }}
            </h1>
            <p class="pos-subtitle">
                @if ($isEdit)
                    {{ $category->name }} · {{ $category->code }} · {{ $category->products_count ?? $category->products()->count() }} sản phẩm
                @else
                    Danh mục giúp nhóm món trên menu POS và menu QR gọi món.
                @endif
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-soft" href="{{ route('admin.products.categories.index') }}">Hủy</a>
            <button class="btn btn-brand" type="submit" form="pdCategoryForm">
                <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo danh mục' }}
            </button>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger pd-flash" role="alert">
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

    <form id="pdCategoryForm" method="POST"
          action="{{ $isEdit ? route('admin.products.categories.update', $category) : route('admin.products.categories.store') }}">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <div class="pd-form-grid">
            <div class="pd-form-main">
                <section class="pd-section">
                    <header class="pd-section__head">
                        <span class="pd-section__step"><i class="bi bi-collection"></i></span>
                        <div>
                            <h2 class="pd-section__title">Thông tin danh mục</h2>
                            <p class="pd-section__sub">Tên danh mục hiển thị trực tiếp trên menu bán hàng.</p>
                        </div>
                    </header>

                    <div class="pd-field-grid">
                        <div class="pd-field">
                            <label class="pd-label" for="pdCatCode">Mã danh mục <span class="pd-req">*</span></label>
                            <input id="pdCatCode" type="text" name="code"
                                   value="{{ old('code', $category->code) }}"
                                   class="form-control @error('code') is-invalid @enderror"
                                   maxlength="50" placeholder="VD: CAT013" autocomplete="off">
                            <div class="pd-help">Để trống để hệ thống tự sinh mã.</div>
                            @error('code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="pd-field">
                            <label class="pd-label" for="pdCatName">Tên danh mục <span class="pd-req">*</span></label>
                            <input id="pdCatName" type="text" name="name"
                                   value="{{ old('name', $category->name) }}"
                                   class="form-control @error('name') is-invalid @enderror"
                                   maxlength="150" placeholder="VD: Trà sữa" autocomplete="off">
                            @error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="pd-field">
                        <label class="pd-label" for="pdCatDesc">Mô tả</label>
                        <input id="pdCatDesc" type="text" name="description"
                               value="{{ old('description', $category->description) }}"
                               class="form-control @error('description') is-invalid @enderror"
                               maxlength="255" placeholder="Mô tả ngắn (tuỳ chọn)…">
                        @error('description')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>

                    <div class="pd-field-grid">
                        <div class="pd-field">
                            <label class="pd-label" for="pdCatSort">Thứ tự hiển thị</label>
                            <input id="pdCatSort" type="number" name="sort_order"
                                   value="{{ old('sort_order', $category->sort_order) }}"
                                   class="form-control @error('sort_order') is-invalid @enderror"
                                   min="0" max="9999" step="1">
                            <div class="pd-help">Số nhỏ hiển thị trước trên menu.</div>
                            @error('sort_order')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="pd-field">
                            <span class="pd-label">Trạng thái</span>
                            <label class="pd-switch">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" name="is_active" value="1"
                                       @checked(old('is_active', $category->is_active))>
                                <span class="pd-switch__track"><span class="pd-switch__thumb"></span></span>
                                <span class="pd-switch__text">Đang hoạt động</span>
                            </label>
                            <div class="pd-help">Danh mục tạm ẩn không hiện trên menu QR.</div>
                        </div>
                    </div>
                </section>
            </div>

            <aside class="pd-form-aside">
                <div class="pd-tips">
                    <h3><i class="bi bi-lightbulb me-1"></i> Gợi ý</h3>
                    <ul>
                        <li>Tên danh mục nên ngắn gọn, dễ chọn: Trà sữa, Cà phê, Đá xay, Topping…</li>
                        <li>Thứ tự nhỏ hơn sẽ hiển thị trước trong menu.</li>
                        <li>Không thể xóa danh mục khi vẫn còn sản phẩm — chuyển sản phẩm sang danh mục khác trước.</li>
                    </ul>
                </div>
            </aside>
        </div>

        <div class="pd-save-bar">
            <div class="pd-save-bar__info">
                <i class="bi bi-info-circle"></i>
                <span>Danh mục đang hoạt động sẽ hiện trên menu ngay khi lưu.</span>
            </div>
            <div class="d-flex gap-2">
                <a class="btn btn-soft" href="{{ route('admin.products.categories.index') }}">Hủy</a>
                <button class="btn btn-brand" type="submit">
                    <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo danh mục' }}
                </button>
            </div>
        </div>
    </form>
</div>
@endsection
