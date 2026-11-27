@extends('layouts.pos')

@section('title', $unit->exists ? 'Sửa đơn vị '.$unit->name : 'Thêm đơn vị tính')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/ingredient.css') }}?v={{ filemtime(public_path('assets/css/ingredient.css')) }}">
@endpush

@php
    $isEdit = $unit->exists;
@endphp

@section('content')
<div class="pos-page ig-page">
    <a class="ig-back" href="{{ route('admin.ingredients.units.index') }}">
        <i class="bi bi-arrow-left"></i> Danh sách đơn vị tính
    </a>

    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-rulers"></i></span>
                {{ $isEdit ? 'Chỉnh sửa đơn vị tính' : 'Thêm đơn vị tính' }}
            </h1>
            <p class="pos-subtitle">
                @if ($isEdit)
                    {{ $unit->display_name }} · {{ $unit->ingredients_count ?? $unit->ingredients()->count() }} nguyên liệu dùng làm đơn vị cơ sở
                @else
                    Đơn vị dùng chung cho mọi nguyên liệu, ví dụ gram (g), kilogram (kg), bao, thùng.
                @endif
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-soft" href="{{ route('admin.ingredients.units.index') }}">Hủy</a>
            <button class="btn btn-brand" type="submit" form="igUnitForm">
                <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo đơn vị' }}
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

    <form id="igUnitForm" method="POST"
          action="{{ $isEdit ? route('admin.ingredients.units.update', $unit) : route('admin.ingredients.units.store') }}">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <div class="ig-form-grid">
            <div class="ig-form-main">
                <section class="ig-section">
                    <header class="ig-section__head">
                        <span class="ig-section__step"><i class="bi bi-rulers"></i></span>
                        <div>
                            <h2 class="ig-section__title">Thông tin đơn vị</h2>
                            <p class="ig-section__sub">Ký hiệu là duy nhất trong cùng một nhóm đo.</p>
                        </div>
                    </header>

                    <div class="ig-field-grid">
                        <div class="ig-field">
                            <label class="ig-label" for="igUnitName">Tên đơn vị <span class="ig-req">*</span></label>
                            <input id="igUnitName" type="text" name="name"
                                   value="{{ old('name', $unit->name) }}"
                                   class="form-control @error('name') is-invalid @enderror"
                                   maxlength="100" placeholder="VD: Kilogram" autocomplete="off">
                            @error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="ig-field">
                            <label class="ig-label" for="igUnitSymbol">Ký hiệu <span class="ig-req">*</span></label>
                            <input id="igUnitSymbol" type="text" name="symbol"
                                   value="{{ old('symbol', $unit->symbol) }}"
                                   class="form-control @error('symbol') is-invalid @enderror"
                                   maxlength="20" placeholder="VD: kg" autocomplete="off">
                            @error('symbol')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="ig-field">
                        <label class="ig-label" for="igUnitType">Nhóm đo <span class="ig-req">*</span></label>
                        <select id="igUnitType" name="type"
                                class="form-select @error('type') is-invalid @enderror">
                            @foreach ($types as $typeKey => $typeLabel)
                                <option value="{{ $typeKey }}" @selected(old('type', $unit->type) === $typeKey)>{{ $typeLabel }}</option>
                            @endforeach
                        </select>
                        <div class="ig-help">Dùng để gom nhóm khi chọn đơn vị và tránh trùng ký hiệu giữa các nhóm đo.</div>
                        @error('type')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                </section>
            </div>

            <aside class="ig-form-aside">
                <div class="ig-tips">
                    <h3><i class="bi bi-lightbulb me-1"></i> Gợi ý</h3>
                    <ul>
                        <li><strong>Đơn vị cơ sở</strong> nên là đơn vị nhỏ nhất: gram, ml.</li>
                        <li>Đơn vị đóng gói (bao, thùng, hộp) khai báo trong từng nguyên liệu ở mục quy đổi.</li>
                        <li>Ký hiệu chỉ cần duy nhất trong cùng nhóm đo — <strong>g</strong> và <strong>g</strong> khác nhóm đo vẫn hợp lệ.</li>
                        <li>Đơn vị đã dùng không xóa được, hãy để nguyên và ngừng sử dụng.</li>
                    </ul>
                </div>
            </aside>
        </div>

        <div class="ig-save-bar">
            <div class="ig-save-bar__info">
                <i class="bi bi-info-circle"></i>
                <span>Đơn vị dùng chung cho toàn bộ nguyên liệu và phiếu kho.</span>
            </div>
            <div class="d-flex gap-2">
                <a class="btn btn-soft" href="{{ route('admin.ingredients.units.index') }}">Hủy</a>
                <button class="btn btn-brand" type="submit">
                    <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo đơn vị' }}
                </button>
            </div>
        </div>
    </form>
</div>
@endsection
