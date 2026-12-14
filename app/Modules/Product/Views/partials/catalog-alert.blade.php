@php($health = $catalogHealth ?? null)
@if ($health && ! $health['ok'])
    <div class="alert alert-danger d-flex align-items-start flex-wrap gap-2 pd-flash pd-catalog-alert" role="alert">
        <div class="d-flex align-items-start gap-2 flex-grow-1">
            <i class="bi bi-exclamation-octagon-fill mt-1"></i>
            <div>
                <strong>{{ $health['title'] }}.</strong>
                <div class="mt-1">{{ $health['message'] }}</div>
                <div class="mt-1 small opacity-75">{{ $health['summary'] }} — nhân viên đang không chọn được món trên POS.</div>
            </div>
        </div>
        @if ($health['can_fix'] && $health['fix_url'])
            <a class="btn btn-sm btn-brand text-nowrap" href="{{ $health['fix_url'] }}">
                <i class="bi bi-sliders me-1"></i> {{ $health['fix_label'] }}
            </a>
        @endif
    </div>
@endif
