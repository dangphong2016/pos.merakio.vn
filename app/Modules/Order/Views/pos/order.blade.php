@extends('layouts.pos')

@section('title', 'Đơn ' . $order->code)

@section('content')
<div class="order-shell" x-data="posOrder()">
    <main class="order-main">
        @if (! $checkoutShift)
            <div class="pos-shift-banner mb-2">
                <i class="bi bi-unlock"></i>
                <div class="pos-shift-banner__text">
                    <strong>Chưa mở ca làm việc.</strong>
                    Chưa thể thu tiền: doanh thu sẽ không được gắn vào ca nào và làm lệch đối soát.
                </div>
                <a class="btn btn-brand btn-sm" href="{{ route('shift.open') }}">
                    <i class="bi bi-play-fill me-1"></i> Mở ca
                </a>
            </div>
        @endif
        <div class="order-head">
            <a href="{{ route('order.pos') }}" class="order-head__back" title="Quay lại sơ đồ bàn">
                <i class="bi bi-arrow-left"></i>
            </a>
            <div>
                <h1 class="order-head__title" x-text="order.code"></h1>
                <div class="order-head__meta">
                    <template x-if="order.type === 'takeaway'">
                        <span class="chip chip--brand"><i class="bi bi-bag"></i> Mang về</span>
                    </template>
                    <template x-if="order.table">
                        <span class="chip chip--brand"><i class="bi bi-grid-3x3-gap"></i>
                            <span x-text="order.table.name"></span> · <span x-text="order.table.area"></span>
                        </span>
                    </template>
                    <template x-if="order.channel && order.channel !== 'dine_in'">
                        <span class="chip" :class="order.is_online ? 'chip--violet' : 'chip--green'">
                            <i class="bi" :class="order.is_online ? 'bi-scooter' : 'bi-bag'"></i>
                            <span x-text="order.channel_label"></span>
                            <span x-text="order.is_online ? '· Online' : '· Offline'"></span>
                        </span>
                    </template>
                    <span class="chip"><i class="bi bi-person"></i> <span x-text="order.customer_name || 'Khách lẻ'"></span>
                        <span class="badge-soft ms-1" x-show="order.loyalty?.customer" x-cloak
                              :style="'background:' + (order.loyalty?.customer?.tier_color || '#6b7280') + '1a;color:' + (order.loyalty?.customer?.tier_color || '#6b7280')">
                            <i class="bi" :class="order.loyalty?.customer?.tier_icon || 'bi-person'"></i>
                            <span x-text="order.loyalty?.customer?.tier_label"></span>
                        </span>
                        <span class="badge-soft ms-1" x-show="order.loyalty?.customer" x-cloak
                              :title="'Số dư điểm hiện tại'">
                            <i class="bi bi-coin"></i> <span x-text="order.loyalty?.customer?.points_balance"></span>
                        </span>
                    </span>
                    <span class="chip"><i class="bi bi-clock"></i> <span x-text="order.opened_for"></span></span>
                    <template x-if="order.split_from_code">
                        <span class="chip chip--violet" :title="'Đơn này được tách ra từ ' + order.split_from_code">
                            <i class="bi bi-scissors"></i> Tách từ <span x-text="order.split_from_code"></span>
                        </span>
                    </template>
                    <template x-if="order.merged_into_order_id">
                        <span class="chip chip--violet" :title="'Đơn này đã được gộp vào đơn khác'">
                            <i class="bi bi-intersect"></i> Đã gộp vào <span x-text="order.merged_into_code || ('#' + order.merged_into_order_id)"></span>
                        </span>
                    </template>
                </div>
            </div>
            <div class="ms-auto d-flex align-items-center gap-2 flex-wrap justify-content-end">
                <template x-if="order.table">
                    <button class="btn btn-soft" type="button" @click="openTransfer()">
                        <i class="bi bi-arrow-left-right me-1"></i> Chuyển bàn
                    </button>
                </template>
                <button class="btn btn-soft" type="button" @click="openSplit()" :disabled="!order.items.length">
                    <i class="bi bi-scissors me-1"></i> Tách đơn
                </button>
                <button class="btn btn-soft" type="button" @click="openMerge()" :disabled="!mergeCandidates.length">
                    <i class="bi bi-intersect me-1"></i> Gộp đơn
                    <span class="badge-soft ms-1" x-show="mergeBadgeCount" x-text="mergeBadgeCount"></span>
                </button>
                <template x-if="mergeUndo">
                    <button class="btn btn-soft btn-soft--warn" type="button" @click="undoMerge()" :disabled="mergeBusy"
                            :title="'Hoàn tác gộp đơn ' + mergeUndo.code">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Hoàn tác gộp <span x-text="mergeUndo.code"></span>
                    </button>
                </template>
                <button class="btn btn-soft" type="button" @click="noteOpen = true">
                    <i class="bi bi-pencil-square me-1"></i> Ghi chú
                </button>
                <button class="btn btn-soft" type="button" @click="printPrebill()" :disabled="!order.items.length">
                    <i class="bi bi-printer me-1"></i> In tạm tính
                </button>
                <button class="btn btn-soft" type="button" @click="printKitchenTicket()" :disabled="!order.items.length">
                    <i class="bi bi-receipt-cutoff me-1"></i> Phiếu bếp
                </button>
                <button class="btn btn-soft" type="button" @click="printLabels()" :disabled="!sentItems.length">
                    <i class="bi bi-tags me-1"></i> Tem ly
                </button>
                @if (auth()->user()?->canManageStore())
                    <a href="{{ route('admin.activity.order', $order) }}" class="btn btn-soft" title="Lịch sử thao tác của đơn này">
                        <i class="bi bi-clock-history me-1"></i> Lịch sử
                    </a>
                @endif
                <a href="{{ route('order.pos') }}" class="btn btn-soft">
                    <i class="bi bi-grid-3x3-gap me-1"></i> Sơ đồ bàn
                </a>
            </div>
        </div>

        @include('order::pos.partials.catalog-alert')

        <div class="pos-tabs">
            <button type="button" class="pos-tab" :class="{ 'is-active': activeCategory === 0 }" @click="activeCategory = 0">
                <i class="bi bi-grid"></i> Tất cả
                <span class="pos-tab__count" x-text="catalog.reduce((n, c) => n + c.products.length, 0)"></span>
            </button>
            <template x-for="c in catalog" :key="c.id">
                <button type="button" class="pos-tab" :class="{ 'is-active': activeCategory === c.id }" @click="activeCategory = c.id">
                    <span x-text="c.name"></span>
                    <span class="pos-tab__count" x-text="c.products.length"></span>
                </button>
            </template>
        </div>

        <div class="toolbar">
            <div class="search-field">
                <i class="bi bi-search"></i>
                <input type="search" placeholder="Tìm món theo tên... (nhấn /)" x-model="search"
                       x-ref="search" @keydown.enter.prevent="addFirstResult()">
            </div>
            {{-- Tạm ẩn: tính năng quét mã vạch chưa có, bật lại khi triển khai.
            <span class="chip"><i class="bi bi-upc-scan"></i> Quét mã vạch (sắp có)</span>
            --}}
        </div>

        <div class="product-grid">
            <template x-for="p in filteredProducts" :key="p.id">
                <button type="button" class="product-card" @click="chooseProduct(p)">
                    <div class="product-card__thumb">
                        <i class="bi bi-cup-straw"></i>
                        <template x-if="p.image">
                            <img :src="p.image" :alt="p.name" onerror="this.remove()">
                        </template>
                    </div>
                    <div class="product-card__name" x-text="p.name"></div>
                    <div class="d-flex align-items-center justify-content-between mt-auto">
                        <span class="product-card__price" x-text="p.variants.length ? p.variants[0].price_text : '—'"></span>
                        <span class="product-card__variants">
                            <template x-for="v in p.variants.slice(0, 3)" :key="v.id">
                                <span class="variant-chip" x-text="v.name"></span>
                            </template>
                        </span>
                    </div>
                </button>
            </template>

            <div class="empty-state" x-show="!filteredProducts.length">
                <i class="bi bi-search"></i>
                @if ($catalog->isEmpty())
                    Thực đơn đang trống: chưa có món nào hiển thị được. Vui lòng báo quản trị viên bật lại thực đơn.
                @else
                    Không tìm thấy món phù hợp.
                @endif
            </div>
        </div>
    </main>

    <aside class="order-aside">
        <div class="cart-head">
            <div>
                <h2 class="cart-head__title"><i class="bi bi-basket3 me-1"></i> Đơn hiện tại</h2>
                <div class="cart-head__count">
                    <span x-text="order.item_count"></span> món ·
                    <span x-text="order.status_label"></span>
                </div>
            </div>
            <span class="badge-soft" x-text="order.quantity_total + ' phần'"></span>
        </div>

        <div class="cart-items">
            <template x-for="item in order.items" :key="item.id">
                <div class="cart-item"
                     :class="{ 'is-selected': selectedItemId === item.id }"
                     @click="selectItem(item.id)">
                    <div class="cart-item__avatar" x-text="initials(item.name)"></div>
                    <div class="cart-item__main">
                        <div class="cart-item__name">
                            <span x-text="item.name"></span>
                            <span class="pos-pending-chip" x-show="item.pending" x-cloak>
                                <i class="bi bi-cloud-arrow-up"></i> Chờ đồng bộ
                            </span>
                        </div>
                        <div class="cart-item__mods" x-show="item.modifiers_text" x-text="item.modifiers_text"></div>
                        <div class="cart-item__price" x-text="item.unit_price_text + ' / phần'"></div>
                        <div class="d-flex align-items-center gap-2 mt-1">
                            <div class="qty-stepper">
                                <button type="button" @click="adjust(item, -1)" :disabled="busy" aria-label="Giảm"><i class="bi bi-dash"></i></button>
                                <span x-text="item.quantity"></span>
                                <button type="button" @click="adjust(item, 1)" :disabled="busy" aria-label="Tăng"><i class="bi bi-plus"></i></button>
                            </div>
                            <button class="icon-btn" type="button" @click="editItemNote(item)" title="Ghi chú món">
                                <i class="bi bi-chat-left-text"></i>
                            </button>
                        </div>
                        <div class="cart-item__note" x-show="item.note" x-text="'“' + item.note + '”'"></div>
                    </div>
                    <div class="d-flex flex-column align-items-end justify-content-between">
                        <button class="icon-btn" type="button" @click="removeItem(item)" :disabled="busy" title="Xóa món">
                            <i class="bi bi-x-lg"></i>
                        </button>
                        <div class="cart-item__line" x-text="item.line_total_text"></div>
                    </div>
                </div>
            </template>

            <div class="cart-empty" x-show="!order.items.length">
                <i class="bi bi-basket"></i>
                Chưa có món nào.<br>Chọn món ở bên trái để thêm vào đơn.
            </div>
        </div>

        <div class="cart-summary">
            <div class="summary-row">
                <span>Tạm tính</span>
                <strong x-text="order.subtotal_text"></strong>
            </div>
            <div class="summary-row">
                <span>Giảm giá
                    <button class="icon-btn d-inline-flex" type="button" style="width:22px;height:22px" @click="discountOpen = true">
                        <i class="bi bi-pencil" style="font-size:11px"></i>
                    </button>
                </span>
                <strong x-text="order.discount_amount ? ('-' + order.discount_text) : '0đ'"></strong>
            </div>
            <div class="summary-row">
                <span>Khuyến mãi
                    <button class="icon-btn d-inline-flex" type="button" style="width:22px;height:22px" @click="openPromotions()">
                        <i class="bi bi-ticket-perforated" style="font-size:11px"></i>
                    </button>
                </span>
                <strong x-text="order.promotion_discount ? ('-' + order.promotion_discount_text) : '0đ'"></strong>
            </div>
            <div class="summary-promo" x-show="order.promotion" x-cloak>
                <i class="bi bi-ticket-perforated"></i>
                <span x-text="order.promotion?.code + ' · ' + order.promotion?.name"></span>
                <button type="button" class="summary-promo__remove" @click="removePromotion()" :disabled="promotionBusy">Bỏ</button>
            </div>
            <div class="summary-row" x-show="order.loyalty?.customer" x-cloak>
                <span>Điểm thưởng
                    <button class="icon-btn d-inline-flex" type="button" style="width:22px;height:22px" @click="openPoints()">
                        <i class="bi bi-coin" style="font-size:11px"></i>
                    </button>
                </span>
                <strong x-text="order.points_discount ? ('-' + order.points_discount_text) : '0đ'"></strong>
            </div>
            <div class="summary-promo" x-show="order.points_redeemed" x-cloak>
                <i class="bi bi-coin"></i>
                <span x-text="'Dùng ' + order.points_redeemed + ' điểm' + (order.loyalty?.preview_earn ? ' · đơn này +' + order.loyalty.preview_earn + ' điểm' : '')"></span>
                <button type="button" class="summary-promo__remove" @click="clearPoints()">Bỏ</button>
            </div>
            <div class="summary-row" x-show="order.vat_rate > 0" x-cloak>
                <span x-text="order.vat_label + (order.vat_included ? ' (đã bao gồm)' : '')"></span>
                <strong x-text="order.vat_included ? order.vat_amount_text : ('+' + order.vat_amount_text)"></strong>
            </div>
            <div class="summary-row summary-row--total">
                <span>Khách phải trả</span>
                <strong x-text="order.total_text"></strong>
            </div>
        </div>

        <div class="cart-actions">
            <div class="pos-hotkeys" aria-label="Phím tắt nhanh">
                <span><kbd>F2</kbd> Thanh toán</span>
                <span><kbd>F3</kbd> Gửi bếp</span>
                <span><kbd>F4</kbd> Tạm tính</span>
                <span><kbd>/</kbd> Tìm món</span>
                <span><kbd>+</kbd><kbd>−</kbd> Số lượng</span>
                <button type="button" class="pos-hotkeys__more" title="Xem tất cả phím tắt (?)"
                        @click="shortcutsOpen = true">
                    <i class="bi bi-question-lg" aria-hidden="true"></i><span class="visually-hidden">Phím tắt</span>
                </button>
            </div>

            <button type="button" class="btn btn-soft" @click="confirmOrder()" :disabled="busy || !order.items.length || !order.items.some(i => !i.is_sent)">
                <span x-show="!busy"><i class="bi bi-send me-1"></i> Gửi bếp / tạm tính</span>
                <span x-show="busy"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Đang gửi...</span>
            </button>
            <button type="button" class="btn btn-checkout" @click="openPayment()" :disabled="busy || !order.items.length">
                <i class="bi bi-cash-coin me-1"></i> Thanh toán
                <span x-text="order.total_text"></span>
            </button>
            <button type="button" class="btn btn-ghost btn-sm" @click="cancelOrder()" :disabled="busy">
                <i class="bi bi-x-circle me-1"></i> Hủy đơn
            </button>        </div>
    </aside>

    {{-- Product picker: variant + modifiers --}}
    <div class="modal fade" :class="{ 'show d-block': !!pickedProduct }" x-show="pickedProduct" x-cloak
         style="background:rgba(20,19,18,.5)">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title mb-0" x-text="pickedProduct?.name"></h5>
                        <div class="text-muted" style="font-size:14px">Chọn phân loại và tuỳ chọn cho món</div>
                    </div>
                    <button type="button" class="btn-close" @click="pickedProduct = null"></button>
                </div>
                <div class="modal-body">
                    <template x-if="(pickedProduct?.variants || []).length > 1">
                        <div class="mb-3">
                            <div class="section-label">Phân loại</div>
                            <div class="d-grid gap-2">
                                <template x-for="v in pickedProduct.variants" :key="v.id">
                                    <button type="button" class="opt-row"
                                            :class="{ 'is-active': pickerVariantId === v.id }"
                                            @click="pickerVariantId = v.id">
                                        <span class="d-inline-flex align-items-center gap-2">
                                            <i class="bi bi-check2-circle" x-show="pickerVariantId === v.id"></i>
                                            <span x-text="v.name"></span>
                                        </span>
                                        <strong x-text="v.price_text"></strong>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>

                    <template x-for="group in pickedGroups" :key="group.id">
                        <div class="opt-group">
                            <div class="opt-group__head">
                                <span class="section-label mb-0" x-text="group.name"></span>
                                <span class="opt-group__rule"
                                      x-text="Number(group.min_select) > 0 ? (group.selection_type === 'single' ? 'Bắt buộc' : 'Chọn ' + group.min_select + '–' + (Number(group.max_select) || '∞')) : (Number(group.max_select) ? 'Tối đa ' + group.max_select : 'Tuỳ chọn')"></span>
                            </div>
                            <div class="opt-grid">
                                <template x-for="m in (group.modifiers || [])" :key="m.id">
                                    <button type="button" class="opt-chip"
                                            :class="{ 'is-active': isModifierSelected(group.id, m.id) }"
                                            @click="toggleModifier(group, m)">
                                        <span x-text="m.name"></span>
                                        <span class="opt-chip__price" x-show="Number(m.price) > 0" x-text="'+' + m.price_text"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>

                    <div class="empty-state py-3" x-show="!pickedGroups.length && (pickedProduct?.variants || []).length <= 1">
                        Món này không có tuỳ chọn thêm.
                    </div>
                </div>
                <div class="modal-footer d-flex align-items-center">
                    <div class="me-auto">
                        <div class="text-muted" style="font-size:13.5px">Giá / phần</div>
                        <div class="picker-total" x-text="pickedUnitPriceText"></div>
                    </div>
                    <button type="button" class="btn btn-soft" @click="pickedProduct = null">Huỷ</button>
                    <button type="button" class="btn btn-brand px-4" @click="addPicked()" :disabled="busy || !pickedVariant">
                        <span x-show="!busy">Thêm vào đơn</span>
                        <span x-show="busy"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Đang thêm...</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Payment --}}
    <div class="modal fade" :class="{ 'show d-block': paymentOpen }" x-show="paymentOpen" x-cloak
         style="background:rgba(20,19,18,.5)">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-cash-coin me-1"></i> Thanh toán</h5>
                    <button type="button" class="btn-close" @click="paidResult ? finishPayment() : paymentOpen = false"></button>
                </div>
                <div class="modal-body">
                    <div x-show="!paidResult">
                    <div class="loyalty-payinfo" x-show="order.loyalty?.customer" x-cloak>
                        <i class="bi bi-coin"></i>
                        <span class="fw-semibold" x-text="order.loyalty?.customer?.name"></span>
                        <span class="text-muted" x-text="'· ' + order.loyalty?.customer?.points_balance + ' điểm khả dụng'"></span>
                        <button type="button" class="btn btn-soft btn-sm ms-auto" @click="paymentOpen = false; openPoints()">
                            Dùng điểm
                        </button>
                    </div>
                    <div class="pay-total">
                        <div class="pay-total__label">Khách phải trả</div>
                        <div class="pay-total__value" x-text="order.total_text"></div>
                    </div>

                    <div class="pay-methods">
                        <button type="button" class="pay-method" :class="{ 'is-active': payMethod === 'cash' }" @click="payMethod = 'cash'">
                            <i class="bi bi-cash-stack"></i> Tiền mặt
                        </button>
                        <button type="button" class="pay-method" :class="{ 'is-active': payMethod === 'transfer' }" @click="payMethod = 'transfer'">
                            <i class="bi bi-qr-code"></i> Chuyển khoản
                        </button>
                    </div>

                    <template x-if="payMethod === 'cash'">
                        <div>
                            <label class="form-label">Tiền khách đưa</label>
                            <input type="text" class="form-control text-end fw-bold" inputmode="numeric"
                                   autocomplete="off" maxlength="15"
                                   x-bind:value="paidText" x-on:input="onPaidInput($event)" x-ref="paidInput"
                                   @keydown.enter.prevent="submitPayment()" style="font-size:20px;padding-right:14px">
                            <div class="quick-cash">
                                <template x-for="amount in quickAmounts" :key="amount">
                                    <button type="button" @click="setPaidAmount(amount)" x-text="money(amount)"></button>
                                </template>
                            </div>
                            <div class="change-line">
                                <span>Tiền thừa trả khách</span>
                                <span x-text="money(Math.max(0, paidAmount - order.total))"></span>
                            </div>
                        </div>
                    </template>

                    <template x-if="payMethod === 'transfer'">
                        <div class="text-center py-2">
                            @if ($vietQr ?? null)
                                {{-- Mã VietQR động: số tiền luôn theo tổng hiện tại của đơn (x-effect vẽ lại khi tổng đổi). --}}
                                <div class="pay-qr pay-qr--live" x-effect="renderVietQr($el)"
                                     role="img" aria-label="Mã VietQR chuyển khoản"></div>
                                <div class="text-muted mt-2" style="font-size:13.5px">
                                    {{ $vietQr['bank_name'] ? $vietQr['bank_name'].' · '.$vietQr['bin'] : 'BIN '.$vietQr['bin'] }}
                                    · STK <strong>{{ $vietQr['account_no'] }}</strong>
                                    @if ($vietQr['account_name'] !== '')
                                        · <strong>{{ $vietQr['account_name'] }}</strong>
                                    @endif
                                </div>
                                <div class="text-muted mt-1" style="font-size:14px">
                                    Quét mã để chuyển đúng <strong x-text="order.total_text"></strong>
                                    · Nội dung <strong>{{ \App\Modules\Order\Support\VietQr::content($order->code) }}</strong>
                                </div>
                            @else
                                <i class="bi bi-qr-code" style="font-size:64px;color:var(--pos-brand)"></i>
                                <div class="text-muted mt-2" style="font-size:13px">
                                    Chưa cấu hình VietQR — vào <strong>Cấu hình → Thanh toán</strong> để điền thông tin ngân hàng.
                                </div>
                            @endif
                        </div>
                    </template>
                    </div>

                    <div class="pay-success" x-show="paidResult" x-cloak>
                        <div class="pay-success__icon"><i class="bi bi-check2-circle"></i></div>
                        <h3 class="pay-success__title">Thanh toán thành công</h3>
                        <p class="pay-success__sub">Hóa đơn <strong x-text="order.code"></strong> đã được lưu.</p>
                        <div class="pay-success__box">
                            <div><span>Tổng tiền</span><strong x-text="order.total_text"></strong></div>
                            <div><span>Khách đưa</span><strong x-text="money(paidResult?.order?.paid_amount || 0)"></strong></div>
                            <div><span>Tiền thừa</span><strong class="text-success" x-text="paidResult?.change_text || '0đ'"></strong></div>
                        </div>
                        <button type="button" class="btn btn-checkout w-100 py-2" @click="printReceipt()">
                            <i class="bi bi-printer me-1"></i> In bill
                        </button>
                        <a class="btn btn-soft w-100 mt-2" href="{{ route('order.history') }}">
                            <i class="bi bi-receipt me-1"></i> Đơn hôm nay · in/gửi lại bill
                        </a>
                        <button type="button" class="btn btn-soft w-100 mt-2" @click="finishPayment()">
                            <i class="bi bi-grid-3x3-gap me-1"></i> Về sơ đồ bàn
                        </button>
                    </div>
                </div>
                <div class="modal-footer" x-show="!paidResult">
                    <span class="me-auto text-muted d-none d-sm-inline" style="font-size:13px">
                        <kbd>Enter</kbd> hoặc <kbd>F2</kbd> để hoàn tất
                    </span>
                    <button type="button" class="btn btn-soft" @click="paymentOpen = false">Hủy</button>
                    <button type="button" class="btn btn-checkout px-4" @click="submitPayment()" :disabled="paying">
                        <span x-show="!paying"><i class="bi bi-check2-circle me-1"></i> Hoàn tất</span>
                        <span x-show="paying"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Đang xử lý...</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Discount --}}
    <div class="modal fade" :class="{ 'show d-block': discountOpen }" x-show="discountOpen" x-cloak
         style="background:rgba(20,19,18,.5)">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-percent me-1"></i> Giảm giá</h5>
                    <button type="button" class="btn-close" @click="discountOpen = false"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label">Số tiền giảm (đ)</label>
                    <input type="number" class="form-control text-end" min="0" step="1000" x-model.number="discountInput">
                    <div class="quick-cash">
                        <template x-for="pct in [5, 10, 15, 20]" :key="pct">
                            <button type="button" @click="discountInput = Math.round(order.subtotal * pct / 100)"
                                    x-text="pct + '%'"></button>
                        </template>
                    </div>
                    <label class="form-label mt-3">Lý do giảm giá</label>
                    <input type="text" class="form-control" maxlength="200" x-model="discountReason"
                           placeholder="VD: khách quen, đền bù, khuyến mãi...">
                    <div class="form-text">Nhân viên chỉ được giảm tới hạn mức cho phép; vượt mức cần quản lý duyệt.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-soft" @click="discountOpen = false">Hủy</button>
                    <button type="button" class="btn btn-brand" @click="applyDiscount()" :disabled="busy">
                        <span x-show="!busy">Áp dụng</span><span x-show="busy">Đang lưu...</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Promotion picker --}}
    <div class="modal fade" :class="{ 'show d-block': promotionOpen }" x-show="promotionOpen" x-cloak
         style="background:rgba(20,19,18,.5)">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title"><i class="bi bi-ticket-perforated me-1"></i> Khuyến mãi</h5>
                        <div class="text-muted" style="font-size:14px">
                            Chọn chương trình áp dụng cho đơn <strong x-text="order.code"></strong>.
                        </div>
                    </div>
                    <button type="button" class="btn-close" @click="promotionOpen = false"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center py-4" x-show="promotionLoading">
                        <div class="spinner-border" style="color:var(--pos-brand)" role="status"></div>
                    </div>

                    <div class="empty-state" x-show="!promotionLoading && !promotions.length">
                        <i class="bi bi-ticket-perforated"></i>
                        Hiện chưa có chương trình khuyến mãi nào đang chạy.
                    </div>

                    <div class="promo-list" x-show="!promotionLoading && promotions.length">
                        <template x-for="p in promotions" :key="p.id">
                            <div class="promo-card"
                                 :class="{ 'is-disabled': !p.applicable && !p.applied, 'is-applied': p.applied }">
                                <div class="promo-card__main">
                                    <div class="promo-card__top">
                                        <span class="promo-card__badge" :class="'is-' + p.type">
                                            <i class="bi" :class="p.type_icon"></i>
                                            <span x-text="p.type_label"></span>
                                        </span>
                                        <span class="promo-card__code" x-text="p.code"></span>
                                    </div>
                                    <div class="promo-card__name" x-text="p.name"></div>
                                    <div class="promo-card__desc" x-show="p.description" x-text="p.description"></div>
                                    <div class="promo-card__meta">
                                        <span><i class="bi bi-tag"></i> <span x-text="p.headline"></span></span>
                                        <span x-show="p.time_window"><i class="bi bi-clock"></i> <span x-text="p.time_window"></span></span>
                                        <span x-show="p.weekdays"><i class="bi bi-calendar-week"></i> <span x-text="p.weekdays"></span></span>
                                        <span><i class="bi bi-calendar-range"></i> <span x-text="p.schedule"></span></span>
                                    </div>
                                    <div class="promo-card__reason" x-show="!p.applicable && p.reason">
                                        <i class="bi bi-exclamation-circle"></i> <span x-text="p.reason"></span>
                                    </div>
                                </div>
                                <div class="promo-card__side">
                                    <div class="promo-card__save" x-show="p.applicable" x-text="'-' + p.discount_text"></div>
                                    <button type="button" class="btn btn-sm"
                                            :class="p.applied ? 'btn-soft' : (p.applicable ? 'btn-brand' : 'btn-soft')"
                                            :disabled="promotionBusy || (!p.applicable && !p.applied)"
                                            @click="p.applied ? removePromotion() : applyPromotion(p)"
                                            x-text="p.applied ? 'Bỏ áp dụng' : (p.applicable ? 'Áp dụng' : 'Không đủ điều kiện')"></button>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
                <div class="modal-footer">
                    <div class="me-auto text-muted" style="font-size:14px">
                        Mức giảm do hệ thống tính từ chương trình đang phát hành.
                    </div>
                    <button type="button" class="btn btn-soft" @click="promotionOpen = false">Đóng</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Transfer table --}}
    <div class="modal fade" :class="{ 'show d-block': transferOpen }" x-show="transferOpen" x-cloak
         style="background:rgba(20,19,18,.5)">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title"><i class="bi bi-arrow-left-right me-1"></i> Chuyển bàn</h5>
                        <div class="text-muted" style="font-size:14px">
                            Chọn bàn trống để chuyển đơn <strong x-text="order.code"></strong> sang.
                        </div>
                    </div>
                    <button type="button" class="btn-close" @click="closeTransfer()"></button>
                </div>
                <div class="modal-body" x-show="!transferDone">
                    <div class="transfer-current">
                        <span class="transfer-current__label">Đang ở</span>
                        <span class="chip chip--brand">
                            <i class="bi bi-grid-3x3-gap"></i>
                            <span x-text="order.table?.name"></span>
                        </span>
                        <i class="bi bi-arrow-right transfer-current__arrow"></i>
                        <span class="transfer-current__label">Chuyển đến</span>
                        <span class="chip" :class="transferTarget ? 'chip--green' : ''">
                            <span x-text="transferTarget ? transferTarget.name : 'Chưa chọn'"></span>
                        </span>
                    </div>

                    <div class="transfer-toolbar">
                        <div class="pos-tabs transfer-tabs">
                            <button type="button" class="pos-tab"
                                    :class="{ 'is-active': transferArea === 'all' }"
                                    @click="transferArea = 'all'">
                                <i class="bi bi-grid"></i> Tất cả
                                <span class="pos-tab__count" x-text="tables.filter(t => !t.is_current).length"></span>
                            </button>
                            <template x-for="area in transferAreas" :key="area.id">
                                <button type="button" class="pos-tab"
                                        :class="{ 'is-active': transferArea === area.id }"
                                        @click="transferArea = area.id">
                                    <span x-text="area.name"></span>
                                </button>
                            </template>
                        </div>
                        <div class="search-field">
                            <i class="bi bi-search"></i>
                            <input type="search" placeholder="Tìm bàn..." x-model="transferSearch">
                        </div>
                    </div>

                    <div class="transfer-grid">
                        <template x-for="t in transferFiltered" :key="t.id">
                            <button type="button" class="transfer-card"
                                    :class="{
                                        'is-selected': transferTableId === t.id,
                                        'is-disabled': transferDisabled(t),
                                        'is-reserved': t.status === 'reserved'
                                    }"
                                    :disabled="transferDisabled(t)"
                                    @click="transferTableId = t.id">
                                <div class="transfer-card__top">
                                    <span class="transfer-card__code" x-text="t.code"></span>
                                    <span class="transfer-card__badge"
                                          :class="'badge--' + t.status" x-text="transferBadge(t)"></span>
                                </div>
                                <div class="transfer-card__name" x-text="t.name"></div>
                                <div class="transfer-card__meta">
                                    <i class="bi bi-person"></i> <span x-text="t.capacity"></span> chỗ
                                    <template x-if="t.area">
                                        <span>· <span x-text="t.area"></span></span>
                                    </template>
                                </div>
                                <span class="transfer-card__check" x-show="transferTableId === t.id">
                                    <i class="bi bi-check2-circle"></i>
                                </span>
                            </button>
                        </template>

                        <div class="empty-state" x-show="!transferFiltered.length">
                            <i class="bi bi-search"></i>
                            Không có bàn trống phù hợp.
                        </div>
                    </div>
                </div>
                <div class="modal-body" x-show="transferDone" x-cloak>
                    <div class="transfer-success">
                        <div class="pay-success__icon"><i class="bi bi-check2-circle"></i></div>
                        <h3 class="pay-success__title">Đã chuyển bàn</h3>
                        <p class="pay-success__sub">
                            Đơn <strong x-text="order.code"></strong> đã chuyển từ
                            <strong x-text="transferDone?.from?.name || '—'"></strong> sang
                            <strong x-text="transferDone?.to?.name || '—'"></strong>.
                        </p>
                        <div class="d-flex justify-content-center gap-2 flex-wrap">
                            <button type="button" class="btn btn-soft" @click="closeTransfer()">
                                <i class="bi bi-check2 me-1"></i> Đóng
                            </button>
                            <button type="button" class="btn btn-brand" @click="printKitchenTicket()"
                                    x-show="sentItems.length">
                                <i class="bi bi-printer me-1"></i> In lại phiếu bếp
                            </button>
                        </div>
                    </div>
                </div>
                <div class="modal-footer" x-show="!transferDone">
                    <div class="me-auto transfer-foot" x-show="transferTarget">
                        <i class="bi bi-info-circle"></i>
                        Đơn sẽ được chuyển sang <strong x-text="transferTarget?.name"></strong>
                    </div>
                    <button type="button" class="btn btn-soft" @click="closeTransfer()">Hủy</button>
                    <button type="button" class="btn btn-brand px-4" @click="confirmTransfer()"
                            :disabled="!transferTarget || transferring">
                        <i class="bi bi-arrow-left-right me-1"></i>
                        <span x-text="transferring ? 'Đang chuyển...' : 'Xác nhận chuyển'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Order note --}}
    <div class="modal fade" :class="{ 'show d-block': noteOpen }" x-show="noteOpen" x-cloak
         style="background:rgba(20,19,18,.5)">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-pencil-square me-1"></i> Thông tin đơn</h5>
                    <button type="button" class="btn-close" @click="noteOpen = false"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Tìm khách thân thiết</label>
                        <div class="input-group">
                            <input type="search" class="form-control" placeholder="Gõ tên hoặc số điện thoại…"
                                   x-model="customerQuery" @input.debounce.350ms="searchCustomers()">
                            <button class="btn btn-soft" type="button" @click="searchCustomers()">
                                <i class="bi bi-search"></i>
                            </button>
                        </div>
                        <div class="loyalty-results" x-show="customerResults.length" x-cloak>
                            <template x-for="c in customerResults" :key="c.id">
                                <button type="button" class="loyalty-result" @click="pickCustomer(c)">
                                    <span class="loyalty-result__name" x-text="c.name"></span>
                                    <span class="loyalty-result__meta">
                                        <span x-text="c.phone"></span> · <span x-text="c.points_balance + ' điểm'"></span>
                                        · <span x-text="c.tier_label"></span>
                                    </span>
                                </button>
                            </template>
                        </div>
                        <div class="form-text" x-show="order.loyalty?.customer" x-cloak
                             x-text="'Đang gắn: ' + (order.loyalty?.customer?.name || '') + ' · ' + (order.loyalty?.customer?.points_balance ?? 0) + ' điểm'"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Tên khách</label>
                        <input type="text" class="form-control" x-model="noteForm.customer_name">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Số điện thoại</label>
                        <input type="tel" class="form-control" x-model="noteForm.customer_phone">
                    </div>
                    <div>
                        <label class="form-label">Ghi chú</label>
                        <textarea class="form-control" rows="2" x-model="noteForm.note"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-soft" @click="noteOpen = false">Hủy</button>
                    <button type="button" class="btn btn-brand" @click="saveNote()">Lưu</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Điểm thưởng khách hàng thân thiết --}}
    <div class="modal fade" :class="{ 'show d-block': pointsOpen }" x-show="pointsOpen" x-cloak
         style="background:rgba(20,19,18,.5)">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-coin me-1"></i> Dùng điểm thưởng</h5>
                    <button type="button" class="btn-close" @click="pointsOpen = false"></button>
                </div>
                <div class="modal-body">
                    <template x-if="order.loyalty?.customer">
                        <div>
                            <div class="loyalty-card">
                                <div class="loyalty-card__head">
                                    <span class="loyalty-card__name" x-text="order.loyalty?.customer?.name"></span>
                                    <span class="loyalty-card__tier"
                                          :style="'background:' + (order.loyalty?.customer?.tier_color || '#6b7280') + '1a;color:' + (order.loyalty?.customer?.tier_color || '#6b7280')">
                                        <i class="bi" :class="order.loyalty?.customer?.tier_icon"></i>
                                        <span x-text="order.loyalty?.customer?.tier_label"></span>
                                    </span>
                                </div>
                                <div class="loyalty-card__points">
                                    <strong x-text="order.loyalty?.customer?.points_balance"></strong> điểm
                                    <span class="text-muted" x-text="'· ' + (order.loyalty?.customer?.points_value_text || '')"></span>
                                </div>
                            </div>
                            <label class="form-label">Số điểm muốn dùng</label>
                            <input type="number" class="form-control text-end fw-bold" min="0" step="1"
                                   x-model.number="pointsInput" x-ref="pointsInput"
                                   @keydown.enter.prevent="applyPoints()">
                            <div class="d-flex justify-content-between mt-2" style="font-size:13px">
                                <span class="text-muted"
                                      x-text="'Tối thiểu ' + (order.loyalty?.min_redeem || 0) + ' · tối đa ' + (order.loyalty?.customer?.max_redeemable || 0)"></span>
                                <strong x-text="money(pointsInput * (order.loyalty?.points_value || 1000))"></strong>
                            </div>
                            <div class="form-text">
                                1 điểm = <span x-text="money(order.loyalty?.points_value || 1000)"></span>.
                                Điểm chỉ bị trừ khi thanh toán thành công — đơn này dự kiến +
                                <strong x-text="order.loyalty?.preview_earn || 0"></strong> điểm.
                            </div>
                        </div>
                    </template>
                    <div x-show="!order.loyalty?.customer" class="text-muted" style="font-size:14px">
                        Đơn chưa gắn khách hàng thân thiết. Nhập số điện thoại ở nút “Ghi chú” để tích điểm.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-soft" @click="pointsOpen = false">Hủy</button>
                    <button type="button" class="btn btn-soft" x-show="order.points_redeemed" @click="clearPoints()">Bỏ điểm</button>
                    <button type="button" class="btn btn-brand" @click="applyPoints()" :disabled="pointsBusy">
                        <span x-show="!pointsBusy">Áp dụng</span>
                        <span x-show="pointsBusy"><span class="spinner-border spinner-border-sm me-1"></span>Đang lưu…</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Tách đơn: chọn món/số lượng rồi chuyển sang bàn khác hoặc đơn mang về --}}
    <div class="modal fade" :class="{ 'show d-block': splitOpen }" x-show="splitOpen" x-cloak
         style="background:rgba(20,19,18,.5)">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title">
                            <i class="bi bi-scissors me-1"></i> Tách đơn <span x-text="order.code"></span>
                            <span class="text-muted fw-normal" style="font-size:14px" x-show="order.table" x-cloak>
                                · <span x-text="order.table?.name"></span><template x-if="order.table?.area"><span> · <span x-text="order.table.area"></span></span></template>
                            </span>
                        </h5>
                        <div class="text-muted" style="font-size:14px">
                            Chọn món và số lượng cần chuyển sang đơn mới. Đơn hiện tại giữ phần còn lại.
                        </div>
                    </div>
                    <button type="button" class="btn-close" @click="closeSplit()"></button>
                </div>

                <div class="modal-body" x-show="!splitDone">
                    <div x-show="splitTargetMode !== 'even'">
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <div class="section-label mb-0">Món cần tách</div>
                        <button type="button" class="btn btn-soft btn-sm split-select-all"
                                @click="toggleSelectAllSplit()">
                            <i class="bi bi-check2-square me-1"></i>
                            <span x-text="splitAllSelected ? 'Bỏ chọn' : 'Chọn tất cả'"></span>
                        </button>
                    </div>
                    <div class="split-items">
                        <template x-for="item in order.items" :key="item.id">
                            <div class="split-item" :class="{ 'is-picked': splitQty[item.id] > 0, 'has-sent': item.is_sent }">
                                <label class="split-item__check">
                                    <input type="checkbox" :checked="splitQty[item.id] > 0"
                                           @change="toggleSplitItem(item)">
                                </label>
                                <div class="split-item__main">
                                    <div class="cart-item__name">
                                        <span x-text="item.name"></span>
                                        <span class="sent-badge" x-show="item.is_sent"
                                              :title="'Món đã gửi bếp' + (item.sent_for ? ' ' + item.sent_for : '') + ' — tách ra dễ trùng món'">
                                            <i class="bi bi-fire"></i> Đã gửi bếp
                                        </span>
                                    </div>
                                    <div class="cart-item__mods" x-show="item.modifiers_text" x-text="item.modifiers_text"></div>
                                    <div class="cart-item__price" x-text="item.unit_price_text + ' / phần'"></div>
                                </div>
                                <div class="qty-stepper" x-show="splitQty[item.id] > 0">
                                    <button type="button" @click="bumpSplitQty(item, -1)" aria-label="Giảm"><i class="bi bi-dash"></i></button>
                                    <input type="number" class="qty-stepper__input" min="0" step="1"
                                           :max="item.quantity" :value="splitQty[item.id]"
                                           @input="setSplitQty(item, $event.target.value)"
                                           @focus="$event.target.select()"
                                           aria-label="Số lượng tách">
                                    <button type="button" @click="bumpSplitQty(item, 1)" aria-label="Tăng"><i class="bi bi-plus"></i></button>
                                </div>
                                <div class="split-item__sum" x-text="money((Number(splitQty[item.id]) || 0) * Number(item.unit_price))"></div>
                            </div>
                        </template>
                    </div>

                    <div class="split-hint" x-show="!splitSelectedCount">
                        <i class="bi bi-info-circle"></i>
                        <span>Chọn ít nhất 1 món. Không thể tách toàn bộ đơn — dùng Chuyển bàn nếu cần đổi hết.</span>
                    </div>
                    <div class="split-hint split-hint--ok" x-show="splitSelectedCount">
                        <i class="bi bi-check2-circle"></i>
                        <span>
                            Đã chọn <strong x-text="splitSelectedCount"></strong> món ·
                            <strong x-text="money(splitMovingTotal)"></strong>.
                            Còn lại <strong x-text="splitRemainingQty"></strong> phần ở đơn này.
                        </span>
                    </div>

                    {{-- Cảnh báo bếp: món đã gửi dễ bị làm trùng khi tách. --}}
                    <div class="confirm-note confirm-note--warn mt-2" x-show="splitHasSent" x-cloak>
                        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                        <span class="flex-grow-1">
                            Có món <strong>đã gửi bếp</strong> trong phần cần tách. Bếp có thể đã làm đủ số lượng,
                            tách ra dễ bị trùng món. Kiểm tra với bếp trước khi xác nhận.
                        </span>
                        <label class="split-ack">
                            <input type="checkbox" x-model="splitSentAck">
                            <span>Tôi đã kiểm tra, vẫn tách</span>
                        </label>
                    </div>
                    </div>

                    <div class="section-label mt-3">Chuyển tới</div>
                    <div class="pos-tabs split-mode-tabs">
                        <button type="button" class="pos-tab" :class="{ 'is-active': splitTargetMode === 'table' }"
                                @click="splitTargetMode = 'table'">
                            <i class="bi bi-grid-3x3-gap"></i> Bàn khác
                            <span class="pos-tab__count" x-text="splitTables.length"></span>
                        </button>
                        <button type="button" class="pos-tab" :class="{ 'is-active': splitTargetMode === 'takeaway' }"
                                @click="splitTargetMode = 'takeaway'">
                            <i class="bi bi-bag"></i> Mang về
                        </button>
                        <button type="button" class="pos-tab" :class="{ 'is-active': splitTargetMode === 'even' }"
                                @click="splitTargetMode = 'even'">
                            <i class="bi bi-people"></i> Chia đều
                        </button>
                    </div>

                    <div x-show="splitTargetMode === 'table'">
                        <div class="transfer-toolbar">
                            <div class="pos-tabs transfer-tabs">
                                <button type="button" class="pos-tab"
                                        :class="{ 'is-active': splitArea === 'all' }"
                                        @click="splitArea = 'all'">
                                    <i class="bi bi-grid"></i> Tất cả
                                    <span class="pos-tab__count" x-text="splitTables.length"></span>
                                </button>
                                <template x-for="area in transferAreas" :key="area.id">
                                    <button type="button" class="pos-tab"
                                            :class="{ 'is-active': splitArea === area.id }"
                                            @click="splitArea = area.id">
                                        <span x-text="area.name"></span>
                                    </button>
                                </template>
                            </div>
                            <div class="search-field">
                                <i class="bi bi-search"></i>
                                <input type="search" placeholder="Tìm bàn..." x-model="splitSearch">
                            </div>
                        </div>

                        <div class="transfer-grid">
                            <template x-for="t in splitFilteredTables" :key="t.id">
                                <button type="button" class="transfer-card"
                                        :class="{ 'is-selected': splitTableId === t.id }"
                                        @click="splitTableId = t.id">
                                    <div class="transfer-card__top">
                                        <span class="transfer-card__code" x-text="t.code"></span>
                                        <span class="transfer-card__badge badge--available">Trống</span>
                                    </div>
                                    <div class="transfer-card__name" x-text="t.name"></div>
                                    <div class="transfer-card__meta">
                                        <i class="bi bi-person"></i> <span x-text="t.capacity"></span> chỗ
                                        <template x-if="t.area">
                                            <span>· <span x-text="t.area"></span></span>
                                        </template>
                                    </div>
                                    <span class="transfer-card__check" x-show="splitTableId === t.id">
                                        <i class="bi bi-check2-circle"></i>
                                    </span>
                                </button>
                            </template>

                            <div class="empty-state" x-show="!splitFilteredTables.length">
                                <i class="bi bi-search"></i>
                                Không có bàn trống phù hợp.
                            </div>
                        </div>
                    </div>

                    <div x-show="splitTargetMode === 'takeaway'">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Kênh bán</label>
                                <select class="form-select" x-model="splitChannel">
                                    @foreach ($takeawayChannels as $key => $channel)
                                        <option value="{{ $key }}">{{ $channel['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Tên khách <span class="text-muted">(không bắt buộc)</span></label>
                                <input type="text" class="form-control" maxlength="150" x-model="splitCustomerName"
                                       :placeholder="order.customer_name || 'Khách lẻ'">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Số điện thoại</label>
                                <input type="tel" class="form-control" maxlength="30" x-model="splitCustomerPhone">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Ghi chú đơn mới</label>
                                <input type="text" class="form-control" maxlength="500" x-model="splitNote">
                            </div>
                        </div>
                    </div>

                    <div x-show="splitTargetMode === 'even'" x-cloak>
                        <div class="row g-3 align-items-end">
                            <div class="col-md-4">
                                <label class="form-label">Số phần cần chia</label>
                                <input type="number" class="form-control" min="2" max="20" step="1"
                                       x-model.number="splitParts">
                            </div>
                            <div class="col-md-8">
                                <div class="split-hint split-hint--ok mb-0">
                                    <i class="bi bi-people"></i>
                                    <span>
                                        Chia đều <strong>toàn bộ món</strong> thành
                                        <strong x-text="splitPartsValid ? splitParts : '—'"></strong> phần,
                                        tạo <strong x-text="splitPartsValid ? splitParts - 1 : '—'"></strong> đơn mang về.
                                        Đơn hiện tại giữ phần còn lại.
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-body" x-show="splitDone" x-cloak>
                    <div class="transfer-success">
                        <div class="pay-success__icon"><i class="bi bi-check2-circle"></i></div>
                        <h3 class="pay-success__title">Đã tách đơn</h3>
                        <p class="pay-success__sub" x-show="!splitDone?.targets?.length" x-cloak>
                            <strong x-text="splitDone?.moved_count"></strong> món
                            (<strong x-text="splitDone?.moved_total_text"></strong>) đã chuyển sang đơn
                            <strong x-text="splitDone?.target?.code"></strong>
                            <span x-show="splitDone?.target?.table"> · <span x-text="splitDone?.target?.table?.name"></span></span>.
                        </p>
                        <p class="pay-success__sub" x-show="splitDone?.targets?.length" x-cloak>
                            Đã chia <strong x-text="splitDone?.moved_count"></strong> món
                            (<strong x-text="splitDone?.moved_total_text"></strong>) thành
                            <strong x-text="splitDone?.targets?.length"></strong> đơn mang về.
                        </p>

                        <div class="split-done-list" x-show="splitDone?.targets?.length" x-cloak>
                            <template x-for="t in (splitDone?.targets || [])" :key="t.id">
                                <div class="split-done-row">
                                    <div>
                                        <strong x-text="t.code"></strong>
                                        <span class="text-muted" x-text="' · ' + t.total_text"></span>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-soft btn-sm"
                                                @click="window.open(t.kitchen_ticket_url, '_blank')">
                                            <i class="bi bi-printer me-1"></i> In phiếu bếp
                                        </button>
                                        <a class="btn btn-soft btn-sm" :href="t.url">
                                            <i class="bi bi-box-arrow-up-right"></i>
                                        </a>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div class="d-flex justify-content-center gap-2 flex-wrap">
                            <button type="button" class="btn btn-soft" @click="closeSplit()">
                                <i class="bi bi-arrow-left me-1"></i> Ở lại đơn này
                            </button>
                            <button type="button" class="btn btn-soft" x-show="splitDone?.target_kitchen_ticket_url" x-cloak
                                    @click="window.open(splitDone?.target_kitchen_ticket_url, '_blank')">
                                <i class="bi bi-printer me-1"></i> In phiếu bếp
                            </button>
                            <a class="btn btn-brand" :href="splitDone?.target_url" x-show="splitDone?.target_url" x-cloak>
                                <i class="bi bi-box-arrow-up-right me-1"></i> Mở đơn vừa tách
                            </a>
                        </div>
                    </div>
                </div>

                <div class="modal-footer" x-show="!splitDone">
                    <div class="me-auto transfer-foot transfer-foot--inline" x-show="splitTargetMode === 'table' && splitTarget">
                        <i class="bi bi-info-circle"></i>
                        <span>Chuyển sang</span> <strong x-text="splitTarget?.name"></strong>
                    </div>
                    <button type="button" class="btn btn-soft" @click="closeSplit()">Hủy</button>
                    <button type="button" class="btn btn-brand px-4" @click="confirmSplit()"
                            :disabled="!splitCanConfirm">
                        <template x-if="!splitBusy">
                            <span><i class="bi bi-scissors me-1"></i>
                                <span x-text="splitTargetMode === 'even' ? 'Chia ' + (splitPartsValid ? splitParts : '') + ' phần' : 'Xác nhận tách'"></span>
                            </span>
                        </template>
                        <template x-if="splitBusy">
                            <span><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Đang tách...</span>
                        </template>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Gộp đơn: chuyển toàn bộ món của đơn khác vào đơn hiện tại --}}
    <div class="modal fade" :class="{ 'show d-block': mergeOpen }" x-show="mergeOpen" x-cloak
         style="background:rgba(20,19,18,.5)">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title"><i class="bi bi-intersect me-1"></i> Gộp đơn vào <span x-text="order.code"></span></h5>
                        <div class="text-muted" style="font-size:14px">
                            Chọn đơn đang mở cần gộp. Toàn bộ món sẽ chuyển sang đơn này, đơn nguồn đóng lại.
                        </div>
                    </div>
                    <button type="button" class="btn-close" @click="closeMerge()"></button>
                </div>
                <div class="modal-body" x-show="!mergeDone">
                    <div class="transfer-toolbar flex-wrap">
                        <div class="pos-tabs merge-scope-tabs">
                            <button type="button" class="pos-tab" :class="{ 'is-active': mergeScope === 'today' }"
                                    @click="mergeScope = 'today'">
                                <i class="bi bi-sun"></i> Hôm nay / ca này
                                <span class="pos-tab__count" x-text="mergeCandidates.filter((c) => c.is_today || c.in_shift).length"></span>
                            </button>
                            <button type="button" class="pos-tab" :class="{ 'is-active': mergeScope === 'all' }"
                                    @click="mergeScope = 'all'">
                                <i class="bi bi-collection"></i> Tất cả
                                <span class="pos-tab__count" x-text="mergeCandidates.length"></span>
                            </button>
                        </div>
                        <div class="search-field flex-grow-1">
                            <i class="bi bi-search"></i>
                            <input type="search" placeholder="Tìm theo mã đơn, tên bàn, kênh..." x-model="mergeSearch">
                        </div>
                    </div>

                    {{-- Đơn bỏ quên quá 24h: cảnh báo + đóng hàng loạt. --}}
                    <div class="confirm-note confirm-note--warn mt-2" x-show="mergeStaleOrders.length" x-cloak>
                        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                        <span class="flex-grow-1">
                            Có <strong x-text="mergeStaleOrders.length"></strong> đơn mở quá 24h (thường là đơn bỏ quên).
                            Nên đóng để danh sách gộp không bị nhiễu. Đơn đã gửi bếp sẽ được bỏ qua.
                        </span>
                        <button type="button" class="btn btn-soft btn-sm" @click="closeStaleOrders()"
                                :disabled="staleCloseBusy">
                            <span class="spinner-border spinner-border-sm me-1" x-show="staleCloseBusy" aria-hidden="true"></span>
                            <i class="bi bi-x-circle me-1" x-show="!staleCloseBusy"></i> Đóng đơn quá 24h
                        </button>
                    </div>

                    <div class="merge-list">
                        <template x-for="c in mergeFiltered" :key="c.id">
                            <button type="button" class="merge-card"
                                    :class="{ 'is-selected': mergeSelectedIds.includes(c.id), 'is-stale': c.is_stale }"
                                    @click="toggleMerge(c.id)">
                                <div class="cart-item__avatar" x-text="c.code.slice(-2)"></div>
                                <div class="merge-card__main">
                                    <div class="open-order__code">
                                        <span x-text="c.code"></span>
                                        <span class="sent-badge sent-badge--muted" x-show="c.is_stale">
                                            <i class="bi bi-clock-history"></i> Quá 24h
                                        </span>
                                    </div>
                                    <div class="merge-card__meta">
                                        <span x-text="c.table ? c.table + (c.table_area ? ' · ' + c.table_area : '') : c.type_label"></span>
                                        <span class="channel-chip channel-chip--sm"
                                              :class="c.is_online ? 'channel-chip--online' : 'channel-chip--offline'"
                                              x-text="c.channel_label"></span>
                                    </div>
                                    <div class="open-order__meta">
                                        <span x-text="c.item_count + ' món'"></span> ·
                                        <span x-text="c.opened_for"></span>
                                    </div>
                                </div>
                                <div class="open-order__total" x-text="c.total_text"></div>
                                <span class="transfer-card__check" x-show="mergeSelectedIds.includes(c.id)">
                                    <i class="bi bi-check2-circle"></i>
                                </span>
                            </button>
                        </template>

                        <div class="empty-state" x-show="!mergeFiltered.length">
                            <i class="bi bi-intersect"></i>
                            <span x-show="mergeScope === 'today'">Không có đơn hôm nay/ca này để gộp.</span>
                            <span x-show="mergeScope === 'all'">Không có đơn đang mở nào khác để gộp.</span>
                        </div>
                    </div>

                    <div class="confirm-note confirm-note--warn" x-show="mergeSelectedIds.length">
                        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                        <span>
                            Toàn bộ món của
                            <strong x-text="mergeSelectedIds.length"></strong> đơn
                            (<strong x-text="mergeSelectedItemCount"></strong> món) sẽ chuyển sang đơn này.
                            Đơn nguồn đóng ở trạng thái <strong>Đã gộp đơn</strong> và bàn được trả trống.
                            <span x-show="mergeSelectedIds.length === 1">Nhầm thì bấm <strong>Hoàn tác</strong> trong 10 phút.</span>
                        </span>
                    </div>
                </div>

                {{-- Kết quả gộp: giữ modal mở để hoàn tác ngay. --}}
                <div class="modal-body" x-show="mergeDone" x-cloak>
                    <div class="transfer-success">
                        <div class="pay-success__icon"><i class="bi bi-check2-circle"></i></div>
                        <h3 class="pay-success__title">Đã gộp đơn</h3>
                        <p class="pay-success__sub" x-show="!mergeDone?.sources?.length" x-cloak>
                            <strong x-text="mergeDone?.moved_count"></strong> món
                            (<strong x-text="mergeDone?.moved_total_text"></strong>) từ
                            <strong x-text="mergeDone?.source?.code"></strong> đã sang đơn này.
                        </p>
                        <p class="pay-success__sub" x-show="mergeDone?.sources?.length" x-cloak>
                            Đã gộp <strong x-text="mergeDone?.sources?.length"></strong> đơn
                            (<strong x-text="mergeDone?.moved_count"></strong> món,
                            <strong x-text="mergeDone?.moved_total_text"></strong>) vào đơn này.
                        </p>
                        <div class="split-done-list" x-show="mergeDone?.sources?.length" x-cloak>
                            <template x-for="s in (mergeDone?.sources || [])" :key="s.id">
                                <div class="split-done-row">
                                    <strong x-text="s.code"></strong>
                                    <span class="text-muted" x-text="s.table ? ' · ' + s.table : ''"></span>
                                </div>
                            </template>
                        </div>
                        <div class="confirm-note mb-3" x-show="mergeDone?.sources?.length === 1">
                            <i class="bi bi-info-circle" aria-hidden="true"></i>
                            <span>Gộp nhầm? Bấm <strong>Hoàn tác gộp</strong> trong 10 phút để trả món về đơn nguồn.</span>
                        </div>
                        <div class="d-flex justify-content-center gap-2 flex-wrap">
                            <button type="button" class="btn btn-soft" @click="closeMerge()">
                                <i class="bi bi-check2 me-1"></i> Xong
                            </button>
                            <button type="button" class="btn btn-soft btn-soft--warn" @click="undoMerge()"
                                    :disabled="mergeBusy" x-show="mergeDone?.sources?.length === 1">
                                <span class="spinner-border spinner-border-sm me-1" x-show="mergeBusy" aria-hidden="true"></span>
                                <i class="bi bi-arrow-counterclockwise me-1" x-show="!mergeBusy"></i> Hoàn tác gộp
                            </button>
                        </div>
                    </div>
                </div>
                <div class="modal-footer" x-show="!mergeDone">
                    <div class="me-auto transfer-foot transfer-foot--inline" x-show="mergeSelectedIds.length">
                        <i class="bi bi-arrow-down-left-circle"></i>
                        <strong x-text="mergeSelectedIds.length"></strong> <span>đơn →</span> <strong x-text="order.code"></strong>
                    </div>
                    <button type="button" class="btn btn-soft" @click="closeMerge()">Hủy</button>
                    <button type="button" class="btn btn-brand px-4" @click="confirmMerge()"
                            :disabled="mergeBusy || !mergeSelectedIds.length">
                        <template x-if="!mergeBusy">
                            <span><i class="bi bi-intersect me-1"></i> Gộp <span x-text="mergeSelectedIds.length || ''"></span> đơn</span>
                        </template>
                        <template x-if="mergeBusy">
                            <span><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Đang gộp...</span>
                        </template>
                    </button>
                </div>
            </div>
        </div>
    </div>

    @include('layouts.partials.pos-shortcuts')
</div>
@endsection

@push('scripts')
@if ($vietQr ?? null)
<script src="{{ asset('assets/js/qrcode.js') }}?v={{ filemtime(public_path('assets/js/qrcode.js')) }}"></script>
<script src="{{ asset('assets/js/vietqr.js') }}?v={{ filemtime(public_path('assets/js/vietqr.js')) }}"></script>
@endif
<script type="application/json" id="posOrderData">
{!! json_encode([
    'order' => $orderPayload,
    'catalog' => $catalog,
    'tables' => $transferTables,
    'transferAreas' => $transferAreas,
    'mergeCandidates' => $mergeCandidates,
    'mergeStaleCount' => $mergeStaleCount,
    'checkoutBlocked' => ! $checkoutShift,
    'vietqr' => $vietQr ?? null,
    'routes' => [
        'pos' => route('order.pos'),
        'edit' => route('order.edit', ['order' => '__ID__']),
        'data' => route('order.data', $order),
        'items' => route('order.items.store', $order),
        'item' => route('order.items.update', ['order' => $order, 'item' => '__ID__']),
        'itemDelete' => route('order.items.destroy', ['order' => $order, 'item' => '__ID__']),
        'discount' => route('order.discount', $order),
        'promotions' => route('order.promotions', $order),
        'note' => route('order.note', $order),
        'points' => route('order.points.apply', $order),
        'customerSearch' => route('customers.search'),
        'transfer' => route('order.transfer', $order),
        'split' => route('order.split', $order),
        'merge' => route('order.merge', $order),
        'undoMerge' => route('order.merge.undo', $order),
        'staleClose' => route('order.stale.close'),
        'confirm' => route('order.confirm', $order),
        'checkout' => route('order.checkout', $order),
        'receipt' => route('order.receipt', ['order' => $order, 'auto' => 1]),
        'prebill' => route('order.receipt', ['order' => $order, 'prebill' => 1, 'auto' => 1]),
        'kitchenTicket' => route('order.kitchen.ticket', ['order' => $order, 'auto' => 1]),
        'labels' => route('order.labels', ['order' => $order, 'auto' => 1]),
        'cancel' => route('order.cancel', $order),
    ],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
</script>
<script src="{{ asset('assets/js/pos.js') }}?v={{ filemtime(public_path('assets/js/pos.js')) }}"></script>
@endpush
