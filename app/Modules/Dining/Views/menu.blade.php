@extends('dining::layouts.public')

@section('title', 'Thực đơn · '.$table->name)

@section('content')
@php
    $openItems = $openOrder
        ? $openOrder->items->map(fn ($item) => [
            'id' => $item->id,
            'name' => $item->name,
            'quantity' => (float) $item->quantity,
            'line_total_text' => vnd($item->line_total),
            'note' => $item->note,
            'modifiers_text' => $item->modifiers->map(fn ($m) => $m->name)->implode(' · '),
            'sent' => $item->isSentToKitchen(),
        ])->values()
        : [];

    $menuConfig = [
        'table' => [
            'name' => $table->name,
            'code' => $table->table_code,
            'area' => $table->area?->name,
        ],
        'catalog' => $catalog,
        'routes' => [
            'order' => route('dining.menu.order', ['token' => $table->qr_token]),
            'show' => route('dining.menu.show', ['token' => $table->qr_token]),
        ],
        'csrf' => csrf_token(),
        'closed' => $closed,
    ];
@endphp

<div class="menu-app" x-data="menuApp(window.__MENU__)" x-cloak :class="{ 'has-cart': cartCount > 0 }">
    <header class="menu-hero">
        <div class="menu-hero__brand">
            <span class="menu-hero__logo"><i class="bi bi-cup-hot-fill"></i></span>
            <div>
                <div class="menu-hero__shop">{{ $restaurant }}</div>
                <div class="menu-hero__tagline">Thực đơn gọi món tại bàn</div>
            </div>
        </div>

        <div class="menu-hero__table">
            <span class="menu-hero__tablelabel">Bàn của bạn</span>
            <strong>{{ $table->name }}</strong>
            <span class="menu-hero__area">
                {{ $table->table_code }}@if ($table->area) · {{ $table->area->name }}@endif
            </span>
        </div>
    </header>

    @if (session('order_sent'))
        <div class="menu-flash menu-flash--ok">
            <i class="bi bi-check2-circle"></i>
            <div>
                <strong>Đã gửi {{ session('order_sent')['item_count'] }} món</strong>
                <div>Mã đơn {{ session('order_sent')['code'] }} · {{ session('order_sent')['total_text'] }}. Nhân viên sẽ phục vụ tại bàn.</div>
            </div>
        </div>
    @endif

    @if ($closed)
        <main class="menu-main">
            <section class="menu-closed">
                <div class="menu-closed__icon"><i class="bi bi-cup-hot"></i></div>
                <h1>Bàn này tạm ngưng phục vụ</h1>
                <p>Vui lòng gọi nhân viên để được hỗ trợ hoặc chuyển sang bàn khác.</p>
            </section>
        </main>
    @else
        <main class="menu-main">
            @if ($openOrder)
                <section class="menu-current" x-data="{ open: false }">
                    <button type="button" class="menu-current__head" @click="open = !open" :aria-expanded="open">
                        <span class="menu-current__icon"><i class="bi bi-receipt"></i></span>
                        <span class="menu-current__text">
                            <strong>Đơn hiện tại của bàn</strong>
                            <span>{{ $openOrder->code }} · {{ $openItems->count() }} món · {{ vnd($openOrder->total) }}</span>
                        </span>
                        <i class="bi" :class="open ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
                    </button>

                    <div class="menu-current__body" x-show="open" x-transition>
                        <ul class="menu-current__list">
                            @foreach ($openItems as $item)
                                <li>
                                    <span class="menu-current__qty">{{ (int) $item['quantity'] }}×</span>
                                    <span class="menu-current__name">
                                        {{ $item['name'] }}
                                        @if ($item['modifiers_text'] !== '')
                                            <small>{{ $item['modifiers_text'] }}</small>
                                        @endif
                                        @if ($item['note'])
                                            <small class="menu-current__note">* {{ $item['note'] }}</small>
                                        @endif
                                    </span>
                                    <span class="menu-current__price">{{ $item['line_total_text'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <div class="menu-current__foot">
                            <span>Tạm tính</span>
                            <strong>{{ vnd($openOrder->total) }}</strong>
                        </div>
                        <p class="menu-current__hint">
                            <i class="bi bi-info-circle"></i>
                            Đây là các món bàn đã gọi. Bạn có thể gọi thêm bên dưới — món mới sẽ cộng vào cùng đơn.
                        </p>
                    </div>
                </section>
            @endif

            <div class="menu-toolbar">
                <label class="menu-search">
                    <i class="bi bi-search"></i>
                    <input type="search" x-model="search" placeholder="Tìm món…" aria-label="Tìm món">
                    <button type="button" class="menu-search__clear" x-show="search" @click="search = ''" aria-label="Xóa tìm kiếm">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </label>

                <div class="menu-cats">
                    <template x-for="cat in categories" :key="cat.id">
                        <button type="button" class="menu-cat" :class="{ 'is-active': activeCat === cat.id }"
                                @click="jumpTo(cat.id)">
                            <span x-text="cat.name"></span>
                        </button>
                    </template>
                </div>
            </div>

            <template x-for="cat in filteredCategories" :key="cat.id">
                <section class="menu-section" :id="'cat-' + cat.id" :data-cat="cat.id">
                    <header class="menu-section__head">
                        <h2 x-text="cat.name"></h2>
                        <span x-text="cat.products.length + ' món'"></span>
                    </header>

                    <div class="menu-grid">
                        <template x-for="product in cat.products" :key="product.id">
                            <article class="menu-card" @click="openProduct(product)">
                                <div class="menu-card__thumb">
                                    <template x-if="product.image">
                                        <img :src="product.image" :alt="product.name" loading="lazy" x-on:error="$el.remove()">
                                    </template>
                                    <span class="menu-card__ph"><i class="bi bi-cup-straw"></i></span>
                                </div>
                                <div class="menu-card__body">
                                    <h3 class="menu-card__name" x-text="product.name"></h3>
                                    <p class="menu-card__desc" x-show="product.description" x-text="product.description"></p>
                                    <div class="menu-card__foot">
                                        <div>
                                            <div class="menu-card__price" x-text="priceLabel(product)"></div>
                                            <div class="menu-card__variants" x-show="product.variants.length > 1">
                                                <span x-text="product.variants.length + ' lựa chọn'"></span>
                                            </div>
                                        </div>
                                        <span class="menu-card__add"><i class="bi bi-plus-lg"></i></span>
                                    </div>
                                </div>
                            </article>
                        </template>
                    </div>
                </section>
            </template>

            <div class="menu-empty" x-show="filteredCategories.length === 0">
                <i class="bi bi-search"></i>
                <p>Không tìm thấy món phù hợp. Thử từ khóa khác nhé.</p>
            </div>

            <p class="menu-footnote">
                Giá đã bao gồm thuế. Vui lòng thanh toán tại quầy sau khi dùng xong.
            </p>
        </main>

        {{-- Cart bar --}}
        <div class="menu-cartbar" x-show="cartCount > 0" x-transition>
            <button type="button" class="menu-cartbar__btn" @click="cartOpen = true">
                <span class="menu-cartbar__badge" x-text="cartCount"></span>
                <span class="menu-cartbar__label"><i class="bi bi-bag-check"></i> Xem giỏ món</span>
                <span class="menu-cartbar__total" x-text="money(cartTotal)"></span>
            </button>
        </div>

        {{-- Product sheet --}}
        <div class="menu-sheet" x-show="sheetOpen" x-transition.opacity @keydown.escape.window="closeSheet()">
            <div class="menu-sheet__backdrop" @click="closeSheet()"></div>
            <div class="menu-sheet__panel" role="dialog" aria-modal="true" :aria-label="activeProduct ? activeProduct.name : 'Chọn món'">
                <template x-if="activeProduct">
                    <div class="menu-sheet__body">
                        <header class="menu-sheet__head">
                            <div>
                                <h2 x-text="activeProduct.name"></h2>
                                <p x-text="activeProduct.description" x-show="activeProduct.description"></p>
                            </div>
                            <button type="button" class="menu-sheet__close" @click="closeSheet()" aria-label="Đóng">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </header>

                        <div class="menu-sheet__scroll">
                            <div class="menu-group" x-show="activeProduct.variants.length > 1">
                                <div class="menu-group__head">
                                    <h3>Chọn cỡ / loại</h3>
                                    <span class="menu-group__rule">Bắt buộc</span>
                                </div>
                                <div class="menu-options">
                                    <template x-for="variant in activeProduct.variants" :key="variant.id">
                                        <button type="button" class="menu-option"
                                                :class="{ 'is-active': form.variantId === variant.id }"
                                                @click="form.variantId = variant.id">
                                            <span x-text="variant.name"></span>
                                            <strong x-text="money(variant.price)"></strong>
                                        </button>
                                    </template>
                                </div>
                            </div>

                            <div class="menu-group" x-show="form.variantName && activeProduct.variants.length === 1">
                                <div class="menu-group__head">
                                    <h3>Loại</h3>
                                </div>
                                <div class="menu-options">
                                    <span class="menu-option is-active is-static" x-text="form.variantName"></span>
                                </div>
                            </div>

                            <template x-for="group in activeProduct.modifier_groups" :key="group.id">
                                <div class="menu-group">
                                    <div class="menu-group__head">
                                        <h3 x-text="group.name"></h3>
                                        <span class="menu-group__rule" x-text="groupRule(group)"></span>
                                    </div>
                                    <div class="menu-options">
                                        <template x-for="modifier in group.modifiers" :key="modifier.id">
                                            <button type="button" class="menu-option"
                                                    :class="{ 'is-active': isPicked(modifier.id) }"
                                                    @click="toggleModifier(group, modifier)">
                                                <span x-text="modifier.name"></span>
                                                <strong x-text="modifier.price > 0 ? '+' + money(modifier.price) : 'Miễn phí'"></strong>
                                                <span class="menu-option__check"><i class="bi bi-check-lg"></i></span>
                                            </button>
                                        </template>
                                    </div>
                                    <p class="menu-group__warn" x-show="groupMissing(group)">
                                        <i class="bi bi-exclamation-circle"></i>
                                        <span x-text="groupMissing(group)"></span>
                                    </p>
                                </div>
                            </template>

                            <div class="menu-group">
                                <div class="menu-group__head"><h3>Ghi chú cho món</h3></div>
                                <textarea class="menu-textarea" rows="2" maxlength="200"
                                          placeholder="VD: ít đá, ít đường, không trân châu…"
                                          x-model="form.note"></textarea>
                            </div>
                        </div>

                        <footer class="menu-sheet__foot">
                            <div class="menu-qty">
                                <button type="button" @click="form.quantity = Math.max(1, form.quantity - 1)" aria-label="Giảm">
                                    <i class="bi bi-dash-lg"></i>
                                </button>
                                <span x-text="form.quantity"></span>
                                <button type="button" @click="form.quantity = Math.min(20, form.quantity + 1)" aria-label="Tăng">
                                    <i class="bi bi-plus-lg"></i>
                                </button>
                            </div>
                            <button type="button" class="menu-addbtn" :disabled="!canAdd" @click="addFromSheet()">
                                <span>Thêm vào giỏ</span>
                                <strong x-text="money(sheetTotal)"></strong>
                            </button>
                        </footer>
                    </div>
                </template>
            </div>
        </div>

        {{-- Cart sheet --}}
        <div class="menu-sheet" x-show="cartOpen" x-transition.opacity @keydown.escape.window="cartOpen = false">
            <div class="menu-sheet__backdrop" @click="cartOpen = false"></div>
            <div class="menu-sheet__panel menu-sheet__panel--cart" role="dialog" aria-modal="true" aria-label="Giỏ món">
                <div class="menu-sheet__body">
                    <header class="menu-sheet__head">
                        <div>
                            <h2>Giỏ món của bạn</h2>
                            <p>Kiểm tra lại trước khi gửi xuống quầy.</p>
                        </div>
                        <button type="button" class="menu-sheet__close" @click="cartOpen = false" aria-label="Đóng">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </header>

                    <div class="menu-sheet__scroll">
                        <div class="menu-cart-empty" x-show="cart.length === 0">
                            <i class="bi bi-bag"></i>
                            <p>Giỏ đang trống. Chọn món trong thực đơn nhé.</p>
                        </div>

                        <ul class="menu-lines" x-show="cart.length > 0">
                            <template x-for="(line, index) in cart" :key="line.key">
                                <li class="menu-line">
                                    <div class="menu-line__body">
                                        <div class="menu-line__name" x-text="line.name"></div>
                                        <div class="menu-line__mods" x-show="line.modifiersText" x-text="line.modifiersText"></div>
                                        <div class="menu-line__note" x-show="line.note" x-text="'* ' + line.note"></div>
                                        <div class="menu-line__price" x-text="money(line.unitPrice) + ' / phần'"></div>
                                    </div>
                                    <div class="menu-line__side">
                                        <div class="menu-qty menu-qty--sm">
                                            <button type="button" @click="changeQty(index, -1)" aria-label="Giảm">
                                                <i class="bi bi-dash-lg"></i>
                                            </button>
                                            <span x-text="line.quantity"></span>
                                            <button type="button" @click="changeQty(index, 1)" aria-label="Tăng">
                                                <i class="bi bi-plus-lg"></i>
                                            </button>
                                        </div>
                                        <button type="button" class="menu-line__remove" @click="cart.splice(index, 1)" aria-label="Xóa món">
                                            <i class="bi bi-trash3"></i>
                                        </button>
                                    </div>
                                </li>
                            </template>
                        </ul>

                        <div class="menu-group" x-show="cart.length > 0">
                            <div class="menu-group__head"><h3>Tên của bạn <span class="menu-optional">(không bắt buộc)</span></h3></div>
                            <input type="text" class="menu-input" maxlength="100" x-model="customerName" placeholder="VD: Chị Lan">
                        </div>

                        <div class="menu-group" x-show="cart.length > 0">
                            <div class="menu-group__head"><h3>Ghi chú cho quầy</h3></div>
                            <textarea class="menu-textarea" rows="2" maxlength="300"
                                      placeholder="VD: phục vụ sau 15 phút, xin thêm ống hút…"
                                      x-model="orderNote"></textarea>
                        </div>

                        <p class="menu-error" x-show="error" x-text="error"></p>
                    </div>

                    <footer class="menu-sheet__foot menu-sheet__foot--stack">
                        <div class="menu-totalrow">
                            <span>Tạm tính (<span x-text="cartCount"></span> món)</span>
                            <strong x-text="money(cartTotal)"></strong>
                        </div>
                        <button type="button" class="menu-sendbtn" :disabled="submitting || cart.length === 0" @click="submit()">
                            <template x-if="!submitting">
                                <span><i class="bi bi-send-check"></i> Gửi đơn tới quầy</span>
                            </template>
                            <template x-if="submitting">
                                <span><span class="menu-spinner"></span> Đang gửi…</span>
                            </template>
                        </button>
                        <p class="menu-sheet__hint">Nhân viên sẽ xác nhận và phục vụ. Thanh toán tại quầy sau khi dùng xong.</p>
                    </footer>
                </div>
            </div>
        </div>

        {{-- Success overlay --}}
        <div class="menu-sheet menu-sheet--success" x-show="success" x-transition.opacity>
            <div class="menu-sheet__backdrop"></div>
            <div class="menu-success">
                <div class="menu-success__icon"><i class="bi bi-check2-circle"></i></div>
                <h2>Đã gửi đơn!</h2>
                <p class="menu-success__code">
                    Mã đơn <strong x-text="success && success.code"></strong> · Bàn <span x-text="table.name"></span>
                </p>
                <div class="menu-success__total">
                    <span x-text="success ? success.item_count : 0"></span> món ·
                    <strong x-text="success && success.total_text"></strong>
                </div>
                <p class="menu-success__hint">Nhân viên đã nhận đơn và sẽ phục vụ tại bàn. Bạn có thể gọi thêm bất cứ lúc nào.</p>
                <div class="menu-success__actions">
                    <button type="button" class="menu-sendbtn" @click="reload()">
                        <i class="bi bi-arrow-repeat"></i> Xem đơn &amp; gọi thêm
                    </button>
                    <button type="button" class="menu-ghostbtn" @click="success = null">Đóng</button>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection

@section('menu-data')
{!! json_encode($menuConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
@endsection
