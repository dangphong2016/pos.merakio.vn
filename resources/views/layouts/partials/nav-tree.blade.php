{{-- Render đệ quy menu nhiều cấp. Không sửa trực tiếp: cấu hình ở nav-menu.blade.php --}}
<ul class="pos-nav__list pos-nav__list--d{{ $depth }}">
    @foreach ($items as $item)
        @php
            $isBranch = ! empty($item['children']);
            $active = ! $isBranch && $navIsActive($item);
            $href = $item['route'] ?? null ? route($item['route']) : ($item['href'] ?? '#');
        @endphp

        <li class="pos-nav__row {{ $isBranch ? 'pos-nav__row--branch' : '' }}">
            @if ($isBranch)
                <button type="button" class="pos-nav__link pos-nav__link--branch"
                        data-nav-branch aria-expanded="false">
                    <i class="bi {{ $item['icon'] ?? 'bi-folder' }}" aria-hidden="true"></i>
                    <span class="pos-nav__text">{{ $item['label'] }}</span>
                    @if (! empty($item['badge']))
                        <span class="pos-nav__badge">{{ $item['badge'] }}</span>
                    @endif
                    <i class="bi bi-chevron-down pos-nav__caret" aria-hidden="true"></i>
                </button>

                @include('layouts.partials.nav-tree', [
                    'items' => $item['children'],
                    'depth' => $depth + 1,
                    'navIsActive' => $navIsActive,
                ])
            @else
                <a href="{{ $href }}" class="pos-nav__link {{ $active ? 'is-active' : '' }}">
                    <i class="bi {{ $item['icon'] ?? 'bi-dot' }}" aria-hidden="true"></i>
                    <span class="pos-nav__text">
                        <span class="pos-nav__label">{{ $item['label'] }}</span>
                        @if (! empty($item['desc']))
                            <span class="pos-nav__desc">{{ $item['desc'] }}</span>
                        @endif
                    </span>
                    @if (! empty($item['badge']))
                        <span class="pos-nav__badge">{{ $item['badge'] }}</span>
                    @endif
                </a>
            @endif
        </li>
    @endforeach
</ul>
