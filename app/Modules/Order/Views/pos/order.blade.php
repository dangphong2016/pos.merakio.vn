@extends('layouts.pos')

@section('title', 'Đơn ' . $order->code)

@section('content')
<div class="order-shell" x-data="posOrder()" x-init="init()">
    <main class="order-main">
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
                    <span class="chip"><i class="bi bi-person"></i> <span x-text="order.customer_name || 'Khách lẻ'"></span></span>
                    <span class="chip"><i class="bi bi-clock"></i> <span x-text="order.opened_for"></span></span>
                </div>
            </div>
            <div class="ms-auto d-flex align-items-center gap-2">
                <template x-if="order.table">
                    <button class="btn btn-soft" type="button" @click="openTransfer()">
                        <i class="bi bi-arrow-left-right me-1"></i> Chuyển bàn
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
                <input type="search" placeholder="Tìm món theo tên..." x-model="search">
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
                Không tìm thấy món phù hợp.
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
                <div class="cart-item">
                    <div class="cart-item__avatar" x-text="initials(item.name)"></div>
                    <div class="cart-item__main">
                        <div class="cart-item__name" x-text="item.name"></div>
                        <div class="cart-item__mods" x-show="item.modifiers_text" x-text="item.modifiers_text"></div>
                        <div class="cart-item__price" x-text="item.unit_price_text + ' / phần'"></div>
                        <div class="d-flex align-items-center gap-2 mt-1">
                            <div class="qty-stepper">
                                <button type="button" @click="adjust(item, -1)" aria-label="Giảm"><i class="bi bi-dash"></i></button>
                                <span x-text="item.quantity"></span>
                                <button type="button" @click="adjust(item, 1)" aria-label="Tăng"><i class="bi bi-plus"></i></button>
                            </div>
                            <button class="icon-btn" type="button" @click="editItemNote(item)" title="Ghi chú món">
                                <i class="bi bi-chat-left-text"></i>
                            </button>
                        </div>
                        <div class="cart-item__note" x-show="item.note" x-text="'“' + item.note + '”'"></div>
                    </div>
                    <div class="d-flex flex-column align-items-end justify-content-between">
                        <button class="icon-btn" type="button" @click="removeItem(item)" title="Xóa món">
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
            <div class="summary-row summary-row--total">
                <span>Khách phải trả</span>
                <strong x-text="order.total_text"></strong>
            </div>
        </div>

        <div class="cart-actions">
            <button type="button" class="btn btn-soft" @click="confirmOrder()" :disabled="busy || !order.items.length || !order.items.some(i => !i.is_sent)">
                <i class="bi bi-send me-1"></i> Gửi bếp / tạm tính
            </button>
            <button type="button" class="btn btn-checkout" @click="openPayment()" :disabled="busy || !order.items.length">
                <i class="bi bi-cash-coin me-1"></i> Thanh toán
                <span x-text="order.total_text"></span>
            </button>
            <button type="button" class="btn btn-ghost btn-sm" @click="cancelOrder()" :disabled="busy">
                <i class="bi bi-x-circle me-1"></i> Hủy đơn
            </button>
        </div>
    </aside>

    {{-- Product picker: variant + modifiers --}}
    <div class="modal fade" :class="{ 'show d-block': !!pickedProduct }" x-show="pickedProduct" x-cloak
         style="background:rgba(20,19,18,.5)">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title mb-0" x-text="pickedProduct?.name"></h5>
                        <div class="text-muted" style="font-size:12px">Chọn phân loại và tuỳ chọn cho món</div>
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
                        <div class="text-muted" style="font-size:11.5px">Giá / phần</div>
                        <div class="picker-total" x-text="pickedUnitPriceText"></div>
                    </div>
                    <button type="button" class="btn btn-soft" @click="pickedProduct = null">Huỷ</button>
                    <button type="button" class="btn btn-brand px-4" @click="addPicked()" :disabled="!pickedVariant">
                        <i class="bi bi-plus-lg me-1"></i> Thêm vào đơn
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
                            <input type="number" class="form-control text-end fw-bold" min="0" step="1000"
                                   x-model.number="paidAmount" style="font-size:20px">
                            <div class="quick-cash">
                                <template x-for="amount in quickAmounts" :key="amount">
                                    <button type="button" @click="paidAmount = amount" x-text="money(amount)"></button>
                                </template>
                            </div>
                            <div class="change-line">
                                <span>Tiền thừa trả khách</span>
                                <span x-text="money(Math.max(0, paidAmount - order.total))"></span>
                            </div>
                        </div>
                    </template>

                    <template x-if="payMethod === 'transfer'">
                        <div class="text-center py-3">
                            <i class="bi bi-qr-code" style="font-size:64px;color:var(--pos-brand)"></i>
                            <div class="text-muted mt-2" style="font-size:13px">
                                Quét mã QR tại quầy để nhận <strong x-text="order.total_text"></strong>
                            </div>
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
                        <button type="button" class="btn btn-soft w-100 mt-2" @click="finishPayment()">
                            <i class="bi bi-grid-3x3-gap me-1"></i> Về sơ đồ bàn
                        </button>
                    </div>
                </div>
                <div class="modal-footer" x-show="!paidResult">
                    <button type="button" class="btn btn-soft" @click="paymentOpen = false">Hủy</button>
                    <button type="button" class="btn btn-checkout px-4" @click="submitPayment()" :disabled="paying">
                        <i class="bi bi-check2-circle me-1"></i> Hoàn tất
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

    {{-- Transfer table --}}
    <div class="modal fade" :class="{ 'show d-block': transferOpen }" x-show="transferOpen" x-cloak
         style="background:rgba(20,19,18,.5)">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title"><i class="bi bi-arrow-left-right me-1"></i> Chuyển bàn</h5>
                        <div class="text-muted" style="font-size:12px">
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
</div>
@endsection

@push('scripts')
<script type="application/json" id="posOrderData">
{!! json_encode([
    'order' => $orderPayload,
    'catalog' => $catalog,
    'tables' => $transferTables,
    'transferAreas' => $transferAreas,
    'routes' => [
        'pos' => route('order.pos'),
        'data' => route('order.data', $order),
        'items' => route('order.items.store', $order),
        'item' => route('order.items.update', ['order' => $order, 'item' => '__ID__']),
        'itemDelete' => route('order.items.destroy', ['order' => $order, 'item' => '__ID__']),
        'discount' => route('order.discount', $order),
        'note' => route('order.note', $order),
        'transfer' => route('order.transfer', $order),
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
