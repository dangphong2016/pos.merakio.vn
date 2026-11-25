@extends('layouts.pos')

@section('title', 'Ca làm việc')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/shift.css') }}?v={{ filemtime(public_path('assets/css/shift.css')) }}">
@endpush

@section('content')
<div class="pos-page shift-page">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true"><i class="bi bi-clock-history"></i></span>
                Ca làm việc
            </h1>
            <p class="pos-subtitle">Mở ca, kiểm đếm tiền, bàn giao và đóng ca gọn gàng — mọi con số được đối soát tự động.</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-soft" href="{{ route('shift.history') }}">
                <i class="bi bi-list-ul me-1"></i> Lịch sử ca
            </a>
            <a class="btn btn-soft" href="{{ route('order.pos') }}">
                <i class="bi bi-grid-3x3-gap me-1"></i> Sơ đồ bàn
            </a>
        </div>
    </div>

    @if (session('success'))
        <div class="alert-soft-success mb-3">{{ session('success') }}</div>
    @endif
    @if (session('warning'))
        <div class="alert-soft-warning mb-3">{{ session('warning') }}</div>
    @endif
    @if (session('info'))
        <div class="alert alert-info py-2 px-3 mb-3" style="border-radius:12px;font-size:13px">{{ session('info') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert-soft-danger mb-3">{{ $errors->first() }}</div>
    @endif

    @if ($openShifts->isNotEmpty())
        <div class="sh-note">
            <i class="bi bi-broadcast"></i>
            <div>
                <strong>Đang có {{ $openShifts->count() }} ca mở:</strong>
                @foreach ($openShifts as $open)
                    <a href="{{ route('shift.show', $open) }}" class="sh-note__link">{{ $open->code }} · {{ $open->user?->name }}</a>@if (! $loop->last), @endif
                @endforeach
            </div>
        </div>
    @endif

    <div class="sh-open-hero">
        <div class="sh-open-hero__icon"><i class="bi bi-unlock"></i></div>
        <div class="sh-open-hero__body">
            <h2>Bạn chưa mở ca</h2>
            <p>Mở ca để bắt đầu nhận đơn và ghi nhận doanh thu. Tiền đầu ca sẽ được dùng làm mốc đối soát khi đóng ca.</p>
            <ul class="sh-open-hero__points">
                <li><i class="bi bi-check2"></i> Nhập tiền đầu ca theo mệnh giá</li>
                <li><i class="bi bi-check2"></i> Theo dõi doanh thu, tiền mặt, chuyển khoản theo thời gian thực</li>
                <li><i class="bi bi-check2"></i> Bàn giao hoặc đóng ca với biên bản chênh lệch rõ ràng</li>
            </ul>
        </div>
        <div class="sh-open-hero__cta">
            <a class="btn btn-brand btn-lg" href="{{ route('shift.open') }}">
                <i class="bi bi-play-fill me-1"></i> Mở ca ngay
            </a>
            <span class="sh-open-hero__hint">Hôm nay: {{ number_format($today->count(), 0, ',', '.') }} ca</span>
        </div>
    </div>

    <div class="sh-grid sh-grid--2">
        <div class="sh-card">
            <div class="sh-card__head">
                <h3 class="sh-card__title"><i class="bi bi-clock"></i> Ca gần đây của bạn</h3>
                <a href="{{ route('shift.history') }}" class="sh-more">Xem tất cả <i class="bi bi-chevron-right"></i></a>
            </div>

            @if ($recent->isEmpty())
                <div class="sh-empty">
                    <i class="bi bi-inbox"></i>
                    <p>Chưa có ca nào. Ca đầu tiên của bạn sẽ xuất hiện ở đây.</p>
                </div>
            @else
                <ul class="sh-recent">
                    @foreach ($recent as $item)
                        <li>
                            <a href="{{ route('shift.show', $item) }}" class="sh-recent__row">
                                <span class="sh-recent__icon {{ $item->isOpen() ? 'is-open' : '' }}">
                                    <i class="bi {{ $item->isOpen() ? 'bi-unlock' : 'bi-lock' }}"></i>
                                </span>
                                <span class="sh-recent__main">
                                    <span class="sh-recent__code">{{ $item->code }}</span>
                                    <span class="sh-recent__time">
                                        {{ $item->opened_at?->format('d/m H:i') }}
                                        @if ($item->closed_at) → {{ $item->closed_at->format('d/m H:i') }} @endif
                                        · {{ $item->duration_label }}
                                    </span>
                                </span>
                                <span class="sh-recent__amount">
                                    {{ vnd($item->isClosed() ? $item->total_revenue : $item->liveSummary()['total_revenue']) }}
                                    <small>{{ $item->status_label }}</small>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div class="sh-card sh-guide">
            <div class="sh-card__head">
                <h3 class="sh-card__title"><i class="bi bi-signpost-split"></i> Quy trình chuẩn</h3>
            </div>
            <ol class="sh-steps">
                <li>
                    <span class="sh-steps__no">1</span>
                    <div><strong>Mở ca</strong><p>Đếm tiền đầu ca và xác nhận để bắt đầu.</p></div>
                </li>
                <li>
                    <span class="sh-steps__no">2</span>
                    <div><strong>Bán hàng</strong><p>Đơn tạo trong ca tự động gắn với ca của bạn.</p></div>
                </li>
                <li>
                    <span class="sh-steps__no">3</span>
                    <div><strong>Bàn giao</strong><p>Đổi nhân viên phụ trách, ghi nhận tiền mặt bàn giao.</p></div>
                </li>
                <li>
                    <span class="sh-steps__no">4</span>
                    <div><strong>Đóng ca & đối soát</strong><p>Kiểm đếm, chốt chênh lệch, quản lý duyệt.</p></div>
                </li>
            </ol>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/shift.js') }}?v={{ filemtime(public_path('assets/js/shift.js')) }}"></script>
@endpush
