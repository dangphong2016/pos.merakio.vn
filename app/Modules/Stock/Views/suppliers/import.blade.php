@extends('layouts.pos')

@section('title', 'Nhập nhà cung cấp từ CSV')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}?v={{ filemtime(public_path('assets/css/stock.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/ingredient.css') }}?v={{ filemtime(public_path('assets/css/ingredient.css')) }}">
@endpush

@section('content')
<div class="pos-page ig-page st-page">
    <a class="ig-back" href="{{ route('admin.stock.suppliers.index') }}">
        <i class="bi bi-arrow-left"></i> Danh sách nhà cung cấp
    </a>

    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-filetype-csv"></i></span>
                Nhập nhà cung cấp từ CSV
            </h1>
            <p class="pos-subtitle">
                Nhập nhanh danh mục nhà cung cấp từ file CSV. Tải file mẫu để xem đúng cấu trúc cột,
                điền dữ liệu rồi tải lên — tối đa {{ number_format($maxRows, 0, ',', '.') }} dòng mỗi lần.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('admin.stock.suppliers.index') }}">
                <i class="bi bi-truck me-1"></i> Nhà cung cấp
            </a>
            <a class="btn btn-brand" href="{{ route('admin.stock.suppliers.import.template') }}">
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
                    <span>Thêm mới</span>
                </div>
                <div class="ig-import-count ig-import-count--update">
                    <b>{{ number_format($result['updated'] ?? 0, 0, ',', '.') }}</b>
                    <span>Cập nhật</span>
                </div>
                <div class="ig-import-count ig-import-count--skip">
                    <b>{{ number_format($result['skipped'] ?? 0, 0, ',', '.') }}</b>
                    <span>Dòng bỏ qua</span>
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
                        Sửa các dòng trên trong file CSV rồi tải lên lại. Các dòng hợp lệ đã được lưu.
                    </p>
                </div>
            @endif
        </section>
    @endif

    <div class="ig-import-grid">
        <section class="ig-panel">
            <h2 class="ig-import-title"><i class="bi bi-cloud-arrow-up me-1"></i> Tải file lên</h2>

            <form method="POST" action="{{ route('admin.stock.suppliers.import.store') }}" enctype="multipart/form-data">
                @csrf

                <label class="ig-upload" for="supplierCsv" data-upload-zone>
                    <span class="ig-upload__icon"><i class="bi bi-file-earmark-spreadsheet"></i></span>
                    <span class="ig-upload__body">
                        <strong data-upload-name>Chọn file CSV hoặc kéo thả vào đây</strong>
                        <small>Hỗ trợ .csv, .txt — tối đa 2 MB. Nên dùng file mẫu để đúng cấu trúc.</small>
                    </span>
                    <input class="ig-upload__input @error('file') is-invalid @enderror"
                           id="supplierCsv" type="file" name="file"
                           accept=".csv,.txt,text/csv,text/plain" required>
                </label>
                @error('file')
                    <div class="invalid-feedback d-block mb-3">{{ $message }}</div>
                @enderror

                <div class="ig-import-options">
                    <label class="form-check">
                        <input class="form-check-input" type="checkbox" name="update_existing" value="1"
                               @checked(old('update_existing', false))>
                        <span class="form-check-label">
                            Cập nhật nhà cung cấp đã có theo mã
                            <small>Chỉ cập nhật thông tin liên hệ, địa chỉ, ghi chú và trạng thái.</small>
                        </span>
                    </label>
                </div>

                <div class="ig-import-actions">
                    <button class="btn btn-brand" type="submit">
                        <i class="bi bi-upload me-1"></i> Nhập dữ liệu
                    </button>
                    <a class="btn btn-soft" href="{{ route('admin.stock.suppliers.import.template') }}">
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
                        <li>Mã và tên nhà cung cấp phải duy nhất; để trống mã sẽ tự sinh <code>NCC001</code>, <code>NCC002</code>…</li>
                        <li>Email phải đúng định dạng; các cột còn lại có thể để trống.</li>
                        <li>Dòng lỗi được bỏ qua và báo theo số dòng; dòng hợp lệ vẫn được lưu.</li>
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
                            <td><strong>Mã nhà cung cấp</strong></td>
                            <td><span class="ig-required">Không</span></td>
                            <td>Để trống sẽ tự sinh NCC001, NCC002… Mã không được trùng.</td>
                        </tr>
                        <tr>
                            <td><strong>Tên nhà cung cấp</strong></td>
                            <td><span class="ig-required is-on">Có</span></td>
                            <td>Tối đa 150 ký tự, không trùng với nhà cung cấp khác.</td>
                        </tr>
                        <tr>
                            <td><strong>Người liên hệ</strong></td>
                            <td><span class="ig-required">Không</span></td>
                            <td>Tối đa 150 ký tự.</td>
                        </tr>
                        <tr>
                            <td><strong>Điện thoại</strong></td>
                            <td><span class="ig-required">Không</span></td>
                            <td>Tối đa 30 ký tự.</td>
                        </tr>
                        <tr>
                            <td><strong>Email</strong></td>
                            <td><span class="ig-required">Không</span></td>
                            <td>Phải đúng định dạng email, tối đa 150 ký tự.</td>
                        </tr>
                        <tr>
                            <td><strong>Địa chỉ</strong></td>
                            <td><span class="ig-required">Không</span></td>
                            <td>Tối đa 255 ký tự.</td>
                        </tr>
                        <tr>
                            <td><strong>Ghi chú</strong></td>
                            <td><span class="ig-required">Không</span></td>
                            <td>Tối đa 255 ký tự.</td>
                        </tr>
                        <tr>
                            <td><strong>Trạng thái</strong></td>
                            <td><span class="ig-required">Không</span></td>
                            <td><code>Đang bật</code> hoặc <code>Tạm ngưng</code>. Mặc định Đang bật.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="ig-import-note">
                <div class="ig-import-note__icon"><i class="bi bi-lightbulb"></i></div>
                <div>
                    <strong>Quy trình 3 bước</strong>
                    <ol class="ig-hint-list ig-hint-list--ordered">
                        <li>Bấm <a href="{{ route('admin.stock.suppliers.import.template') }}">Tải file mẫu CSV</a>.</li>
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
        var input = document.getElementById('supplierCsv');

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
