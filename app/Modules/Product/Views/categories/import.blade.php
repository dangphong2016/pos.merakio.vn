@extends('layouts.pos')

@section('title', 'Nhập danh mục món từ CSV')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/product.css') }}?v={{ filemtime(public_path('assets/css/product.css')) }}">
@endpush

@section('content')
<div class="pos-page pd-page">
    <a class="pd-back" href="{{ route('admin.products.categories.index') }}">
        <i class="bi bi-arrow-left"></i> Danh sách danh mục món
    </a>

    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-filetype-csv"></i></span>
                Nhập danh mục món từ CSV
            </h1>
            <p class="pos-subtitle">
                Nhập nhanh danh mục món từ file CSV. Tải file mẫu để xem đúng cấu trúc cột,
                điền dữ liệu rồi tải lên — tối đa {{ number_format($maxRows, 0, ',', '.') }} dòng mỗi lần.
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a class="btn btn-soft" href="{{ route('admin.products.categories.index') }}">
                <i class="bi bi-collection me-1"></i> Danh mục món
            </a>
            <a class="btn btn-brand" href="{{ route('admin.products.categories.import.template') }}">
                <i class="bi bi-download me-1"></i> Tải file mẫu CSV
            </a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show pd-flash" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show pd-flash" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger pd-flash" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ $errors->first() }}
        </div>
    @endif

    @if (is_array($result))
        <section class="pd-panel">
            <div class="pd-import-summary">
                <div class="pd-import-count pd-import-count--ok">
                    <b>{{ number_format($result['created'] ?? 0, 0, ',', '.') }}</b>
                    <span>Thêm mới</span>
                </div>
                <div class="pd-import-count pd-import-count--update">
                    <b>{{ number_format($result['updated'] ?? 0, 0, ',', '.') }}</b>
                    <span>Cập nhật</span>
                </div>
                <div class="pd-import-count pd-import-count--skip">
                    <b>{{ number_format($result['skipped'] ?? 0, 0, ',', '.') }}</b>
                    <span>Dòng bỏ qua</span>
                </div>
                <div class="pd-import-count">
                    <b>{{ number_format($result['total'] ?? 0, 0, ',', '.') }}</b>
                    <span>Tổng dòng dữ liệu</span>
                </div>
            </div>

            @if (! empty($result['errors']))
                <div class="pd-import-errors">
                    <h2 class="pd-import-errors__title">
                        <i class="bi bi-list-check me-1"></i> Chi tiết dòng cần sửa
                    </h2>
                    <div class="table-responsive">
                        <table class="pd-table pd-import-table">
                            <thead>
                                <tr>
                                    <th style="width:90px">Dòng</th>
                                    <th>Lỗi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($result['errors'] as $error)
                                    <tr>
                                        <td><span class="pd-code">#{{ $error['line'] }}</span></td>
                                        <td>{{ $error['message'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if (($result['skipped'] ?? 0) > count($result['errors']))
                        <p class="pd-import-errors__more">
                            Chỉ hiển thị {{ count($result['errors']) }} lỗi đầu tiên trong tổng số
                            {{ $result['skipped'] }} dòng bị bỏ qua.
                        </p>
                    @endif
                    <p class="pd-import-errors__more">
                        Sửa các dòng trên trong file CSV rồi tải lên lại. Các dòng hợp lệ đã được lưu.
                    </p>
                </div>
            @endif
        </section>
    @endif

    <div class="pd-import-grid">
        <section class="pd-panel">
            <h2 class="pd-import-title"><i class="bi bi-cloud-arrow-up me-1"></i> Tải file lên</h2>

            <form method="POST" action="{{ route('admin.products.categories.import.store') }}" enctype="multipart/form-data">
                @csrf

                <label class="pd-upload" for="categoryCsv" data-upload-zone>
                    <span class="pd-upload__icon"><i class="bi bi-file-earmark-spreadsheet"></i></span>
                    <span class="pd-upload__body">
                        <strong data-upload-name>Chọn file CSV hoặc kéo thả vào đây</strong>
                        <small>Hỗ trợ .csv, .txt — tối đa 2 MB. Nên dùng file mẫu để đúng cấu trúc.</small>
                    </span>
                    <input class="pd-upload__input @error('file') is-invalid @enderror"
                           id="categoryCsv" type="file" name="file"
                           accept=".csv,.txt,text/csv,text/plain" required>
                </label>
                @error('file')
                    <div class="invalid-feedback d-block mb-3">{{ $message }}</div>
                @enderror

                <div class="pd-import-options">
                    <label class="form-check">
                        <input class="form-check-input" type="checkbox" name="update_existing" value="1"
                               @checked(old('update_existing', false))>
                        <span class="form-check-label">
                            Cập nhật danh mục đã có theo mã
                            <small>Chỉ cập nhật tên, mô tả, thứ tự và trạng thái.</small>
                        </span>
                    </label>
                </div>

                <div class="pd-import-actions">
                    <button class="btn btn-brand" type="submit">
                        <i class="bi bi-upload me-1"></i> Nhập dữ liệu
                    </button>
                    <a class="btn btn-soft" href="{{ route('admin.products.categories.import.template') }}">
                        <i class="bi bi-download me-1"></i> Tải file mẫu
                    </a>
                </div>
            </form>

            <div class="pd-import-note">
                <div class="pd-import-note__icon"><i class="bi bi-info-circle"></i></div>
                <div>
                    <strong>Lưu ý định dạng</strong>
                    <ul class="pd-hint-list">
                        <li>Dấu phân cách cột là <code>;</code> (hoặc <code>,</code>), file lưu dạng UTF-8.</li>
                        <li>Mã và tên danh mục phải duy nhất; để trống mã sẽ tự sinh <code>CAT001</code>, <code>CAT002</code>…</li>
                        <li>Thứ tự để trống sẽ xếp vào cuối danh sách.</li>
                        <li>Dòng lỗi được bỏ qua và báo theo số dòng; dòng hợp lệ vẫn được lưu.</li>
                    </ul>
                </div>
            </div>
        </section>

        <section class="pd-panel">
            <h2 class="pd-import-title"><i class="bi bi-table me-1"></i> Cấu trúc file CSV</h2>

            <div class="table-responsive">
                <table class="pd-table pd-import-table">
                    <thead>
                        <tr>
                            <th>Cột</th>
                            <th style="width:90px">Bắt buộc</th>
                            <th>Ghi chú</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><strong>Mã danh mục</strong></td>
                            <td><span class="pd-required">Không</span></td>
                            <td>Để trống sẽ tự sinh CAT001, CAT002… Mã không được trùng.</td>
                        </tr>
                        <tr>
                            <td><strong>Tên danh mục</strong></td>
                            <td><span class="pd-required is-on">Có</span></td>
                            <td>Tối đa 150 ký tự, không trùng với danh mục khác.</td>
                        </tr>
                        <tr>
                            <td><strong>Mô tả</strong></td>
                            <td><span class="pd-required">Không</span></td>
                            <td>Tối đa 255 ký tự.</td>
                        </tr>
                        <tr>
                            <td><strong>Thứ tự</strong></td>
                            <td><span class="pd-required">Không</span></td>
                            <td>Số nguyên 0–9999; số nhỏ hiển thị trước. Để trống sẽ thêm vào cuối.</td>
                        </tr>
                        <tr>
                            <td><strong>Trạng thái</strong></td>
                            <td><span class="pd-required">Không</span></td>
                            <td><code>Đang hoạt động</code> hoặc <code>Tạm ẩn</code>. Mặc định Đang hoạt động.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="pd-import-note">
                <div class="pd-import-note__icon"><i class="bi bi-lightbulb"></i></div>
                <div>
                    <strong>Quy trình 3 bước</strong>
                    <ol class="pd-hint-list pd-hint-list--ordered">
                        <li>Bấm <a href="{{ route('admin.products.categories.import.template') }}">Tải file mẫu CSV</a>.</li>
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
        var input = document.getElementById('categoryCsv');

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
