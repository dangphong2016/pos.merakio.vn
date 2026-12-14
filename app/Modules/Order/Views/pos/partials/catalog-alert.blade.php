@php($catalogHealth = $catalogHealth ?? null)
@if ($catalogHealth && ! $catalogHealth['ok'])
    <div class="pos-catalog-alert" role="alert">
        <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
        <div class="pos-catalog-alert__text">
            <strong>{{ $catalogHealth['title'] }}.</strong>
            <span>
                {{ $catalogHealth['message'] }}
                Nhân viên vui lòng báo quản trị viên bật lại thực đơn trước khi nhận order.
            </span>
        </div>
        <div class="pos-catalog-alert__actions">
            <button type="button" class="btn btn-soft btn-sm" onclick="window.location.reload()">
                <i class="bi bi-arrow-clockwise me-1"></i> Tải lại
            </button>
            @if ($catalogHealth['can_fix'] && $catalogHealth['fix_url'])
                <a class="btn btn-brand btn-sm" href="{{ $catalogHealth['fix_url'] }}">
                    <i class="bi bi-sliders me-1"></i> {{ $catalogHealth['fix_label'] }}
                </a>
            @endif
        </div>
    </div>
@endif
