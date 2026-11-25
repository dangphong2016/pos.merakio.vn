@extends('layouts.pos')

@section('title', 'Mở ca làm việc')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/shift.css') }}?v={{ filemtime(public_path('assets/css/shift.css')) }}">
@endpush

@section('content')
<div class="pos-page shift-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-unlock"></i></span>
                Mở ca làm việc
            </h1>
            <p class="pos-subtitle">Đếm tiền trong két và nhập số lượng theo mệnh giá. Đây là mốc để đối soát khi đóng ca.</p>
        </div>
        <a class="btn btn-soft" href="{{ route('shift.index') }}">
            <i class="bi bi-arrow-left me-1"></i> Quay lại
        </a>
    </div>

    @if ($errors->any())
        <div class="alert-soft-danger mb-3">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('shift.store') }}" class="sh-open-form">
        @csrf
        <div class="sh-grid sh-grid--form">
            <div class="sh-card">
                <div class="sh-card__head">
                    <h3 class="sh-card__title"><i class="bi bi-cash-stack"></i> Kiểm đếm tiền đầu ca</h3>
                    <span class="chip"><i class="bi bi-info-circle"></i> Nhập số tờ mỗi mệnh giá</span>
                </div>

                @include('shift::partials.cash-counter', [
                    'denominations' => $denominations,
                    'expected' => null,
                    'quickFill' => true,
                ])
            </div>

            <div class="sh-side">
                <div class="sh-card">
                    <div class="sh-card__head">
                        <h3 class="sh-card__title"><i class="bi bi-person-badge"></i> Thông tin ca</h3>
                    </div>
                    <div class="sh-info">
                        <div class="sh-info__row">
                            <span>Nhân viên</span>
                            <strong>{{ auth()->user()->name }}</strong>
                        </div>
                        <div class="sh-info__row">
                            <span>Vai trò</span>
                            <strong>{{ auth()->user()->role_label }}</strong>
                        </div>
                        <div class="sh-info__row">
                            <span>Bắt đầu</span>
                            <strong>{{ now()->format('H:i · d/m/Y') }}</strong>
                        </div>
                    </div>

                    <label class="form-label sh-label" for="opening_note">Ghi chú mở ca</label>
                    <textarea class="form-control sh-textarea" id="opening_note" name="opening_note" rows="3"
                              maxlength="500" placeholder="Ví dụ: nhận két từ ca tối hôm qua, có 2 tờ 500k mới…">{{ old('opening_note') }}</textarea>

                    <details class="sh-advanced">
                        <summary>Nhập tổng tiền thủ công</summary>
                        <label class="form-label sh-label" for="opening_cash">Tiền đầu ca (nếu không đếm theo mệnh giá)</label>
                        <div class="input-group">
                            <input type="number" class="form-control" id="opening_cash" name="opening_cash"
                                   min="0" step="1000" value="{{ old('opening_cash') }}" placeholder="0">
                            <span class="input-group-text">đ</span>
                        </div>
                        <small class="text-muted">Chỉ dùng khi bạn đã biết tổng tiền; số theo mệnh giá sẽ được ưu tiên.</small>
                    </details>

                    <button type="submit" class="btn btn-brand btn-lg w-100 mt-3">
                        <i class="bi bi-play-fill me-1"></i> Bắt đầu ca
                    </button>
                    <p class="sh-side__hint">Sau khi mở ca, bạn có thể bán hàng ngay trên sơ đồ bàn.</p>
                </div>

                <div class="sh-tip">
                    <i class="bi bi-lightbulb"></i>
                    <p>Kiểm đếm theo mệnh giá giúp phát hiện thiếu/thừa tiền lẻ chính xác hơn so với nhập tổng.</p>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/shift.js') }}?v={{ filemtime(public_path('assets/js/shift.js')) }}"></script>
@endpush
