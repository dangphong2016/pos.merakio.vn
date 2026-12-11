@extends('layouts.pos')

@section('title', 'Nhập phiếu nhập kho từ CSV')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}?v={{ filemtime(public_path('assets/css/stock.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/ingredient.css') }}?v={{ filemtime(public_path('assets/css/ingredient.css')) }}">
@endpush

@section('content')
<div class="pos-page ig-page st-page">
    <a class="ig-back" href="{{ route('admin.stock.receipts.index') }}">
        <i class="bi bi-arrow-left"></i> Danh sách phiếu nhập kho
    </a>

    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-filetype-csv"></i></span>
                Nhập phiếu nhập kho từ CSV
            </h1>
            <p class="pos-subtitle">
                Mỗi file CSV tạo đúng một phiếu nhập kho. Chọn kho, nhà cung cấp và ngày nhập,
                điền các dòng hàng hóa vào file mẫu rồi tải lên — tối đa {{ number_format($maxRows, 0, ',', '.') }} dòng mỗi lần.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('admin.stock.receipts.create') }}">
                <i class="bi bi-plus-lg me-1"></i> Lập phiếu thủ công
            </a>
            <a class="btn btn-brand" href="{{ route('admin.stock.receipts.import.template') }}">
                <i class="bi bi-download me-1"></i> Tải file mẫu CSV
            </a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show ig-flash" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show ig-flash" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger ig-flash" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ $errors->first() }}
        </div>
    @endif

    @if (is_array($result))
        <section class="ig-panel">
            <div class="ig-import-summary">
                <div class="ig-import-count ig-import-count--ok">
                    <b>{{ number_format($result['created'] ?? 0, 0, ',', '.') }}</b>
                    <span>Phiếu đã lập</span>
                </div>
                <div class="ig-import-count ig-import-count--update">
                    <b>{{ ! empty($result['receipt_code']) ? $result['receipt_code'] : '—' }}</b>
                    <span>Mã phiếu</span>
                </div>
                <div class="ig-import-count ig-import-count--skip">
                    <b>{{ number_format($result['skipped'] ?? 0, 0, ',', '.') }}</b>
                    <span>Dòng lỗi</span>
                </div>
                <div class="ig-import-count">
                    <b>{{ number_format($result['total'] ?? 0, 0, ',', '.') }}</b>
                    <span>Tổng dòng dữ liệu</span>
                </div>
            </div>

            @if (! empty($result['errors']))
                <div class="ig-import-errors">
                    <h2 class="ig-import-errors__title">
                        <i class="bi bi-list-check me-1"></i> Chi tiết dòng cần sửa
                    </h2>
                    <div class="table-responsive">
                        <table class="ig-table">
                            <thead>
                                <tr>
                                    <th style="width:90px">Dòng</th>
                                    <th>Lỗi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($result['errors'] as $error)
                                    <tr>
                                        <td><span class="ig-code">#{{ $error['line'] }}</span></td>
                                        <td>{{ $error['message'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if (($result['skipped'] ?? 0) > count($result['errors']))
                        <p class="ig-import-errors__more">
                            Chỉ hiển thị {{ count($result['errors']) }} lỗi đầu tiên trong tổng số
                            {{ $result['skipped'] }} dòng bị bỏ qua.
                        </p>
                    @endif
                    <p class="ig-import-errors__more">
                        Sửa các dòng trên trong file CSV rồi tải lên lại.
                        Phiếu nhập là chứng từ bất biến nên chưa dòng nào được lưu khi còn lỗi.
                    </p>
                </div>
            @endif
        </section>
    @endif

    <div class="ig-import-grid">
        <section class="ig-panel">
            <h2 class="ig-import-title"><i class="bi bi-cloud-arrow-up me-1"></i> Tải file lên</h2>

            @if ($warehouses->isEmpty())
                <div class="alert alert-warning" role="alert">
                    <i class="bi bi-exclamation-triangle me-2"></i>Chưa có kho đang hoạt động. Hãy tạo kho trước khi nhập phiếu từ CSV.
                </div>
            @endif

            <form method="POST" action="{{ route('admin.stock.receipts.import.store') }}" enctype="multipart/form-data">
                @csrf

                <div class="st-form-grid mb-3">
                    <div class="st-field">
                        <label for="stWarehouse">Kho nhập <span class="st-req">*</span></label>
                        <select id="stWarehouse" name="warehouse_id" class="form-select @error('warehouse_id') is-invalid @enderror" required>
                            @foreach ($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}" @selected((int) old('warehouse_id', $defaultWarehouse?->id) === $warehouse->id)>
                                    {{ $warehouse->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('warehouse_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>

                    <div class="st-field">
                        <label for="stSupplier">Nhà cung cấp</label>
                        <select id="stSupplier" name="supplier_id" class="form-select @error('supplier_id') is-invalid @enderror">
                            <option value="">— Không chọn —</option>
                            @foreach ($suppliers as $supplier)
                                <option value="{{ $supplier->id }}" @selected((int) old('supplier_id') === $supplier->id)>
                                    {{ $supplier->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('supplier_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>

                    <div class="st-field">
                        <label for="stReceiptDate">Ngày nhập <span class="st-req">*</span></label>
                        <input id="stReceiptDate" type="date" name="receipt_date" class="form-control @error('receipt_date') is-invalid @enderror"
                               value="{{ old('receipt_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
                        @error('receipt_date')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>

                    <div class="st-field">
                        <label for="stReceiptNote">Ghi chú phiếu</label>
                        <input id="stReceiptNote" type="text" name="note" class="form-control @error('note') is-invalid @enderror"
                               value="{{ old('note') }}" maxlength="255" placeholder="VD: Nhập từ hóa đơn NCC…">
                        @error('note')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                </div>

                <label class="ig-upload" for="receiptCsv" data-upload-zone>
                    <span class="ig-upload__icon"><i class="bi bi-file-earmark-spreadsheet"></i></span>
                    <span class="ig-upload__body">
                        <strong data-upload-name>Chọn file CSV hoặc kéo thả vào đây</strong>
                        <small>Hỗ trợ .csv, .txt — tối đa 2 MB. Nên dùng file mẫu để đúng cấu trúc.</small>
                    </span>
                    <input class="ig-upload__input @error('file') is-invalid @enderror"
                           id="receiptCsv" type="file" name="file"
                           accept=".csv,.txt,text/csv,text/plain" required>
                </label>
                @error('file')
                    <div class="invalid-feedback d-block mb-3">{{ $message }}</div>
                @enderror

                <div class="ig-import-actions">
                    <button class="btn btn-brand" type="submit" @disabled($warehouses->isEmpty())>
                        <i class="bi bi-upload me-1"></i> Nhập dữ liệu
                    </button>
                    <a class="btn btn-soft" href="{{ route('admin.stock.receipts.import.template') }}">
                        <i class="bi bi-download me-1"></i> Tải file mẫu
                    </a>
                </div>
            </form>

            <div class="ig-import-note">
                <div class="ig-import-note__icon"><i class="bi bi-info-circle"></i></div>
                <div>
                    <strong>Lưu ý định dạng</strong>
                    <ul class="ig-hint-list">
                        <li>Dấu phân cách cột là <code>;</code> (hoặc <code>,</code>), file lưu dạng UTF-8.</li>
                        <li>Số thập phân có thể dùng dấu phẩy (<code>25,5</code>) hoặc dấu chấm (<code>25.5</code>).</li>
                        <li>Đơn giá nhập tính theo đơn vị nhập (ví dụ nhập theo kg thì giá theo kg).</li>
                        <li>Dòng lỗi được báo theo số dòng; còn một dòng lỗi là phiếu chưa được lập.</li>
                    </ul>
                </div>
            </div>
        </section>

        <section class="ig-panel">
            <h2 class="ig-import-title"><i class="bi bi-table me-1"></i> Cấu trúc file CSV</h2>

            <div class="table-responsive">
                <table class="ig-table ig-import-table">
                    <thead>
                        <tr>
                            <th>Cột</th>
                            <th style="width:90px">Bắt buộc</th>
                            <th>Ghi chú</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><strong>Mã nguyên liệu/sản phẩm</strong></td>
                            <td><span class="ig-required">Không*</span></td>
                            <td>Ưu tiên nhận diện theo mã, ví dụ <code>NL001</code>. *Cần có mã hoặc tên.</td>
                        </tr>
                        <tr>
                            <td><strong>Tên nguyên liệu/sản phẩm</strong></td>
                            <td><span class="ig-required">Không*</span></td>
                            <td>Nhận diện theo tên khi để trống cột mã. *Cần có mã hoặc tên.</td>
                        </tr>
                        <tr>
                            <td><strong>Loại</strong></td>
                            <td><span class="ig-required">Không</span></td>
                            <td><code>Nguyên liệu</code> hoặc <code>Sản phẩm</code>. Để trống sẽ tự nhận diện theo mã.</td>
                        </tr>
                        <tr>
                            <td><strong>Đơn vị nhập</strong></td>
                            <td><span class="ig-required">Không</span></td>
                            <td>Để trống = đơn vị cơ sở. Chỉ dùng được đơn vị đã khai báo quy đổi cho nguyên liệu đó, ví dụ <code>kg</code>, <code>bao</code>.</td>
                        </tr>
                        <tr>
                            <td><strong>Số lượng nhập</strong></td>
                            <td><span class="ig-required is-on">Có</span></td>
                            <td>Số lớn hơn 0, tính theo đơn vị nhập. Hệ thống tự quy đổi về đơn vị cơ sở.</td>
                        </tr>
                        <tr>
                            <td><strong>Đơn giá nhập</strong></td>
                            <td><span class="ig-required">Không</span></td>
                            <td>Giá trên 1 đơn vị nhập. Mặc định 0.</td>
                        </tr>
                        <tr>
                            <td><strong>Ghi chú dòng</strong></td>
                            <td><span class="ig-required">Không</span></td>
                            <td>Lô, hạn dùng, chất lượng… Tối đa 255 ký tự.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="ig-import-note">
                <div class="ig-import-note__icon"><i class="bi bi-lightbulb"></i></div>
                <div>
                    <strong>Quy trình 3 bước</strong>
                    <ol class="ig-hint-list ig-hint-list--ordered">
                        <li>Bấm <a href="{{ route('admin.stock.receipts.import.template') }}">Tải file mẫu CSV</a>.</li>
                        <li>Mở bằng Excel, giữ nguyên dòng tiêu đề và điền dữ liệu.</li>
                        <li>Lưu lại dạng CSV UTF-8 rồi tải lên ở khung bên trái.</li>
                    </ol>
                </div>
            </div>
        </section>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        var zone = document.querySelector('[data-upload-zone]');
        var input = document.getElementById('receiptCsv');

        if (!zone || !input) return;

        var nameLabel = zone.querySelector('[data-upload-name]');
        var defaultText = nameLabel ? nameLabel.textContent : '';

        input.addEventListener('change', function () {
            if (!nameLabel) return;
            var file = input.files && input.files[0];
            nameLabel.textContent = file ? file.name : defaultText;
        });

        ['dragenter', 'dragover'].forEach(function (type) {
            zone.addEventListener(type, function (event) {
                event.preventDefault();
                zone.classList.add('is-drag');
            });
        });

        ['dragleave', 'drop'].forEach(function (type) {
            zone.addEventListener(type, function (event) {
                event.preventDefault();
                zone.classList.remove('is-drag');
            });
        });

        zone.addEventListener('drop', function (event) {
            var files = event.dataTransfer && event.dataTransfer.files;
            if (!files || !files.length) return;

            input.files = files;
            input.dispatchEvent(new Event('change'));
        });
    })();
</script>
@endpush
