@extends('layouts.pos')

@section('title', 'Màn hình bếp')

@push('head')
<style>
    .kds-page { padding: 16px 18px 24px; }
    .kds-head { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
    .kds-title { font-size: 22px; font-weight: 800; margin: 0; letter-spacing: -.3px; }
    .kds-sub { color: var(--pos-muted); font-size: 14px; margin: 2px 0 0; }
    .kds-stats { display: flex; gap: 8px; margin-left: auto; flex-wrap: wrap; }
    .kds-stat { display: flex; align-items: center; gap: 8px; background: #fff; border: 1px solid var(--pos-line); border-radius: 12px; padding: 7px 12px; font-weight: 700; font-size: 14px; box-shadow: var(--pos-shadow-sm); }
    .kds-stat b { font-size: 18px; }
    .kds-stat--queued b { color: #b45309; }
    .kds-stat--making b { color: #4f46e5; }
    .kds-stat--ready b { color: #0b7a44; }
    .kds-board { display: grid; grid-template-columns: repeat(3, minmax(260px, 1fr)); gap: 14px; align-items: start; }
    .kds-col { background: var(--pos-surface-2); border: 1px solid var(--pos-line); border-radius: 16px; padding: 10px; min-height: 200px; }
    .kds-col__head { display: flex; align-items: center; justify-content: space-between; padding: 4px 6px 10px; font-weight: 800; font-size: 14px; text-transform: uppercase; letter-spacing: .6px; }
    .kds-col__head span.count { background: #fff; border: 1px solid var(--pos-line); border-radius: 999px; padding: 1px 9px; font-size: 13px; }
    .kds-col--queued .kds-col__head { color: #b45309; }
    .kds-col--making .kds-col__head { color: #4f46e5; }
    .kds-col--ready .kds-col__head { color: #0b7a44; }
    .kds-order { background: #fff; border: 1px solid var(--pos-line); border-radius: 14px; margin-bottom: 10px; box-shadow: var(--pos-shadow-sm); overflow: hidden; }
    .kds-order--late { border-color: #fca5a5; box-shadow: 0 0 0 2px #fee2e2; }
    .kds-order__head { display: flex; align-items: center; gap: 8px; padding: 9px 10px; border-bottom: 1px dashed var(--pos-line); background: #fffdfa; }
    .kds-order__code { font-weight: 800; font-size: 14px; }
    .kds-order__place { font-size: 13.5px; color: var(--pos-muted); }
    .kds-order__age { margin-left: auto; font-size: 13.5px; font-weight: 700; color: var(--pos-muted); }
    .kds-qr { display: inline-flex; align-items: center; gap: 3px; margin-left: 6px; background: var(--pos-brand-soft); color: var(--pos-brand); border-radius: 999px; padding: 1px 7px; font-size: 11px; font-weight: 800; vertical-align: 1px; }
    .kds-item { padding: 9px 10px; border-bottom: 1px dashed #f1ece4; }
    .kds-item:last-child { border-bottom: 0; }
    .kds-item__top { display: flex; align-items: flex-start; gap: 8px; }
    .kds-item__qty { flex: 0 0 auto; min-width: 26px; height: 26px; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; background: var(--pos-brand-soft); color: var(--pos-brand); font-weight: 800; font-size: 14px; }
    .kds-item__name { font-weight: 700; font-size: 15px; line-height: 1.35; }
    .kds-item__mods { font-size: 14px; color: var(--pos-muted); margin-top: 2px; }
    .kds-item__note { font-size: 14px; color: #b45309; font-weight: 600; margin-top: 2px; }
    .kds-item__wait { margin-left: auto; font-size: 13px; color: var(--pos-muted); white-space: nowrap; }
    .kds-item__wait--late { color: #dc2626; font-weight: 800; }
    .kds-actions { display: flex; gap: 6px; padding: 0 10px 10px; }
    .kds-btn { flex: 1; border: 0; border-radius: 10px; padding: 8px 10px; font-weight: 800; font-size: 14px; color: #fff; background: var(--pos-brand); }
    .kds-btn--making { background: #4f46e5; }
    .kds-btn--ready { background: #0b7a44; }
    .kds-btn:active { transform: translateY(1px); }
    .kds-empty { text-align: center; color: var(--pos-muted); font-size: 14px; padding: 26px 8px; }
    .kds-live { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: var(--pos-green); font-weight: 700; }
    .kds-live i { font-size: 8px; }
    .kds-live--off { color: var(--pos-muted); }
    .kds-live--error { color: #dc2626; }
    .kds-sound { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 700; }
    .kds-sound--off { animation: kds-sound-pulse 1.6s ease-in-out infinite; }
    @keyframes kds-sound-pulse { 0%, 100% { opacity: 1; } 50% { opacity: .45; } }
    @media (max-width: 1100px) { .kds-board { grid-template-columns: 1fr; } }
</style>
@endpush

@section('content')
<div class="kds-page" x-data="kds()" x-init="init()">
    <div class="kds-head">
        <div>
            <h1 class="kds-title"><i class="bi bi-cup-hot me-1"></i> Màn hình pha chế</h1>
            <p class="kds-sub">Realtime khi có đơn mới · dự phòng tải lại mỗi 45 giây</p>
        </div>
        <div class="kds-stats">
            <div class="kds-stat kds-stat--queued"><i class="bi bi-hourglass-split"></i> Chờ <b x-text="board.stats.queued"></b></div>
            <div class="kds-stat kds-stat--making"><i class="bi bi-cup-straw"></i> Đang pha <b x-text="board.stats.making"></b></div>
            <div class="kds-stat kds-stat--ready"><i class="bi bi-check2-circle"></i> Xong <b x-text="board.stats.ready"></b></div>
            <button type="button" class="btn btn-soft btn-sm kds-sound" :class="{ 'kds-sound--off': !audioReady }"
                    @click="unlockAudio()" :title="audioReady ? 'Âm thanh báo đơn mới đang bật' : 'Nhấn để bật âm thanh báo đơn mới'">
                <i class="bi" :class="audioReady ? 'bi-volume-up-fill' : 'bi-volume-mute-fill'"></i>
                <span x-text="audioReady ? 'Âm thanh bật' : '🔔 Bật âm thanh'"></span>
            </button>
            <span class="kds-live" :class="liveClass" :title="realtimeHint">
                <i class="bi" :class="liveIcon"></i>
                <span x-text="liveLabel"></span>
            </span>
            @unless (auth()->user()?->isKitchen())
                <a href="{{ route('order.pos') }}" class="btn btn-soft btn-sm"><i class="bi bi-grid-3x3-gap me-1"></i> POS</a>
            @endunless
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
                                    <template x-if="order.is_qr"><span class="kds-qr" title="Khách tự gọi bằng mã QR"><i class="bi bi-qr-code-scan"></i> QR</span></template>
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
            knownQueued: null,
            pollTimer: null,
            busy: false,
            fetching: false,
            pendingRefresh: false,
            realtime: null,
            liveState: 'connecting',
            audioReady: false,
            audioCtx: null,

            init() {
                this.lastQueued = Number(this.board.stats.queued) || 0;
                this.knownQueued = this.queuedIds(this.board);

                // Realtime is the primary channel; the timer is only a safety net.
                this.connectRealtime();
                this.pollTimer = setInterval(() => this.refresh(), 45000);

                document.addEventListener('visibilitychange', () => {
                    if (!document.hidden) this.refresh();
                });

                // First user gesture unlocks audio without needing the button.
                document.addEventListener('pointerdown', () => {
                    if (!this.audioReady) this.unlockAudio();
                }, { once: true });
            },

            get liveClass() {
                if (this.liveState === 'connected') return '';
                if (this.liveState === 'error') return 'kds-live--error';
                return 'kds-live--off';
            },

            get liveIcon() {
                if (this.liveState === 'connected') return 'bi-circle-fill';
                if (this.liveState === 'error') return 'bi-exclamation-triangle-fill';
                if (this.liveState === 'off') return 'bi-arrow-repeat';
                return 'bi-arrow-repeat';
            },

            get liveLabel() {
                return {
                    connected: 'Realtime',
                    connecting: 'Đang kết nối…',
                    unavailable: 'Đang kết nối lại…',
                    error: 'Mất realtime · đang chờ',
                    off: 'Chỉ tải lại 45s',
                }[this.liveState] || 'Live';
            },

            get realtimeHint() {
                if (this.liveState === 'connected') return 'Đơn mới hiện ra ngay khi bếp/POS cập nhật.';
                if (this.liveState === 'off') return 'Realtime đang tắt: bảng tự tải lại mỗi 45 giây.';
                return 'Realtime đang kết nối lại: bảng vẫn tự tải lại mỗi 45 giây.';
            },

            connectRealtime() {
                const cfg = window.POS && window.POS.realtime;

                if (!cfg || !cfg.enabled || typeof window.Pusher === 'undefined') {
                    this.liveState = 'off';
                    return;
                }

                try {
                    const client = new window.Pusher(cfg.key, {
                        wsHost: cfg.host,
                        wsPort: cfg.port,
                        wssPort: cfg.port,
                        forceTLS: cfg.scheme === 'https',
                        enabledTransports: ['ws', 'wss'],
                        cluster: 'mt1',
                        disableStats: true,
                    });

                    this.realtime = client;

                    client.connection.bind('state_change', (states) => {
                        const current = states.current;
                        if (current === 'connected') {
                            this.liveState = 'connected';
                            this.refresh();
                        } else if (current === 'failed' || current === 'disconnected') {
                            this.liveState = 'error';
                        } else {
                            this.liveState = 'unavailable';
                        }
                    });

                    const channel = client.subscribe(cfg.channel || 'pos.board');
                    // Any board change (new order, item moved, checkout) → soft refresh.
                    channel.bind('BoardUpdated', () => this.scheduleRefresh());
                } catch (e) {
                    this.liveState = 'off';
                }
            },

            scheduleRefresh() {
                clearTimeout(this._rtTimer);
                this._rtTimer = setTimeout(() => this.refresh(), 400);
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

            queuedIds(data) {
                const ids = new Set();
                (data.orders || []).forEach((order) => {
                    (order.items || []).forEach((item) => {
                        if (item.status === 'queued') ids.add(item.id);
                    });
                });
                return ids;
            },

            applyBoard(data) {
                if (!data || !data.stats) return;

                this.board = data;

                const queued = Number(data.stats.queued) || 0;
                const ids = this.queuedIds(data);
                const hasNew = this.knownQueued !== null
                    && [...ids].some((id) => !this.knownQueued.has(id));

                if (hasNew || queued > this.lastQueued) this.beep();

                this.knownQueued = ids;
                this.lastQueued = queued;
            },

            async refresh() {
                // Coalesce realtime bursts + polls into one in-flight request.
                if (this.fetching) {
                    this.pendingRefresh = true;
                    return;
                }

                this.fetching = true;
                try {
                    const response = await fetch('{{ route('order.kitchen.data') }}', {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    });
                    if (response.ok) this.applyBoard(await response.json());
                } catch (e) {
                    /* network hiccup: next poll/realtime retries */
                } finally {
                    this.fetching = false;
                    if (this.pendingRefresh) {
                        this.pendingRefresh = false;
                        this.refresh();
                    }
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
                    this.applyBoard(data.board);
                } catch (e) {
                    window.posToast('Mất kết nối, thử lại.', 'error');
                } finally {
                    this.busy = false;
                }
            },

            async unlockAudio() {
                try {
                    if (!this.audioCtx) {
                        const Ctx = window.AudioContext || window.webkitAudioContext;
                        if (!Ctx) return;
                        this.audioCtx = new Ctx();
                    }
                    if (this.audioCtx.state === 'suspended') await this.audioCtx.resume();
                    this.audioReady = this.audioCtx.state === 'running';
                    if (this.audioReady) this.beep(0.5);
                } catch (e) { /* browser still blocking audio */ }
            },

            beep(volume = 1) {
                // Autoplay policy blocks audio until a gesture: skip silently.
                if (!this.audioCtx || this.audioCtx.state !== 'running') {
                    this.audioReady = false;
                    return;
                }

                try {
                    const ctx = this.audioCtx;
                    const start = ctx.currentTime;
                    [[0, 880], [0.18, 1180]].forEach(([offset, freq]) => {
                        const osc = ctx.createOscillator();
                        const gain = ctx.createGain();
                        osc.type = 'sine';
                        osc.frequency.value = freq;
                        gain.gain.setValueAtTime(0.0001, start + offset);
                        gain.gain.exponentialRampToValueAtTime(0.09 * volume, start + offset + 0.02);
                        gain.gain.exponentialRampToValueAtTime(0.0001, start + offset + 0.16);
                        osc.connect(gain).connect(ctx.destination);
                        osc.start(start + offset);
                        osc.stop(start + offset + 0.18);
                    });
                } catch (e) { /* ignore */ }
            },
        };
    }
</script>
@endpush
