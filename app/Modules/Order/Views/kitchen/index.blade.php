@extends('layouts.pos')

@section('title', 'Màn hình bếp')

@push('head')
<style>
    .kds-page { padding: 16px 18px 24px; }
    .kds-head { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
    .kds-title { font-size: 22px; font-weight: 800; margin: 0; letter-spacing: -.3px; }
    .kds-sub { color: var(--pos-muted); font-size: 12.5px; margin: 2px 0 0; }
    .kds-stats { display: flex; gap: 8px; margin-left: auto; flex-wrap: wrap; }
    .kds-stat { display: flex; align-items: center; gap: 8px; background: #fff; border: 1px solid var(--pos-line); border-radius: 12px; padding: 7px 12px; font-weight: 700; font-size: 13px; box-shadow: var(--pos-shadow-sm); }
    .kds-stat b { font-size: 18px; }
    .kds-stat--queued b { color: #b45309; }
    .kds-stat--making b { color: #4f46e5; }
    .kds-stat--ready b { color: #0b7a44; }
    .kds-board { display: grid; grid-template-columns: repeat(3, minmax(260px, 1fr)); gap: 14px; align-items: start; }
    .kds-col { background: var(--pos-surface-2); border: 1px solid var(--pos-line); border-radius: 16px; padding: 10px; min-height: 200px; }
    .kds-col__head { display: flex; align-items: center; justify-content: space-between; padding: 4px 6px 10px; font-weight: 800; font-size: 13px; text-transform: uppercase; letter-spacing: .6px; }
    .kds-col__head span.count { background: #fff; border: 1px solid var(--pos-line); border-radius: 999px; padding: 1px 9px; font-size: 12px; }
    .kds-col--queued .kds-col__head { color: #b45309; }
    .kds-col--making .kds-col__head { color: #4f46e5; }
    .kds-col--ready .kds-col__head { color: #0b7a44; }
    .kds-order { background: #fff; border: 1px solid var(--pos-line); border-radius: 14px; margin-bottom: 10px; box-shadow: var(--pos-shadow-sm); overflow: hidden; }
    .kds-order--late { border-color: #fca5a5; box-shadow: 0 0 0 2px #fee2e2; }
    .kds-order__head { display: flex; align-items: center; gap: 8px; padding: 9px 10px; border-bottom: 1px dashed var(--pos-line); background: #fffdfa; }
    .kds-order__code { font-weight: 800; font-size: 14px; }
    .kds-order__place { font-size: 11.5px; color: var(--pos-muted); }
    .kds-order__age { margin-left: auto; font-size: 11.5px; font-weight: 700; color: var(--pos-muted); }
    .kds-item { padding: 9px 10px; border-bottom: 1px dashed #f1ece4; }
    .kds-item:last-child { border-bottom: 0; }
    .kds-item__top { display: flex; align-items: flex-start; gap: 8px; }
    .kds-item__qty { flex: 0 0 auto; min-width: 26px; height: 26px; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; background: var(--pos-brand-soft); color: var(--pos-brand); font-weight: 800; font-size: 13px; }
    .kds-item__name { font-weight: 700; font-size: 13.5px; line-height: 1.3; }
    .kds-item__mods { font-size: 11.5px; color: #4b5563; margin-top: 2px; }
    .kds-item__note { font-size: 11.5px; color: #b45309; font-weight: 600; margin-top: 2px; }
    .kds-item__wait { margin-left: auto; font-size: 11px; color: var(--pos-muted); white-space: nowrap; }
    .kds-item__wait--late { color: #dc2626; font-weight: 800; }
    .kds-actions { display: flex; gap: 6px; padding: 0 10px 10px; }
    .kds-btn { flex: 1; border: 0; border-radius: 10px; padding: 8px 10px; font-weight: 800; font-size: 12.5px; color: #fff; background: var(--pos-brand); }
    .kds-btn--making { background: #4f46e5; }
    .kds-btn--ready { background: #0b7a44; }
    .kds-btn:active { transform: translateY(1px); }
    .kds-empty { text-align: center; color: var(--pos-muted); font-size: 12.5px; padding: 26px 8px; }
    .kds-live { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; color: var(--pos-green); font-weight: 700; }
    .kds-live i { font-size: 8px; }
    @media (max-width: 1100px) { .kds-board { grid-template-columns: 1fr; } }
</style>
@endpush

@section('content')
<div class="kds-page" x-data="kds()" x-init="init()">
    <div class="kds-head">
        <div>
            <h1 class="kds-title"><i class="bi bi-cup-hot me-1"></i> Màn hình pha chế</h1>
            <p class="kds-sub">Tự cập nhật mỗi 7 giây · đơn mới sẽ phát tiếng báo</p>
        </div>
        <div class="kds-stats">
            <div class="kds-stat kds-stat--queued"><i class="bi bi-hourglass-split"></i> Chờ <b x-text="board.stats.queued"></b></div>
            <div class="kds-stat kds-stat--making"><i class="bi bi-cup-straw"></i> Đang pha <b x-text="board.stats.making"></b></div>
            <div class="kds-stat kds-stat--ready"><i class="bi bi-check2-circle"></i> Xong <b x-text="board.stats.ready"></b></div>
            <span class="kds-live"><i class="bi bi-circle-fill"></i> Live</span>
            <a href="{{ route('order.pos') }}" class="btn btn-soft btn-sm"><i class="bi bi-grid-3x3-gap me-1"></i> POS</a>
        </div>
    </div>

    <div class="kds-board">
        <template x-for="col in columns" :key="col.key">
            <section class="kds-col" :class="'kds-col--' + col.key">
                <div class="kds-col__head">
                    <span x-text="col.label"></span>
                    <span class="count" x-text="col.orders.reduce((n, o) => n + o.items.length, 0)"></span>
                </div>

                <template x-for="order in col.orders" :key="order.id + '-' + col.key">
                    <article class="kds-order" :class="{ 'kds-order--late': order.items.some(i => i.wait_minutes >= 10) }">
                        <header class="kds-order__head">
                            <div>
                                <div class="kds-order__code" x-text="'#' + order.short_code"></div>
                                <div class="kds-order__place">
                                    <span x-text="order.table || order.type_label"></span>
                                    <template x-if="order.table && order.area"><span x-text="' · ' + order.area"></span></template>
                                </div>
                            </div>
                            <span class="kds-order__age" x-text="order.opened_for"></span>
                        </header>

                        <template x-for="item in order.items" :key="item.id">
                            <div class="kds-item">
                                <div class="kds-item__top">
                                    <span class="kds-item__qty" x-text="'x' + item.quantity"></span>
                                    <div>
                                        <div class="kds-item__name" x-text="item.name"></div>
                                        <div class="kds-item__mods" x-show="item.modifiers_text" x-text="item.modifiers_text"></div>
                                        <div class="kds-item__note" x-show="item.note" x-text="'* ' + item.note"></div>
                                    </div>
                                    <span class="kds-item__wait" :class="{ 'kds-item__wait--late': item.wait_minutes >= 10 }"
                                          x-text="item.wait_minutes + '′'"></span>
                                </div>
                                <div class="kds-actions" x-show="col.key !== 'ready'">
                                    <button type="button" class="kds-btn" :class="col.key === 'making' ? 'kds-btn--ready' : 'kds-btn--making'"
                                            @click="move(item, col.next)">
                                        <i class="bi" :class="col.key === 'queued' ? 'bi-play-fill' : 'bi-check2'"></i>
                                        <span x-text="col.action"></span>
                                    </button>
                                </div>
                                <div class="kds-actions" x-show="col.key === 'ready'">
                                    <button type="button" class="kds-btn kds-btn--ready" @click="move(item, 'served')">
                                        <i class="bi bi-bag-check"></i> Đã giao khách
                                    </button>
                                </div>
                            </div>
                        </template>
                    </article>
                </template>

                <div class="kds-empty" x-show="!col.orders.length">
                    <i class="bi bi-inbox d-block mb-1" style="font-size:20px"></i>
                    Không có món
                </div>
            </section>
        </template>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/pos.js') }}?v={{ filemtime(public_path('assets/js/pos.js')) }}"></script>
<script type="application/json" id="kdsData">{!! json_encode($board, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
<script>
    function kds() {
        return {
            board: JSON.parse(document.getElementById('kdsData').textContent),
            lastQueued: 0,
            timer: null,
            busy: false,

            init() {
                this.lastQueued = Number(this.board.stats.queued) || 0;
                this.timer = setInterval(() => this.refresh(), 7000);
                document.addEventListener('visibilitychange', () => {
                    if (!document.hidden) this.refresh();
                });
            },

            get columns() {
                return [
                    { key: 'queued', label: 'Chờ pha', action: 'Bắt đầu pha', next: 'making', orders: this.ordersFor('queued') },
                    { key: 'making', label: 'Đang pha', action: 'Pha xong', next: 'ready', orders: this.ordersFor('making') },
                    { key: 'ready', label: 'Xong · chờ giao', action: 'Đã giao', next: 'served', orders: this.ordersFor('ready') },
                ];
            },

            ordersFor(status) {
                return (this.board.orders || [])
                    .map((order) => ({ ...order, items: order.items.filter((item) => item.status === status) }))
                    .filter((order) => order.items.length);
            },

            async refresh() {
                try {
                    const response = await fetch('{{ route('order.kitchen.data') }}', {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    });
                    if (!response.ok) return;
                    const data = await response.json();
                    this.board = data;

                    const queued = Number(data.stats.queued) || 0;
                    if (queued > this.lastQueued) this.beep();
                    this.lastQueued = queued;
                } catch (e) {
                    /* network hiccup: next poll retries */
                }
            },

            async move(item, status) {
                if (this.busy) return;
                this.busy = true;
                try {
                    const response = await fetch('{{ url('/kitchen/items') }}/' + item.id, {
                        method: 'PATCH',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': window.POS.csrf,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({ status }),
                    });

                    if (!response.ok) {
                        window.posToast('Không cập nhật được món.', 'error');
                        return;
                    }

                    const data = await response.json();
                    this.board = data.board;
                    this.lastQueued = Number(data.board.stats.queued) || 0;
                } catch (e) {
                    window.posToast('Mất kết nối, thử lại.', 'error');
                } finally {
                    this.busy = false;
                }
            },

            beep() {
                try {
                    const ctx = new (window.AudioContext || window.webkitAudioContext)();
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    osc.type = 'sine';
                    osc.frequency.value = 880;
                    gain.gain.value = 0.08;
                    osc.connect(gain).connect(ctx.destination);
                    osc.start();
                    setTimeout(() => { osc.stop(); ctx.close(); }, 220);
                } catch (e) { /* audio blocked until first interaction */ }
            },
        };
    }
</script>
@endpush
