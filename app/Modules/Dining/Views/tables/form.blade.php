@extends('layouts.pos')

@section('title', $table->exists ? 'Sửa bàn '.$table->name : 'Thêm bàn')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/dining.css') }}?v={{ filemtime(public_path('assets/css/dining.css')) }}">
@endpush

@section('content')
@php
    $isEdit = $table->exists;
    $openOrder = $isEdit ? $table->openOrder : null;
    $ordersCount = $isEdit ? $table->orders()->count() : 0;
    $menuUrl = $isEdit && $table->qr_token ? $table->publicMenuUrl() : null;
@endphp

<div class="pos-page dn-page dn-form-page">
    <a class="dn-back" href="{{ route('admin.dining.tables.index') }}">
        <i class="bi bi-arrow-left"></i> Danh sách bàn
    </a>

    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-grid-3x3-gap"></i></span>
                {{ $isEdit ? 'Chỉnh sửa bàn' : 'Thêm bàn mới' }}
            </h1>
            <p class="pos-subtitle">
                @if ($isEdit)
                    {{ $table->name }} · {{ $table->area?->name ?? 'Chưa xếp khu vực' }} · {{ $table->capacity }} chỗ
                @else
                    Chọn khu vực, đặt mã bàn và sức chứa. Mã QR được tạo tự động sau khi lưu.
                @endif
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-soft" href="{{ route('admin.dining.tables.index') }}">Hủy</a>
            <button class="btn btn-brand" type="submit" form="dnTableForm">
                <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo bàn' }}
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

    @if ($openOrder)
        <div class="alert alert-warning dn-flash" role="alert">
            <i class="bi bi-info-circle me-1"></i>
            Bàn đang có đơn <a href="{{ route('order.edit', $openOrder) }}"><strong>{{ $openOrder->code }}</strong></a>.
            Trạng thái bàn được giữ ở “Đang có khách” và không thể tạm ẩn cho tới khi đơn kết thúc.
        </div>
    @endif

    <form id="dnTableForm" method="POST"
          action="{{ $isEdit ? route('admin.dining.tables.update', $table) : route('admin.dining.tables.store') }}">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <div class="dn-form-grid">
            <div>
                <section class="dn-section">
                    <header class="dn-section__head">
                        <span class="dn-section__step"><i class="bi bi-grid-3x3-gap"></i></span>
                        <div>
                            <h2>Thông tin bàn</h2>
                            <p>Tên và mã bàn hiển thị trên sơ đồ, hóa đơn và phiếu bếp.</p>
                        </div>
                    </header>

                    <div class="dn-field-grid">
                        <div class="dn-field dn-field--grow">
                            <label class="dn-label" for="dnTableName">Tên bàn <span class="dn-req">*</span></label>
                            <input id="dnTableName" type="text" name="name" value="{{ old('name', $table->name) }}"
                                   class="form-control @error('name') is-invalid @enderror"
                                   maxlength="100" placeholder="VD: Bàn 01, VIP 1…" autocomplete="off" autofocus>
                            @error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="dn-field">
                            <label class="dn-label" for="dnTableCode">Mã bàn <span class="dn-req">*</span></label>
                            <input id="dnTableCode" type="text" name="table_code" value="{{ old('table_code', $table->table_code) }}"
                                   class="form-control dn-mono @error('table_code') is-invalid @enderror"
                                   maxlength="30" placeholder="B01" autocomplete="off" style="text-transform:uppercase">
                            <div class="dn-help">Duy nhất, in trên phiếu bếp.</div>
                            @error('table_code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="dn-field-grid dn-field-grid--3">
                        <div class="dn-field">
                            <label class="dn-label" for="dnTableArea">Khu vực <span class="dn-req">*</span></label>
                            <select id="dnTableArea" name="area_id" class="form-select @error('area_id') is-invalid @enderror">
                                @foreach ($areas as $area)
                                    <option value="{{ $area->id }}"
                                            @selected((int) old('area_id', $table->area_id) === $area->id)>
                                        {{ $area->name }}{{ $area->status === 'inactive' ? ' (tạm ẩn)' : '' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('area_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="dn-field">
                            <label class="dn-label" for="dnTableCapacity">Sức chứa <span class="dn-req">*</span></label>
                            <input id="dnTableCapacity" type="number" name="capacity"
                                   value="{{ old('capacity', $table->capacity) }}"
                                   class="form-control @error('capacity') is-invalid @enderror" min="1" max="50" step="1">
                            <div class="dn-help">Số chỗ ngồi.</div>
                            @error('capacity')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="dn-field">
                            <label class="dn-label" for="dnTableSort">Thứ tự</label>
                            <input id="dnTableSort" type="number" name="sort_order"
                                   value="{{ old('sort_order', $table->sort_order) }}"
                                   class="form-control @error('sort_order') is-invalid @enderror" min="0" max="9999" step="1">
                            @error('sort_order')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="dn-field-grid dn-field-grid--2">
                        <div class="dn-field">
                            <label class="dn-label" for="dnTableStatus">Trạng thái hiển thị</label>
                            <select id="dnTableStatus" name="status"
                                    class="form-select @error('status') is-invalid @enderror" {{ $openOrder ? 'disabled' : '' }}>
                                <option value="available" @selected(old('status', $table->status) === 'available')>Bàn trống</option>
                                <option value="reserved" @selected(old('status', $table->status) === 'reserved')>Đặt trước</option>
                            </select>
                            @if ($openOrder)
                                <input type="hidden" name="status" value="{{ $table->status }}">
                                <div class="dn-help">Đang phục vụ — trạng thái do đơn hàng quyết định.</div>
                            @else
                                <div class="dn-help">“Đang có khách” tự bật khi mở đơn cho bàn.</div>
                            @endif
                            @error('status')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        <div class="dn-field">
                            <span class="dn-label">Bàn đang hoạt động</span>
                            <label class="dn-switch">
                                @unless ($openOrder)
                                    <input type="hidden" name="is_active" value="0">
                                @endunless
                                <input type="checkbox" name="is_active" value="1"
                                       @checked(old('is_active', $table->is_active ?? true))
                                       @disabled((bool) $openOrder)>
                                <span class="dn-switch__track"><span class="dn-switch__thumb"></span></span>
                                <span class="dn-switch__text">Hiện trên sơ đồ &amp; menu QR</span>
                            </label>
                            <div class="dn-help">Tắt để tạm ẩn bàn khi sửa chữa, không phục vụ.</div>
                            @error('is_active')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="dn-field">
                        <label class="dn-label" for="dnTableNotes">Ghi chú nội bộ</label>
                        <textarea id="dnTableNotes" name="notes" rows="2" maxlength="500"
                                  class="form-control @error('notes') is-invalid @enderror"
                                  placeholder="VD: gần cửa sổ, ổ điện hỏng…">{{ old('notes', $table->notes) }}</textarea>
                        @error('notes')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                </section>

                @if ($isEdit)
                    <section class="dn-section">
                        <header class="dn-section__head dn-section__head--split">
                            <div class="d-flex align-items-start gap-3">
                                <span class="dn-section__step"><i class="bi bi-qr-code"></i></span>
                                <div>
                                    <h2>Mã QR gọi món</h2>
                                    <p>Khách quét mã để mở menu của riêng bàn này.</p>
                                </div>
                            </div>
                            <a class="btn btn-soft btn-sm" href="{{ route('admin.dining.qr', ['area' => $table->area_id]) }}#table-{{ $table->id }}">
                                <i class="bi bi-printer me-1"></i> In mã QR
                            </a>
                        </header>

                        @if ($menuUrl)
                            <div class="dn-qrbox">
                                <div class="dn-qrbox__code" id="dnQrPreview" data-url="{{ $menuUrl }}"></div>
                                <div class="dn-qrbox__body">
                                    <div class="dn-qrbox__label">Liên kết gọi món của bàn</div>
                                    <div class="dn-qrbox__url">
                                        <code id="dnQrUrl">{{ $menuUrl }}</code>
                                        <button class="btn btn-ghost btn-sm" type="button" data-copy-target="dnQrUrl">
                                            <i class="bi bi-clipboard"></i> Sao chép
                                        </button>
                                        <a class="btn btn-ghost btn-sm" href="{{ $menuUrl }}" target="_blank" rel="noopener">
                                            <i class="bi bi-box-arrow-up-right"></i> Mở thử
                                        </a>
                                    </div>
                                    <p class="dn-qrbox__hint">
                                        In mã và dán lên bàn. Nếu mã bị lộ, bấm <strong>Tạo lại mã</strong> — mọi bản in cũ sẽ hết hiệu lực.
                                    </p>
                                    <form method="POST" action="{{ route('admin.dining.tables.qr', $table) }}"
                                          onsubmit="return confirm('Tạo lại mã QR cho bàn {{ $table->name }}? Mọi mã QR đã in trước đó sẽ không dùng được.');">
                                        @csrf
                                        <button class="btn btn-outline-danger btn-sm" type="submit">
                                            <i class="bi bi-arrow-repeat me-1"></i> Tạo lại mã
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @else
                            <div class="dn-qrbox__empty">
                                <i class="bi bi-qr-code"></i>
                                Mã QR sẽ được tạo tự động sau khi lưu bàn.
                            </div>
                        @endif
                    </section>
                @endif
            </div>

            <aside class="dn-aside">
                <div class="dn-note-card">
                    <h3><i class="bi bi-lightbulb me-1"></i> Gợi ý</h3>
                    <ul>
                        <li>Mã bàn nên ngắn (B01, B02) để phiếu bếp dễ đọc.</li>
                        <li>Bàn đang có đơn không thể đổi sang “Bàn trống” — hãy thanh toán trước.</li>
                        <li>Bàn đã có lịch sử đơn không thể xóa; dùng <strong>tạm ẩn</strong> để ngừng phục vụ.</li>
                        <li>QR gọi món dùng đúng bảng giá và tùy chọn như POS.</li>
                    </ul>
                </div>

                @if ($isEdit)
                    <div class="dn-danger">
                        <h3><i class="bi bi-exclamation-triangle me-1"></i> Vùng nguy hiểm</h3>
                        @if ($ordersCount > 0)
                            <div class="dn-danger__note">
                                <i class="bi bi-lock me-1"></i>
                                Bàn đã có {{ $ordersCount }} đơn trong lịch sử nên không thể xóa.
                            </div>
                        @elseif ($openOrder)
                            <div class="dn-danger__note">
                                <i class="bi bi-lock me-1"></i>
                                Bàn đang có đơn mở.
                            </div>
                        @else
                            <p>Xóa bàn sẽ không thể hoàn tác.</p>
                            <form method="POST" action="{{ route('admin.dining.tables.destroy', $table) }}"
                                  onsubmit="return confirm('Xóa bàn {{ $table->name }}?');">
                                @csrf @method('DELETE')
                                <button class="btn btn-outline-danger btn-sm" type="submit">
                                    <i class="bi bi-trash3 me-1"></i> Xóa bàn
                                </button>
                            </form>
                        @endif
                    </div>
                @endif
            </aside>
        </div>

        <div class="dn-savebar">
            <span class="dn-savebar__hint"><i class="bi bi-info-circle"></i> Sơ đồ bàn và menu QR cập nhật ngay sau khi lưu.</span>
            <div class="d-flex gap-2">
                <a class="btn btn-soft" href="{{ route('admin.dining.tables.index') }}">Hủy</a>
                <button class="btn btn-brand" type="submit">
                    <i class="bi bi-check2-circle me-1"></i> {{ $isEdit ? 'Lưu thay đổi' : 'Tạo bàn' }}
                </button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
@if ($isEdit && $menuUrl)
    <script src="{{ asset('assets/js/qrcode.js') }}?v={{ filemtime(public_path('assets/js/qrcode.js')) }}"></script>
@endif
<script>
    (function () {
        var preview = document.getElementById('dnQrPreview');
        if (preview && window.qrcode) {
            try {
                var qr = qrcode(0, 'M');
                qr.addData(preview.dataset.url);
                qr.make();
                preview.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2, alt: 'Mã QR gọi món' });
            } catch (e) {
                preview.textContent = 'Không tạo được mã QR trong trình duyệt này.';
            }
        }

        document.querySelectorAll('[data-copy-target]').forEach(function (button) {
            button.addEventListener('click', function () {
                var target = document.getElementById(button.dataset.copyTarget);
                if (!target) return;
                var text = target.textContent.trim();
                var done = function () {
                    var old = button.innerHTML;
                    button.innerHTML = '<i class="bi bi-check2"></i> Đã chép';
                    setTimeout(function () { button.innerHTML = old; }, 1600);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(done);
                } else {
                    var range = document.createRange();
                    range.selectNodeContents(target);
                    var sel = window.getSelection();
                    sel.removeAllRanges();
                    sel.addRange(range);
                    try { document.execCommand('copy'); done(); } catch (e) {}
                }
            });
        });
    })();
</script>
@endpush
