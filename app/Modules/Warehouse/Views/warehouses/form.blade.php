@extends('layouts.pos')

@section('title', $warehouse->exists ? 'Sửa kho '.$warehouse->name : 'Thêm kho')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/ingredient.css') }}?v={{ filemtime(public_path('assets/css/ingredient.css')) }}">
@endpush

@php
    $isEdit = $warehouse->exists;
    $usage = ($warehouse->receipts_count ?? 0) + ($warehouse->issues_count ?? 0) + ($warehouse->movements_count ?? 0);
@endphp

@section('content')
<div class="pos-page ig-page">
    <a class="ig-back" href="{{ route('admin.warehouses.index') }}">
        <i class="bi bi-arrow-left"></i> Danh sách kho
    </a>

    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-building"></i></span>
                {{ $isEdit ? 'Chỉnh sửa kho' : 'Thêm kho mới' }}
            </h1>
            <p class="pos-subtitle">
                @if ($isEdit)
                    {{ $warehouse->code }} · {{ $warehouse->name }} · {{ $usage }} dòng phát sinh phiếu/biến động
                @else
                    Kho chứa nguyên liệu và sản phẩm, dùng để phân tách tồn kho theo địa điểm.
                @endif
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-soft" href="{{ route('admin.warehouses.index') }}">Hủy</a>
            <button class="btn btn-brand" type="submit" form="whWarehouseForm">
                <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo kho' }}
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

    <form id="whWarehouseForm" method="POST"
          action="{{ $isEdit ? route('admin.warehouses.update', $warehouse) : route('admin.warehouses.store') }}">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <div class="ig-form-grid">
            <div class="ig-form-main">
                <section class="ig-section">
                    <header class="ig-section__head">
                        <span class="ig-section__step"><i class="bi bi-building"></i></span>
                        <div>
                            <h2 class="ig-section__title">Thông tin kho</h2>
                            <p class="ig-section__sub">Mã kho là duy nhất. Để trống mã khi tạo, hệ thống tự sinh KHO001, KHO002…</p>
                        </div>
                    </header>

                    <div class="ig-field-grid">
                        <div class="ig-field">
                            <label class="ig-label" for="whWarehouseName">Tên kho <span class="ig-req">*</span></label>
                            <input id="whWarehouseName" type="text" name="name"
                                   value="{{ old('name', $warehouse->name) }}"
                                   class="form-control @error('name') is-invalid @enderror"
                                   maxlength="150" placeholder="VD: Kho tổng" autocomplete="off">
                            @error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="ig-field">
                            <label class="ig-label" for="whWarehouseCode">Mã kho</label>
                            <input id="whWarehouseCode" type="text" name="code"
                                   value="{{ old('code', $warehouse->code) }}"
                                   class="form-control @error('code') is-invalid @enderror"
                                   maxlength="50" placeholder="Để trống để tự sinh" autocomplete="off">
                            <div class="ig-help">Chữ hoa, không dấu. Ví dụ: KHO_TON, KHO_CN1.</div>
                            @error('code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="ig-field">
                        <label class="ig-label" for="whWarehouseAddress">Địa chỉ</label>
                        <input id="whWarehouseAddress" type="text" name="address"
                               value="{{ old('address', $warehouse->address) }}"
                               class="form-control @error('address') is-invalid @enderror"
                               maxlength="255" placeholder="Số nhà, đường, phường/xã, tỉnh/thành" autocomplete="off">
                        @error('address')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>

                    <div class="ig-field">
                        <label class="ig-label" for="whWarehouseNote">Ghi chú</label>
                        <textarea id="whWarehouseNote" name="note" rows="3"
                                  class="form-control @error('note') is-invalid @enderror"
                                  maxlength="255" placeholder="Thông tin thêm về kho (tùy chọn)">{{ old('note', $warehouse->note) }}</textarea>
                        @error('note')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>

                    <div class="ig-field">
                        <label class="ig-label" for="whWarehouseActive">Trạng thái</label>
                        <select id="whWarehouseActive" name="is_active" class="form-select">
                            <option value="1" @selected((string) old('is_active', $warehouse->is_active ? '1' : '0') === '1')>Đang dùng — hiện trong phiếu nhập/xuất</option>
                            <option value="0" @selected((string) old('is_active', $warehouse->is_active ? '1' : '0') === '0')>Tạm ẩn — không chọn được ở phiếu mới</option>
                        </select>
                    </div>
                </section>
            </div>

            <aside class="ig-form-aside">
                <div class="ig-tips">
                    <h3><i class="bi bi-lightbulb me-1"></i> Gợi ý</h3>
                    <ul>
                        <li>Kho đầu tiên đang dùng sẽ là <strong>kho mặc định</strong> cho phiếu nhập/xuất mới.</li>
                        <li>Kho đã có phiếu nhập/xuất không xóa được — hãy <strong>tạm ẩn</strong> để giữ lịch sử.</li>
                        <li>Đổi tên kho không ảnh hưởng tồn kho đã ghi theo <code>warehouse_id</code>.</li>
                        <li>Chỉ quản trị viên (role=admin) thấy và sửa danh mục kho.</li>
                    </ul>
                </div>
            </aside>
        </div>

        <div class="ig-save-bar">
            <div class="ig-save-bar__info">
                <i class="bi bi-info-circle"></i>
                <span>Thay đổi có hiệu lực ngay với các phiếu nhập/xuất kho tiếp theo.</span>
            </div>
            <div class="d-flex gap-2">
                <a class="btn btn-soft" href="{{ route('admin.warehouses.index') }}">Hủy</a>
                <button class="btn btn-brand" type="submit">
                    <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo kho' }}
                </button>
            </div>
        </div>
    </form>
</div>
@endsection
