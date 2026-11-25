@forelse ($logs as $log)
    <article class="al-log">
        <div class="al-log__time">
            <span class="al-log__clock">{{ $log->created_at?->format('H:i:s') }}</span>
            <span class="al-log__date">{{ $log->created_at?->format('d/m') }}</span>
        </div>

        <div class="al-badge al-badge--{{ $log->action_tone }}" title="{{ $log->action_label }}">
            <i class="bi {{ $log->action_icon }}"></i>
        </div>

        <div class="al-log__body">
            <div class="al-log__top">
                <span class="al-log__action">{{ $log->action_label }}</span>
                <span class="al-log__cat">{{ $log->category_label }}</span>
                <p class="al-log__desc">{{ $log->description }}</p>
            </div>

            <div class="al-log__meta">
                <span class="al-user">
                    <span class="al-avatar">{{ $log->initials }}</span>
                    <span>
                        <span class="al-user__name">{{ $log->user_name ?? 'Không xác định' }}</span>
                        <span class="al-user__role">
                            {{ $log->user_role === 'admin' ? 'Quản trị viên' : ($log->user_role === 'manager' ? 'Quản lý' : ($log->user_role === 'staff' ? 'Nhân viên' : '—')) }}
                        </span>
                    </span>
                </span>

                @if ($log->order_code && $log->order_id)
                    <a class="al-chip al-chip--order" href="{{ route('admin.activity.order', $log->order_id) }}">
                        <i class="bi bi-receipt"></i> {{ $log->order_code }}
                    </a>
                @endif

                @if ($log->table_name)
                    <span class="al-chip"><i class="bi bi-grid-3x3-gap"></i> {{ $log->table_name }}</span>
                @endif

                @if ($log->amount !== null)
                    <span class="al-chip al-chip--money"><i class="bi bi-cash"></i> {{ vnd($log->amount) }}</span>
                @endif

                @foreach ($log->meta_chips as $chip)
                    <span class="al-chip">{{ $chip['label'] }}: {{ $chip['value'] }}</span>
                @endforeach

                @if ($log->ip_address)
                    <span class="al-ip" title="Địa chỉ IP">{{ $log->ip_address }}</span>
                @endif
            </div>
        </div>
    </article>
@empty
    <div class="al-empty">
        <i class="bi bi-inbox"></i>
        <p>Không có thao tác nào khớp bộ lọc.</p>
    </div>
@endforelse
