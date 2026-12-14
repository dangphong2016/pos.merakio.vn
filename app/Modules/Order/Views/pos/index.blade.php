@extends('layouts.pos')

@section('title', 'Sơ đồ bàn')

@section('content')
<div class="pos-page" x-data="posBoard()">
    <div class="pos-page__head">
        <div>
            <h1 class="pos-title">
                <span class="pos-title__icon" aria-hidden="true">
                    <svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">
                        <circle cx="24" cy="24" r="8.5"/>
                        <circle cx="24" cy="24" r="2.2"/>
                        <rect x="19.5" y="6" width="9" height="4.4" rx="2.2"/>
                        <rect x="19.5" y="37.6" width="9" height="4.4" rx="2.2"/>
                        <rect x="6" y="19.5" width="4.4" height="9" rx="2.2"/>
                        <rect x="37.6" y="19.5" width="4.4" height="9" rx="2.2"/>
                    </svg>
                </span>
                Sơ đồ bàn
            </h1>
            <p class="pos-subtitle">Chọn bàn để tạo đơn cho khách dùng tại chỗ, hoặc chuyển sang tab Mang về.</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="chip" :class="liveChipClass" x-show="liveState !== 'off'" x-cloak>
                <i class="bi" :class="liveIcon"></i> <span x-text="liveLabel"></span>
            </span>
            @if ($activeShift)
                <span class="chip chip--green"><i class="bi bi-circle-fill" style="font-size:7px"></i> Ca {{ $activeShift->code }} đang mở</span>
            @else
                <span class="chip chip--amber"><i class="bi bi-unlock"></i> Chưa mở ca</span>
            @endif
            <span class="chip"><i class="bi bi-clock-history"></i> {{ now()->format('d/m/Y') }}</span>
        </div>
    </div>

    @if (! $activeShift)
        <div class="pos-shift-banner">
            <i class="bi bi-unlock"></i>
            <div class="pos-shift-banner__text">
                <strong>Chưa mở ca làm việc.</strong>
                Đơn tạo lúc này chưa được gắn vào ca nào nên sẽ không được tính khi đối soát.
            </div>
            <a class="btn btn-brand btn-sm" href="{{ route('shift.open') }}">
                <i class="bi bi-play-fill me-1"></i> Mở ca
            </a>
        </div>
    @else
        <div class="pos-shift-banner pos-shift-banner--ok">
            <i class="bi bi-check2-circle"></i>
            <div class="pos-shift-banner__text">
                <strong>Ca {{ $activeShift->code }} đang mở</strong>
                · {{ $activeShift->user?->name }} · từ {{ $activeShift->opened_at?->format('H:i') }}
            </div>
            <a class="btn btn-soft btn-sm" href="{{ route('shift.show', $activeShift) }}">
                <i class="bi bi-cash-stack me-1"></i> Quản lý ca
            </a>
        </div>
    @endif

    @include('order::pos.partials.catalog-alert')

    @php
        $stockProblems = (int) ($stockAlerts['out'] ?? 0) + (int) ($stockAlerts['low'] ?? 0);
    @endphp
    @if ($stockProblems > 0)
        <div class="alert alert-warning py-2 px-3 mb-3 d-flex align-items-center gap-2 flex-wrap" style="border-radius:12px;font-size:14px">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <span>
                <strong>{{ $stockProblems }} mặt hàng sắp hết / đã hết</strong>
                @if (($stockAlerts['held'] ?? 0) > 0)
                    — {{ $stockAlerts['held'] }} mặt hàng đang bị giữ bởi đơn chưa thanh toán.
                @endif
            </span>
            <a class="btn btn-sm btn-soft ms-auto" href="{{ route('stock.overview') }}">
                <i class="bi bi-speedometer2 me-1"></i> Xem tồn kho nhanh
            </a>
        </div>
    @endif

    @if (session('info'))
        <div class="alert alert-info py-2 px-3 mb-3" style="border-radius:12px;font-size:14px">{{ session('info') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert-soft-danger mb-3">{{ $errors->first() }}</div>
    @endif

    <div class="stat-strip">
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-green-soft);color:#0b7a44"><i class="bi bi-check2-circle"></i></div>
            <div>
                <div class="stat-card__value" x-text="stats.available">{{ $stats['available'] }}</div>
                <div class="stat-card__label">Bàn trống</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-amber-soft);color:#b45309"><i class="bi bi-people"></i></div>
            <div>
                <div class="stat-card__value" x-text="stats.occupied">{{ $stats['occupied'] }}</div>
                <div class="stat-card__label">Đang có khách</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-violet-soft);color:#4f46e5"><i class="bi bi-bookmark-star"></i></div>
            <div>
                <div class="stat-card__value" x-text="stats.reserved">{{ $stats['reserved'] }}</div>
                <div class="stat-card__label">Đặt trước</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card__icon" style="background:var(--pos-brand-soft);color:var(--pos-brand)"><i class="bi bi-cash-coin"></i></div>
            <div>
                <div class="stat-card__value" x-text="stats.revenue_today_text">{{ vnd_short($stats['revenue_today']) }}</div>
                <div class="stat-card__label">Doanh thu hôm nay</div>
            </div>
        </div>
    </div>

    {{-- Chế độ tập trung: thanh mảnh giữ cảnh báo ca / tồn kho / giờ và nút thoát --}}
    <div class="pos-focus-bar" aria-label="Thanh trạng thái chế độ tập trung">
        <span class="pos-focus-bar__item pos-focus-bar__item--brand">
            <i class="bi bi-cup-hot-fill" aria-hidden="true"></i>
            <span>Sơ đồ bàn</span>
        </span>

        @if ($activeShift)
            <span class="pos-focus-bar__item pos-focus-bar__item--ok">
                <i class="bi bi-circle-fill" aria-hidden="true"></i>
                <span class="pos-focus-bar__long">Ca {{ $activeShift->code }} đang mở</span>
                <span class="pos-focus-bar__short">Ca mở</span>
            </span>
        @else
            <a class="pos-focus-bar__item pos-focus-bar__item--warn" href="{{ route('shift.open') }}">
                <i class="bi bi-unlock" aria-hidden="true"></i>
                <span class="pos-focus-bar__long">Chưa mở ca — mở ngay</span>
                <span class="pos-focus-bar__short">Chưa mở ca</span>
            </a>
        @endif

        @if ($stockProblems > 0)
            <a class="pos-focus-bar__item pos-focus-bar__item--warn" href="{{ route('stock.overview') }}">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                <span class="pos-focus-bar__long">{{ $stockProblems }} mặt hàng sắp hết / đã hết</span>
                <span class="pos-focus-bar__short">{{ $stockProblems }} SP sắp hết</span>
            </a>
        @endif

        <span class="pos-focus-bar__spacer"></span>

        <span class="pos-focus-bar__item pos-focus-bar__clock" title="Giờ trên máy">
            <i class="bi bi-clock" aria-hidden="true"></i>
            <span data-focus-clock>{{ now()->format('H:i') }}</span>
        </span>

        <button type="button" class="pos-focus-bar__btn"
                onclick="window.posExitFocus ? window.posExitFocus() : null"
                title="Thoát chế độ tập trung (Esc hoặc F11)">
            <i class="bi bi-fullscreen-exit" aria-hidden="true"></i>
            <span class="pos-focus-bar__long">Thoát (Esc)</span>
            <span class="pos-focus-bar__short">Thoát</span>
        </button>
    </div>

    <div class="pos-layout">
        <section>
            <div class="pos-tabs">
                <template x-for="tab in tabs" :key="tab.key">
                    <button type="button" class="pos-tab"
                            :class="{ 'is-active': activeTab === tab.key, 'pos-tab--takeaway': tab.key === 'takeaway' }"
                            @click="activeTab = tab.key">
                        <i class="bi" :class="tab.icon"></i>
                        <span x-text="tab.label"></span>
                        <span class="pos-tab__count" x-text="tab.count"></span>
                    </button>
                </template>
            </div>

            <div class="toolbar" x-show="activeTab !== 'takeaway'">
                <div class="search-field">
                    <i class="bi bi-search"></i>
                    <input type="search" placeholder="Tìm bàn theo mã hoặc tên... (nhấn /)" x-model="search" x-ref="tableSearch">
                </div>
                <a :href="routes.pos + '#takeaway'" class="btn btn-brand d-none d-md-inline-flex align-items-center gap-2"
                   style="height:44px" @click.prevent="openTakeaway()">
                    <i class="bi bi-bag-plus"></i> Mang về
                </a>
            </div>

            <div class="pos-hotkeys mb-2" x-show="activeTab !== 'takeaway'" aria-label="Phím tắt nhanh">
                <span><kbd>/</kbd> Tìm bàn</span>
                <span><kbd>Enter</kbd> Mở bàn đầu tiên</span>
                <span><kbd>Esc</kbd> Đóng hộp thoại</span>
                <button type="button" class="pos-hotkeys__more" title="Xem tất cả phím tắt (?)"
                        @click="shortcutsOpen = true">
                    <i class="bi bi-question-lg" aria-hidden="true"></i><span class="visually-hidden">Phím tắt</span>
                </button>
            </div>

            <template x-if="activeTab !== 'takeaway'">
                <div>
                    <div class="table-grid" x-show="filteredTables.length">
                        <template x-for="t in filteredTables" :key="t.id">
                            <a class="table-card"
                               :class="{ 'table-card--occupied': t.status === 'occupied', 'table-card--reserved': t.status === 'reserved', 'table-card--flash': isFlashing(t.id) }"
                               :href="tableUrl(t)"
                               @click.prevent="requestOpen(t)">
                                <div class="table-card__top">
                                    <div class="table-card__head">
                                        <span class="table-card__icon" aria-hidden="true">
                                            <svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">
                                                <circle cx="24" cy="24" r="8.5"/>
                                                <circle cx="24" cy="24" r="2.2"/>
                                                <rect x="19.5" y="6" width="9" height="4.4" rx="2.2"/>
                                                <rect x="19.5" y="37.6" width="9" height="4.4" rx="2.2"/>
                                                <rect x="6" y="19.5" width="4.4" height="9" rx="2.2"/>
                                                <rect x="37.6" y="19.5" width="4.4" height="9" rx="2.2"/>
                                            </svg>
                                        </span>
                                        <div>
                                            <div class="table-card__code" x-text="t.code"></div>
                                            <div class="table-card__area" x-text="t.area"></div>
                                        </div>
                                    </div>
                                    <span class="status-dot" :class="statusClass(t.status)" x-text="statusLabel(t.status)"></span>
                                </div>

                                <div class="d-flex align-items-end justify-content-between">
                                    <div>
                                        <div class="table-card__meta">
                                            <span><i class="bi bi-person"></i> <span x-text="t.capacity"></span> chỗ</span>
                                            <template x-if="t.order">
                                                <span><i class="bi bi-receipt"></i> <span x-text="t.order.item_count"></span> món</span>
                                            </template>
                                            <template x-if="t.order && t.order.is_qr">
                                                <span class="table-card__qr" title="Khách tự gọi món bằng mã QR">
                                                    <i class="bi bi-qr-code-scan"></i> QR
                                                </span>
                                            </template>
                                        </div>
                                        <template x-if="t.order">
                                            <div class="mt-1">
                                                <div class="table-card__amount" x-text="t.order.total_text"></div>
                                                <div class="table-card__time" x-text="'Mở ' + t.order.opened_for"></div>
                                            </div>
                                        </template>
                                    </div>
                                    <span class="table-card__plus">
                                        <i class="bi" :class="t.order ? 'bi-arrow-right' : 'bi-plus-lg'"></i>
                                    </span>
                                </div>
                            </a>
                        </template>
                    </div>

                    <div class="empty-state" x-show="!filteredTables.length">
                        <i class="bi bi-search"></i>
                        Không tìm thấy bàn phù hợp.
                    </div>
                </div>
            </template>

            <template x-if="activeTab === 'takeaway'">
                <div>
                    <div class="takeaway-cta mb-3">
                        <h3><i class="bi bi-bag-plus me-1"></i> Đơn mang về</h3>
                        <p>Tạo đơn nhanh cho khách mua mang đi, không cần chọn bàn.</p>
                        <button class="btn btn-brand" type="button" @click="openTakeaway()">
                            <i class="bi bi-plus-lg me-1"></i> Tạo đơn mang về
                        </button>
                    </div>

                    <div class="section-label">Đơn mang về đang mở</div>
                    <div class="table-grid" x-show="takeaways.length" style="grid-template-columns:repeat(auto-fill,minmax(240px,1fr))">
                        <template x-for="o in takeaways" :key="o.id">
                            <a class="open-order" :href="orderUrl(o)">
                                <div class="open-order__avatar cart-item__avatar" x-text="'#' + o.code.slice(-2)"></div>
                                <div>
                                    <div class="open-order__code" x-text="o.code"></div>
                                    <div class="open-order__meta">
                                        <span x-text="o.item_count + ' món'"></span> ·
                                        <span x-text="o.customer_name || 'Khách lẻ'"></span>
                                    </div>
                                    <span class="channel-chip channel-chip--sm"
                                          :class="o.is_online ? 'channel-chip--online' : 'channel-chip--offline'"
                                          x-text="o.channel_label"></span>
                                </div>
                                <div class="open-order__total" x-text="o.total_text"></div>
                            </a>
                        </template>
                    </div>

                    <div class="empty-state" x-show="!takeaways.length">
                        <i class="bi bi-bag"></i>
                        Chưa có đơn mang về nào đang mở.
                    </div>
                </div>
            </template>
        </section>

        <aside class="side-panel">
            <div class="takeaway-cta">
                <h3>Khách mua mang đi?</h3>
                <p>Tạo đơn mang về chỉ với 2 bước, không chiếm bàn.</p>
                <button class="btn btn-brand w-100" type="button" @click="openTakeaway()">
                    <i class="bi bi-bag-plus me-1"></i> Tạo đơn mang về
                </button>
            </div>

            <div class="panel">
                <div class="panel__head">
                    <span><i class="bi bi-receipt me-1"></i> Đơn mang về đang mở</span>
                    <span class="badge-soft" x-text="takeaways.length"></span>
                </div>
                <div class="panel__body">
                    <template x-for="o in takeaways.slice(0, 5)" :key="o.id">
                        <a class="open-order" :href="orderUrl(o)">
                            <div class="cart-item__avatar" x-text="o.code.slice(-2)"></div>
                            <div>
                                <div class="open-order__code" x-text="o.code"></div>
                                <div class="open-order__meta" x-text="o.item_count + ' món · ' + o.opened_for"></div>
                            </div>
                            <div class="open-order__total" x-text="o.total_text"></div>
                        </a>
                    </template>
                    <div x-show="!takeaways.length" class="text-muted text-center py-3" style="font-size:14px">
                        Chưa có đơn nào.
                    </div>
                </div>
            </div>

            <div class="panel">
                <div class="panel__head"><i class="bi bi-lightning-charge me-1"></i> Thao tác nhanh</div>
                <div class="panel__body">
                    <div class="d-grid gap-2">
                        <a href="{{ route('order.pos') }}" class="btn btn-soft text-start">
                            <i class="bi bi-arrow-clockwise me-1"></i> Làm mới sơ đồ bàn
                        </a>
                        <button class="btn btn-soft text-start" type="button" onclick="window.print()">
                            <i class="bi bi-printer me-1"></i> In sơ đồ bàn
                        </button>
                    </div>
                </div>
            </div>
        </aside>
    </div>

    {{-- Confirm open table: tránh nhấn nhầm tạo đơn rác --}}
    <div class="modal fade" :class="{ 'show d-block': confirmOpen }" tabindex="-1" x-show="confirmOpen" x-cloak
         style="background:rgba(20,19,18,.55)" @click.self="closeConfirm()">
        <div class="modal-dialog modal-dialog-centered confirm-modal" role="document">
            <div class="modal-content confirm-sheet" role="dialog" aria-modal="true" aria-labelledby="confirmTableTitle"
                 @keydown.escape.stop="closeConfirm()" @keydown.enter.stop.prevent="confirmOpenTable()">
                <template x-if="confirmTable">
                    <div>
                        <div class="confirm-hero" :class="'confirm-hero--' + (confirmTable.status || 'available')">
                            <span class="confirm-hero__icon" aria-hidden="true">
                                <svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">
                                    <circle cx="24" cy="24" r="8.5"/>
                                    <circle cx="24" cy="24" r="2.2"/>
                                    <rect x="19.5" y="6" width="9" height="4.4" rx="2.2"/>
                                    <rect x="19.5" y="37.6" width="9" height="4.4" rx="2.2"/>
                                    <rect x="6" y="19.5" width="4.4" height="9" rx="2.2"/>
                                    <rect x="37.6" y="19.5" width="4.4" height="9" rx="2.2"/>
                                </svg>
                            </span>
                            <div class="confirm-hero__code" x-text="confirmTable.code"></div>
                            <div class="confirm-hero__meta">
                                <span x-text="confirmTable.area"></span>
                                <span class="confirm-hero__dot">·</span>
                                <span x-text="confirmTable.capacity + ' chỗ'"></span>
                            </div>
                            <span class="confirm-hero__badge" :class="statusClass(confirmTable.status)">
                                <span class="status-dot__bullet" aria-hidden="true"></span>
                                <span x-text="statusLabel(confirmTable.status)"></span>
                            </span>
                        </div>

                        <div class="confirm-body">
                            <h5 class="confirm-title" id="confirmTableTitle">
                                Mở bàn <span x-text="confirmTable.code"></span>?
                            </h5>
                            <p class="confirm-text">
                                Hệ thống sẽ tạo một đơn mới cho bàn này và chuyển sang màn hình chọn món.
                            </p>

                            <div class="confirm-note confirm-note--warn" x-show="confirmTable.status === 'reserved'">
                                <i class="bi bi-bookmark-star" aria-hidden="true"></i>
                                <span>Bàn đang được <strong>đặt trước</strong> — kiểm tra lại với khách trước khi mở.</span>
                            </div>

                            <div class="confirm-note">
                                <i class="bi bi-info-circle" aria-hidden="true"></i>
                                <span>Chỉ mở khi khách đã vào chỗ. Nếu nhấn nhầm, vào đơn và chọn <strong>Hủy đơn</strong>.</span>
                            </div>
                        </div>

                        <div class="modal-footer confirm-footer">
                            <button type="button" class="btn btn-soft" @click="closeConfirm()" :disabled="opening"
                                    @keydown.enter.stop.prevent="closeConfirm()">
                                <i class="bi bi-x-lg me-1" aria-hidden="true"></i> Hủy
                            </button>
                            <button type="button" class="btn btn-brand" id="confirmTableBtn"
                                    @click="confirmOpenTable()" @keydown.enter.stop.prevent="confirmOpenTable()"
                                    :disabled="opening" autofocus>
                                <template x-if="!opening">
                                    <span><i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Mở bàn &amp; tạo đơn</span>
                                </template>
                                <template x-if="opening">
                                    <span><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> Đang mở…</span>
                                </template>
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    {{-- Takeaway modal --}}
    <div class="modal fade" :class="{ 'show d-block': takeawayOpen }" tabindex="-1" x-show="takeawayOpen" x-cloak
         style="background:rgba(20,19,18,.5)">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <form class="modal-content" method="POST" action="{{ route('order.takeaway.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-bag-plus me-1"></i> Tạo đơn mang về</h5>
                    <button type="button" class="btn-close" @click="takeawayOpen = false"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Nguồn đơn</label>

                        <div class="channel-picker">
                            <div class="channel-picker__group">
                                <div class="channel-picker__title">
                                    <i class="bi bi-shop"></i> Khách tại quán
                                    <span class="channel-picker__tag">Offline</span>
                                </div>
                                <div class="channel-picker__grid">
                                    @foreach ($takeawayChannels as $key => $channel)
                                        @continue($channel['group'] !== \App\Modules\Order\Models\Order::CHANNEL_TYPE_OFFLINE)
                                        <label class="channel-option">
                                            <input type="radio" name="channel" value="{{ $key }}" @checked($key === \App\Modules\Order\Models\Order::CHANNEL_TAKEAWAY)>
                                            <span class="channel-option__body">
                                                <i class="bi {{ $channel['icon'] }}"></i>
                                                <span class="channel-option__label">{{ $channel['label'] }}</span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>

                            <div class="channel-picker__group">
                                <div class="channel-picker__title">
                                    <i class="bi bi-globe2"></i> Ứng dụng giao đồ ăn
                                    <span class="channel-picker__tag channel-picker__tag--online">Online</span>
                                </div>
                                <div class="channel-picker__grid">
                                    @foreach ($takeawayChannels as $key => $channel)
                                        @continue($channel['group'] !== \App\Modules\Order\Models\Order::CHANNEL_TYPE_ONLINE)
                                        <label class="channel-option">
                                            <input type="radio" name="channel" value="{{ $key }}">
                                            <span class="channel-option__body">
                                                <i class="bi {{ $channel['icon'] }}"></i>
                                                <span class="channel-option__label">{{ $channel['label'] }}</span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Tên khách <span class="text-muted">(không bắt buộc)</span></label>
                        <input type="text" name="customer_name" class="form-control" placeholder="Khách lẻ">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Số điện thoại</label>
                        <input type="tel" name="customer_phone" class="form-control" placeholder="09xx xxx xxx">
                    </div>
                    <div>
                        <label class="form-label">Ghi chú đơn</label>
                        <textarea name="note" class="form-control" rows="2" placeholder="Ví dụ: ít đá, ít đường..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-soft" @click="takeawayOpen = false">Hủy</button>
                    <button type="submit" class="btn btn-brand">
                        <i class="bi bi-arrow-right me-1"></i> Tạo đơn & chọn món
                    </button>
                </div>
            </form>
        </div>
    </div>

    @include('layouts.partials.pos-shortcuts')
</div>
@endsection

@push('scripts')
<script type="application/json" id="posBoardData">
{!! json_encode([
    'areas' => $areas,
    'tables' => $tables,
    'takeaways' => $takeaways,
    'stats' => $stats,
    'routes' => [
        'table' => route('order.table.open', ['table' => '__ID__']),
        'edit' => route('order.edit', ['order' => '__ID__']),
        'pos' => route('order.pos'),
    ],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
</script>
<script src="{{ asset('assets/js/pos.js') }}?v={{ filemtime(public_path('assets/js/pos.js')) }}"></script>
@endpush
