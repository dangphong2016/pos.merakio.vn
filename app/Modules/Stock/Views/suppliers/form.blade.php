@extends('layouts.pos')

@section('title', $supplier->exists ? 'Sửa nhà cung cấp '.$supplier->name : 'Thêm nhà cung cấp')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}?v={{ filemtime(public_path('assets/css/stock.css')) }}">
@endpush

@php
    $isEdit = $supplier->exists;
    $receiptCount = $isEdit ? (int) ($supplier->receipts_count ?? $supplier->receipts()->count()) : 0;
@endphp

@section('content')
<div class="pos-page st-page">
    <a class="btn btn-ghost btn-sm align-self-start" href="{{ route('admin.stock.suppliers.index') }}">
        <i class="bi bi-arrow-left me-1"></i> Danh mục nhà cung cấp
    </a>

    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-truck"></i></span>
                {{ $isEdit ? 'Chỉnh sửa nhà cung cấp' : 'Thêm nhà cung cấp' }}
            </h1>
            <p class="pos-subtitle">
                @if ($isEdit)
                    {{ $supplier->name }} · {{ $supplier->code }} · {{ $receiptCount }} phiếu nhập kho
                @else
                    Nhà cung cấp đang bật sẽ xuất hiện trong ô chọn khi lập phiếu nhập kho.
                @endif
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-soft" href="{{ route('admin.stock.suppliers.index') }}">Hủy</a>
            <button class="btn btn-brand" type="submit" form="stSupplierForm">
                <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo nhà cung cấp' }}
            </button>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger st-flash" role="alert">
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

    <form id="stSupplierForm" method="POST"
          action="{{ $isEdit ? route('admin.stock.suppliers.update', $supplier) : route('admin.stock.suppliers.store') }}">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <section class="st-panel">
            <div class="st-panel__head">
                <div>
                    <h2 class="st-panel__title"><i class="bi bi-card-text"></i> Thông tin nhà cung cấp</h2>
                    <p class="st-panel__sub">Mã và tên dùng để tra cứu, đối chiếu khi nhập kho và xem báo cáo mua hàng.</p>
                </div>
            </div>

            <div class="st-form-grid st-form-grid--cols3">
                <div class="st-field">
                    <label for="stSupplierCode">Mã nhà cung cấp <span class="st-req">*</span></label>
                    <input id="stSupplierCode" type="text" name="code"
                           value="{{ old('code', $supplier->code) }}"
                           class="form-control @error('code') is-invalid @enderror"
                           maxlength="50" placeholder="VD: NCC001" autocomplete="off">
                    <div class="st-help">Để trống để hệ thống tự sinh mã.</div>
                    @error('code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>

                <div class="st-field">
                    <label for="stSupplierName">Tên nhà cung cấp <span class="st-req">*</span></label>
                    <input id="stSupplierName" type="text" name="name"
                           value="{{ old('name', $supplier->name) }}"
                           class="form-control @error('name') is-invalid @enderror"
                           maxlength="150" placeholder="VD: Công ty Trà & Sữa Minh Long" autocomplete="off">
                    @error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>

                <div class="st-field">
                    <label for="stSupplierContact">Người liên hệ</label>
                    <input id="stSupplierContact" type="text" name="contact_person"
                           value="{{ old('contact_person', $supplier->contact_person) }}"
                           class="form-control @error('contact_person') is-invalid @enderror"
                           maxlength="150" placeholder="VD: Chị Hoa — kinh doanh" autocomplete="off">
                    @error('contact_person')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>

                <div class="st-field">
                    <label for="stSupplierPhone">Số điện thoại</label>
                    <input id="stSupplierPhone" type="text" name="phone"
                           value="{{ old('phone', $supplier->phone) }}"
                           class="form-control @error('phone') is-invalid @enderror"
                           maxlength="30" placeholder="VD: 0909 123 456" autocomplete="off">
                    @error('phone')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>

                <div class="st-field">
                    <label for="stSupplierEmail">Email</label>
                    <input id="stSupplierEmail" type="email" name="email"
                           value="{{ old('email', $supplier->email) }}"
                           class="form-control @error('email') is-invalid @enderror"
                           maxlength="150" placeholder="VD: kinhdoanh@nhacungcap.vn" autocomplete="off">
                    @error('email')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>

                <div class="st-field">
                    <label for="stSupplierAddress">Địa chỉ</label>
                    <input id="stSupplierAddress" type="text" name="address"
                           value="{{ old('address', $supplier->address) }}"
                           class="form-control @error('address') is-invalid @enderror"
                           maxlength="255" placeholder="VD: 12 Nguyễn Trãi, Q.5, TP.HCM" autocomplete="off">
                    @error('address')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>

                <div class="st-field">
                    <label for="stSupplierNote">Ghi chú</label>
                    <input id="stSupplierNote" type="text" name="note"
                           value="{{ old('note', $supplier->note) }}"
                           class="form-control @error('note') is-invalid @enderror"
                           maxlength="255" placeholder="VD: Giao hàng thứ 2 & thứ 5 hằng tuần">
                    @error('note')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>

                <div class="st-field">
                    <label for="stSupplierActive">Trạng thái</label>
                    <div class="form-check form-switch pt-1">
                        <input type="hidden" name="is_active" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="stSupplierActive"
                               name="is_active" value="1" @checked(old('is_active', $supplier->is_active))>
                        <label class="form-check-label" for="stSupplierActive">
                            {{ old('is_active', $supplier->is_active) ? 'Đang hoạt động' : 'Tạm ngưng' }}
                        </label>
                    </div>
                    <div class="st-help">Tạm ngưng sẽ ẩn khỏi ô chọn khi lập phiếu nhập, dữ liệu cũ vẫn giữ nguyên.</div>
                </div>
            </div>
        </section>

        @if ($isEdit)
            <section class="st-panel">
                <div class="st-panel__head">
                    <div>
                        <h2 class="st-panel__title"><i class="bi bi-exclamation-triangle"></i> Vùng nguy hiểm</h2>
                        <p class="st-panel__sub">Xóa nhà cung cấp là thao tác vĩnh viễn và chỉ thực hiện được khi chưa có phiếu nhập kho.</p>
                    </div>
                </div>

                @if ($receiptCount > 0)
                    <div class="alert alert-warning mb-0">
                        <i class="bi bi-lock me-1"></i>
                        Nhà cung cấp đang gắn với <strong>{{ $receiptCount }}</strong> phiếu nhập kho nên không thể xóa.
                        Hãy chuyển sang trạng thái <strong>Tạm ngưng</strong> để giữ lịch sử kho.
                    </div>
                @else
                    <button type="button" class="btn btn-outline-danger btn-sm"
                            data-bs-toggle="modal" data-bs-target="#stSupplierFormDeleteModal">
                        <i class="bi bi-trash3 me-1"></i> Xóa nhà cung cấp
                    </button>
                @endif
            </section>
        @endif

        <div class="st-sticky-actions">
            <a class="btn btn-soft" href="{{ route('admin.stock.suppliers.index') }}">Hủy</a>
            <button class="btn btn-brand" type="submit">
                <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo nhà cung cấp' }}
            </button>
        </div>
    </form>
</div>

@if ($isEdit && $receiptCount === 0)
    <div class="modal fade" id="stSupplierFormDeleteModal" tabindex="-1" aria-labelledby="stSupplierFormDeleteTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-body text-center">
                    <div class="st-empty__icon"><i class="bi bi-trash3"></i></div>
                    <h2 class="h5 mt-1" id="stSupplierFormDeleteTitle">Xóa nhà cung cấp?</h2>
                    <p class="st-muted">Nhà cung cấp <strong>{{ $supplier->name }}</strong> sẽ bị xóa vĩnh viễn.</p>
                    <form method="POST" action="{{ route('admin.stock.suppliers.destroy', $supplier) }}">
                        @csrf @method('DELETE')
                        <div class="d-flex justify-content-center gap-2">
                            <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Hủy</button>
                            <button type="submit" class="btn btn-danger">
                                <i class="bi bi-trash3 me-1"></i> Xóa
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection
