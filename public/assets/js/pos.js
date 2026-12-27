/* POS SieuThiTraSua — POS interactions */
(function () {
    'use strict';

    const money = (n) => new Intl.NumberFormat('vi-VN').format(Math.round(Number(n) || 0)) + 'đ';

    const initials = (name) => String(name || '?')
        .trim()
        .split(/\s+/)
        .map((w) => w.charAt(0))
        .join('')
        .slice(0, 2)
        .toUpperCase();

    function toast(message, type) {
        const stack = document.getElementById('toastStack');
        if (!stack) return;
        const el = document.createElement('div');
        const icon = type === 'error' ? 'bi-exclamation-circle'
            : type === 'warn' ? 'bi-cloud-slash' : 'bi-check2-circle';
        el.className = 'pos-toast'
            + (type === 'error' ? ' pos-toast--error' : '')
            + (type === 'warn' ? ' pos-toast--warn' : '');
        el.innerHTML = '<i class="bi ' + icon + '"></i><span></span>';
        el.querySelector('span').textContent = message;
        stack.appendChild(el);
        setTimeout(() => {
            el.style.transition = 'opacity .2s, transform .2s';
            el.style.opacity = '0';
            el.style.transform = 'translateY(6px)';
            setTimeout(() => el.remove(), 220);
        }, type === 'warn' ? 4200 : 2600);
    }

    /**
     * Tiếng "kaching" phát khi thanh toán thành công.
     * Trình duyệt chỉ cho phát audio sau thao tác của người dùng, nên ta
     * mở khoá audio ngay lần chạm/nhấn phím đầu tiên trên trang.
     */
    const checkoutSound = (() => {
        const src = '/assets/sounds/checkout-success.mp3';
        let audio = null;
        let unlocked = false;

        const el = () => {
            if (!audio) {
                audio = new Audio(src);
                audio.preload = 'auto';
                audio.volume = 0.9;
            }
            return audio;
        };

        // Mo khoa autoplay bang MOT lan phat cam (muted + volume 0) va giu
        // nguyen trang thai cam sau do. Tuyet doi khong bat lai am thanh trong
        // unlock: pause() tren mobile dung lai bat dong bo, nen neu unmute ngay
        // thi vai tram ms dau cua file se lot ra ngoai -> nghe nhu tieng
        // "kaching" thanh toan du nguoi dung chi vua cham/nhan vao trang.
        const unlock = () => {
            if (unlocked) return;
            unlocked = true;
            document.removeEventListener('pointerdown', unlock, true);
            document.removeEventListener('keydown', unlock, true);

            const a = el();
            a.muted = true;
            a.volume = 0;
            const silent = () => {
                try { a.pause(); a.currentTime = 0; } catch (e) { /* ignore */ }
            };
            const p = a.play();
            if (p && p.then) {
                p.then(silent, silent);
            } else {
                silent();
            }
            // Neu play() khong bao gio resolve (buffer tre tren mang yeu) van
            // phai dung lai, tranh file chay ngam toi luc thanh toan.
            setTimeout(silent, 400);
        };

        document.addEventListener('pointerdown', unlock, true);
        document.addEventListener('keydown', unlock, true);

        return {
            play() {
                const a = el();
                // Element dang o trang thai cam luc nghi: bat am thanh ngay
                // truoc khi phat that, khi media da pause han.
                a.muted = false;
                a.volume = 0.9;
                try { a.currentTime = 0; } catch (e) { /* ignore */ }
                const p = a.play();
                if (p && p.catch) p.catch(() => {});
            },
        };
    })();

    /**
     * Day thao tac ghi vao hang doi IndexedDB khi mat mang.
     * Tra ve null neu khong the xep hang (trinh duyet khong ho tro).
     */
    async function enqueueOfflineAction(method, url, body, options) {
        if (!window.POSQueue) return null;

        let result;
        try {
            result = await window.POSQueue.enqueue({
                op: options.op,
                label: options.label,
                method,
                url,
                body,
                orderId: options.orderId,
                targetItemId: options.targetItemId,
                userId: window.POS && window.POS.user ? window.POS.user.id : null,
            });
        } catch (error) {
            return null;
        }

        if (result && typeof options.apply === 'function') {
            try {
                options.apply(result);
            } catch (error) {
                // Loi giao dien khong duoc lam mat ban ghi da xep hang.
            }
        }

        return result;
    }

    function queuedError(options) {
        const error = new Error(options && options.queuedMessage
            ? options.queuedMessage
            : 'Mất mạng - thao tác đã được lưu tạm và sẽ tự đồng bộ khi có Wi-Fi.');
        error.queued = true;
        return error;
    }

    async function api(method, url, body, options) {
        const httpMethod = String(method || 'GET').toUpperCase();
        const canQueue = httpMethod !== 'GET'
            && httpMethod !== 'HEAD'
            && options
            && options.op
            && window.POSQueue
            && window.POSQueue.canQueue(httpMethod);

        if (navigator.onLine === false) {
            if (canQueue) {
                const queued = await enqueueOfflineAction(httpMethod, url, body, options);
                if (queued) throw queuedError(options);
            }
            throw new Error('Mất kết nối mạng. Kiểm tra Wi-Fi/Internet rồi thử lại.');
        }

        // HTTP method must be uppercase: the Fetch spec only normalises
        // DELETE/GET/HEAD/OPTIONS/POST/PUT, so lowercase "patch" reaches
        // nginx as-is and is rejected with 400 Bad Request.
        let response;
        try {
            response = await fetch(url, {
                method: httpMethod,
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': window.POS.csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: body ? JSON.stringify(body) : undefined,
                credentials: 'same-origin',
            });
        } catch (error) {
            // fetch chỉ reject khi lỗi mạng (mất Wi-Fi, server không tới được).
            if (canQueue) {
                const queued = await enqueueOfflineAction(httpMethod, url, body, options);
                if (queued) throw queuedError(options);
            }
            throw new Error('Mất kết nối mạng hoặc máy chủ không phản hồi. Thao tác chưa được lưu, vui lòng thử lại.');
        }

        let data = null;
        try {
            data = await response.json();
        } catch (e) {
            data = null;
        }

        if (!response.ok) {
            const message = (data && (data.message || Object.values(data.errors || {})[0]?.[0])) || 'Có lỗi xảy ra, vui lòng thử lại.';
            throw new Error(message);
        }

        return data;
    }

    function readData(id) {
        const node = document.getElementById(id);
        return node ? JSON.parse(node.textContent) : {};
    }

    /** Người dùng đang gõ trong ô nhập — không chặn phím tắt toàn cục. */
    const isTyping = (el) => {
        if (!el || !el.tagName) return false;
        const tag = el.tagName.toLowerCase();
        return tag === 'input' || tag === 'textarea' || tag === 'select' || el.isContentEditable === true;
    };

    window.money = money;
    window.posToast = toast;

    /* ------------------------------------------------------------- Board */

    window.posBoard = function () {
        const data = readData('posBoardData');

        return {
            tables: data.tables || [],
            takeaways: data.takeaways || [],
            areas: data.areas || [],
            stats: data.stats || {},
            routes: data.routes || {},
            activeTab: 'all',
            search: '',
            shortcutsOpen: false,
            takeawayOpen: false,
            confirmOpen: false,
            confirmTable: null,
            opening: false,
            liveState: 'off',
            flashIds: {},
            realtime: null,
            _flashTimer: null,
            _shortcutsBound: false,

            init() {
                if (new URLSearchParams(location.search).get('tab') === 'takeaway') {
                    this.activeTab = 'takeaway';
                }

                this.connectRealtime();
                this.bindShortcuts();

                // Trình duyệt khôi phục trang từ bfcache: mở khóa nút xác nhận.
                window.addEventListener('pageshow', () => {
                    this.opening = false;
                });
            },

            /**
             * Phím tắt sơ đồ bàn: "/" tìm bàn, Enter mở bàn đầu tiên
             * trong kết quả, Esc đóng hộp thoại, "?" xem bảng phím tắt.
             */
            bindShortcuts() {
                if (this._shortcutsBound) return;
                this._shortcutsBound = true;

                window.addEventListener('keydown', (event) => {
                    const key = event.key;

                    if (key === 'Escape') {
                        if (this.shortcutsOpen) { this.shortcutsOpen = false; return; }
                        if (this.confirmOpen) { this.closeConfirm(); return; }
                        if (this.takeawayOpen) { this.takeawayOpen = false; return; }

                        // Đang gõ tìm bàn: Esc xóa từ khóa và thoát ô nhập.
                        if (isTyping(event.target)) {
                            if (event.target === this.$refs.tableSearch) this.search = '';
                            event.target.blur();
                        }
                        return;
                    }

                    if (this.confirmOpen) {
                        if (key === 'Enter') {
                            event.preventDefault();
                            this.confirmOpenTable();
                        }
                        return;
                    }

                    if (this.takeawayOpen || this.shortcutsOpen) return;

                    if (isTyping(event.target)) {
                        // Enter trong ô tìm bàn: mở ngay bàn đầu tiên tìm được.
                        if (key === 'Enter' && event.target === this.$refs.tableSearch) {
                            const first = this.filteredTables[0];
                            if (first) {
                                event.preventDefault();
                                this.requestOpen(first);
                            }
                        }
                        return;
                    }

                    if (key === '?') {
                        event.preventDefault();
                        this.shortcutsOpen = true;
                        return;
                    }

                    if (key === '/') {
                        event.preventDefault();
                        const input = this.$refs.tableSearch;
                        if (input) {
                            input.focus();
                            input.select();
                        }
                    }
                });
            },

            get shortcutRows() {
                return [
                    { keys: ['/'], label: 'Tìm bàn theo mã hoặc tên' },
                    { keys: ['Enter'], label: 'Mở bàn đầu tiên trong kết quả tìm' },
                    { keys: ['Esc'], label: 'Đóng hộp thoại đang mở' },
                    { keys: ['?'], label: 'Xem bảng phím tắt' },
                ];
            },

            get liveChipClass() {
                if (this.liveState === 'connected') return 'chip--green';
                if (this.liveState === 'error') return 'chip--danger';
                return 'chip--amber';
            },

            get liveIcon() {
                return this.liveState === 'connected' ? 'bi-broadcast' : 'bi-arrow-repeat';
            },

            get liveLabel() {
                return {
                    connected: 'Realtime',
                    connecting: 'Đang kết nối…',
                    unavailable: 'Đang kết nối lại…',
                    error: 'Mất realtime',
                    off: 'Tắt realtime',
                }[this.liveState] || this.liveState;
            },

            /* ------------------------------------------------ realtime */

            connectRealtime() {
                const cfg = window.POS && window.POS.realtime;

                if (!cfg || !cfg.enabled || typeof window.Pusher === 'undefined') {
                    this.liveState = 'off';
                    return;
                }

                this.liveState = 'connecting';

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
                    } else if (current === 'failed' || current === 'disconnected') {
                        this.liveState = 'error';
                    } else {
                        this.liveState = 'unavailable';
                    }
                });

                const channel = client.subscribe(cfg.channel || 'pos.board');
                channel.bind('BoardUpdated', (payload) => this.applyBoard(payload && payload.board));
            },

            applyBoard(board) {
                if (!board) return;

                const previous = new Map(this.tables.map((t) => [t.id, t]));
                const changed = [];

                (board.tables || []).forEach((t) => {
                    const before = previous.get(t.id);
                    const beforeOrder = before && before.order;
                    const nextOrder = t.order;

                    if (!before
                        || before.status !== t.status
                        || (beforeOrder ? beforeOrder.id : null) !== (nextOrder ? nextOrder.id : null)
                        || (beforeOrder ? Number(beforeOrder.total) : 0) !== (nextOrder ? Number(nextOrder.total) : 0)
                        || (beforeOrder ? Number(beforeOrder.item_count) : 0) !== (nextOrder ? Number(nextOrder.item_count) : 0)) {
                        changed.push(t.id);
                    }
                });

                this.tables = board.tables || [];
                this.takeaways = board.takeaways || [];
                if (board.stats) {
                    this.stats = board.stats;
                }

                this.markFlash(changed);
            },

            isFlashing(id) {
                return this.flashIds[id] === true;
            },

            markFlash(ids) {
                if (!ids || !ids.length) return;

                const next = Object.assign({}, this.flashIds);
                ids.forEach((id) => { next[id] = true; });
                this.flashIds = next;

                clearTimeout(this._flashTimer);
                this._flashTimer = setTimeout(() => {
                    this.flashIds = {};
                }, 1600);
            },

            get tabs() {
                const areaTabs = this.areas.map((area) => ({
                    key: 'area-' + area.id,
                    label: area.name,
                    icon: 'bi-door-open',
                    count: this.tables.filter((t) => t.area_id === area.id).length,
                }));

                return [
                    { key: 'all', label: 'Tất cả', icon: 'bi-grid-3x3-gap', count: this.tables.length },
                    ...areaTabs,
                    { key: 'takeaway', label: 'Mang về', icon: 'bi-bag', count: this.takeaways.length },
                ];
            },

            get filteredTables() {
                const keyword = this.search.trim().toLowerCase();
                let list = this.tables;

                if (this.activeTab.startsWith('area-')) {
                    const areaId = Number(this.activeTab.replace('area-', ''));
                    list = list.filter((t) => t.area_id === areaId);
                }

                if (keyword) {
                    list = list.filter((t) =>
                        (t.code || '').toLowerCase().includes(keyword) ||
                        (t.name || '').toLowerCase().includes(keyword)
                    );
                }

                return list;
            },

            statusClass(status) {
                return 'status--' + (status || 'available');
            },

            statusLabel(status) {
                return {
                    available: 'Trống',
                    occupied: 'Có khách',
                    reserved: 'Đặt trước',
                }[status] || status;
            },

            tableUrl(table) {
                return this.routes.table.replace('__ID__', table.id);
            },

            /**
             * Bàn đã có đơn đang mở: vào thẳng đơn (không tạo dữ liệu mới).
             * Bàn trống / đặt trước: hỏi xác nhận trước khi tạo đơn để tránh nhấn nhầm.
             */
            requestOpen(table) {
                if (!table) return;

                if (table.order) {
                    window.location.href = this.tableUrl(table);
                    return;
                }

                this.confirmTable = table;
                this.opening = false;
                this.confirmOpen = true;

                this.$nextTick(() => {
                    const btn = document.getElementById('confirmTableBtn');
                    if (btn) btn.focus();
                });
            },

            closeConfirm() {
                if (this.opening) return;
                this.confirmOpen = false;
                this.confirmTable = null;
            },

            confirmOpenTable() {
                if (!this.confirmOpen || this.opening || !this.confirmTable) return;
                this.opening = true;
                window.location.href = this.tableUrl(this.confirmTable);
            },

            orderUrl(order) {
                return this.routes.edit.replace('__ID__', order.id);
            },

            openTakeaway() {
                this.takeawayOpen = true;
            },
        };
    };

    /* ------------------------------------------------------------- Order */

    window.posOrder = function () {
        const data = readData('posOrderData');

        return {
            order: data.order,
            catalog: data.catalog || [],
            routes: data.routes || {},
            vietQrConfig: data.vietqr || null,
            lastPayload: null,
            activeCategory: 0,
            search: '',
            pickedProduct: null,
            pickerVariantId: null,
            pickedModifiers: {},
            selectedItemId: null,
            shortcutsOpen: false,
            paymentOpen: false,
            discountOpen: false,
            promotionOpen: false,
            promotions: [],
            promotionLoading: false,
            promotionBusy: false,
            noteOpen: false,
            pointsOpen: false,
            pointsInput: 0,
            pointsBusy: false,
            customerQuery: '',
            customerResults: [],
            customerSearching: false,
            payMethod: 'cash',
            paidAmount: 0,
            paidText: '',
            paidResult: null,
            discountInput: 0,
            discountReason: '',
            tables: data.tables || [],
            transferAreas: data.transferAreas || [],
            checkoutBlocked: !!data.checkoutBlocked,
            transferOpen: false,
            transferDone: null,
            transferTableId: null,
            transferArea: 'all',
            transferSearch: '',
            transferring: false,
            mergeCandidates: data.mergeCandidates || [],
            mergeStaleCount: Number(data.mergeStaleCount) || 0,
            mergeScope: 'today',
            splitOpen: false,
            splitBusy: false,
            splitDone: null,
            splitSentAck: false,
            splitTargetMode: 'table',
            splitTableId: null,
            splitArea: 'all',
            splitSearch: '',
            splitChannel: 'takeaway',
            splitCustomerName: '',
            splitCustomerPhone: '',
            splitNote: '',
            splitQty: {},
            splitParts: 2,
            mergeOpen: false,
            mergeBusy: false,
            mergeSearch: '',
            mergeSelectedIds: [],
            mergeDone: null,
            mergeUndo: null,
            staleCloseBusy: false,
            noteForm: {
                customer_name: data.order?.customer_name || '',
                customer_phone: data.order?.customer_phone || '',
                note: data.order?.note || '',
            },
            busy: false,
            paying: false,
            _shortcutsBound: false,

            init() {
                this.setPaidAmount(this.order.total);

                if (new URLSearchParams(location.search).get('transfer') === '1' && this.order.table) {
                    this.openTransfer();
                    history.replaceState({}, '', location.pathname);
                }

                this.bindShortcuts();
                this.bindOfflineQueue();
            },

            /** Lắng nghe sự kiện đồng bộ hàng đợi để làm mới đơn hàng. */
            bindOfflineQueue() {
                if (this._queueBound) return;
                this._queueBound = true;

                document.addEventListener('pos-queue-synced', (event) => {
                    const ids = (event.detail && event.detail.orderIds) || [];
                    if (ids.map(Number).includes(Number(this.order && this.order.id))) {
                        this.refreshOrder();
                    }
                });
            },

            async refreshOrder() {
                if (!this.routes.data) return;
                try {
                    const result = await api('get', this.routes.data);
                    if (result && result.id) {
                        this.order = result;
                        this.lastPayload = result;
                    }
                } catch (error) {
                    // Vẫn đang mất mạng - sẽ làm mới ở lần đồng bộ sau.
                }
            },

            /* -------------------------------------------- offline queue */

            async pendingSyncCount() {
                if (!window.POSQueue) return 0;
                try {
                    return await window.POSQueue.pendingCount();
                } catch (error) {
                    return 0;
                }
            },

            /** Tính lại tạm tính/giảm giá/tổng theo danh sách món hiện tại. */
            recalcTotals() {
                const items = this.order.items || [];
                const subtotal = items.reduce((sum, item) => sum + (Number(item.line_total) || 0), 0);
                const promotion = Math.min(Math.max(0, Number(this.order.promotion_discount) || 0), subtotal);
                const discount = Math.min(Math.max(0, Number(this.order.discount_amount) || 0), subtotal - promotion);
                const points = Math.min(Math.max(0, Number(this.order.points_discount) || 0), subtotal - promotion - discount);
                const total = subtotal - discount - promotion - points;

                this.order.subtotal = subtotal;
                this.order.discount_amount = discount;
                this.order.promotion_discount = promotion;
                this.order.points_discount = points;
                this.order.total = total;
                this.order.subtotal_text = money(subtotal);
                this.order.discount_text = money(discount);
                this.order.promotion_discount_text = money(promotion);
                this.order.points_discount_text = money(points);
                this.order.total_text = money(total);
                this.order.item_count = items.length;
                this.order.quantity_total = items.reduce((sum, item) => sum + (Number(item.quantity) || 0), 0);
            },

            /** Thông tin hiển thị cho món vừa thêm lúc offline. */
            pendingAddInfo(product, variant, note) {
                let name = (product && product.name) || 'Món';
                const variantName = variant && variant.name;
                if (variantName && variantName !== 'Ly' && variantName !== 'Lon 330ml') {
                    name += ' - ' + variantName;
                }

                const modifiers = [];
                ((product && product.modifier_groups) || []).forEach((group) => {
                    const selected = this.pickedModifiers[group.id] || [];
                    ((group.modifiers) || []).forEach((modifier) => {
                        if (selected.includes(modifier.id)) {
                            modifiers.push({ name: modifier.name, price: Number(modifier.price) || 0 });
                        }
                    });
                });

                const modifierTotal = modifiers.reduce((sum, modifier) => sum + modifier.price, 0);

                return {
                    name,
                    unitPrice: Number((variant && variant.price) || 0) + modifierTotal,
                    quantity: 1,
                    note: note || null,
                    modifiers,
                };
            },

            applyPendingAdd(record, info) {
                const unitPrice = Number(info.unitPrice) || 0;
                const quantity = Number(info.quantity) || 1;
                const modifiers = info.modifiers || [];

                const item = {
                    id: record.localId,
                    name: info.name,
                    unit_price: unitPrice,
                    unit_price_text: money(unitPrice),
                    quantity,
                    line_total: unitPrice * quantity,
                    line_total_text: money(unitPrice * quantity),
                    note: info.note || null,
                    status: 'pending',
                    status_label: 'Chờ đồng bộ',
                    is_sent: false,
                    pending: true,
                    modifiers,
                    modifiers_text: modifiers
                        .map((modifier) => modifier.name + (modifier.price > 0 ? ' (+' + money(modifier.price) + ')' : ''))
                        .join(', '),
                };

                this.order.items = [...(this.order.items || []), item];
                this.recalcTotals();
            },

            applyPendingItemChange(targetId, patch) {
                const item = (this.order.items || []).find((row) => row.id === targetId);
                if (!item) return;

                if (patch.quantity != null) {
                    item.quantity = Number(patch.quantity) || 0;
                    item.line_total = Number(item.unit_price) * item.quantity;
                    item.line_total_text = money(item.line_total);
                }

                if (Object.prototype.hasOwnProperty.call(patch, 'note')) {
                    item.note = patch.note || null;
                }

                this.recalcTotals();
            },

            applyPendingItemRemove(targetId) {
                this.order.items = (this.order.items || []).filter((row) => row.id !== targetId);
                this.recalcTotals();
            },

            afterQueuedAdd(result, info) {
                if (!result || result.removed) return;

                if (result.mergedAdd) {
                    this.applyPendingItemChange(result.record.localId, { quantity: result.record.body.quantity });
                    return;
                }

                if (result.merged && !result.record.localId) return;

                this.applyPendingAdd(result.record, info);
            },

            /**
             * Phím tắt quầy thu ngân:
             *   F2 thanh toán (đang mở hộp thoại: xác nhận luôn)
             *   F3 gửi bếp / cập nhật đơn
             *   F4 in tạm tính
             *   /  focus ô tìm món
             *   + / =  tăng số lượng món đang chọn
             *   - / _  giảm số lượng món đang chọn
             *   ↑ / ↓  chọn món trong đơn
             *   Delete xóa món đang chọn
             *   Esc đóng hộp thoại đang mở, ? xem bảng phím tắt
             */
            bindShortcuts() {
                if (this._shortcutsBound) return;
                this._shortcutsBound = true;

                window.addEventListener('keydown', (event) => {
                    const key = event.key;

                    if (key === 'Escape') {
                        if (this.shortcutsOpen) { this.shortcutsOpen = false; return; }
                        if (this.paymentOpen) {
                            if (this.paidResult) { this.finishPayment(); } else { this.paymentOpen = false; }
                            return;
                        }
                        if (this.promotionOpen) { this.promotionOpen = false; return; }
                        if (this.discountOpen) { this.discountOpen = false; return; }
                        if (this.noteOpen) { this.noteOpen = false; return; }
                        if (this.splitOpen) { this.closeSplit(); return; }
                        if (this.mergeOpen) { this.closeMerge(); return; }
                        if (this.transferOpen) { this.closeTransfer(); return; }
                        if (this.pickedProduct) { this.pickedProduct = null; return; }

                        // Đang gõ tìm món: Esc xóa từ khóa và thoát ô nhập để phím tắt hoạt động lại.
                        if (isTyping(event.target)) {
                            if (event.target === this.$refs.search) this.search = '';
                            event.target.blur();
                        }
                        return;
                    }

                    // Hộp thoại thanh toán: F2 xác nhận, Enter trong ô tiền cũng xác nhận.
                    if (this.paymentOpen) {
                        if (key === 'F2' && !this.paidResult) {
                            event.preventDefault();
                            this.submitPayment();
                        }
                        return;
                    }

                    // Tách đơn: Enter xác nhận khi đã chọn món + đích hợp lệ (bỏ qua ô ghi chú nhiều dòng).
                    if (this.splitOpen && !this.splitDone && key === 'Enter') {
                        const tag = (event.target.tagName || '').toLowerCase();
                        if (tag === 'textarea' || event.target.isContentEditable) return;
                        event.preventDefault();
                        if (this.splitCanConfirm) this.confirmSplit();
                        return;
                    }

                    if (this.modalOpen) return;

                    // Phím chức năng luôn hoạt động, kể cả khi đang gõ ở ô tìm món.
                    if (key === 'F2') {
                        event.preventDefault();
                        this.openPayment();
                        return;
                    }

                    if (key === 'F3') {
                        event.preventDefault();
                        this.confirmOrder();
                        return;
                    }

                    if (key === 'F4') {
                        event.preventDefault();
                        this.printPrebill();
                        return;
                    }

                    if (isTyping(event.target)) {
                        // Enter trong ô tìm món: thêm ngay món đầu tiên trong kết quả.
                        if (key === 'Enter' && event.target === this.$refs.search) {
                            event.preventDefault();
                            this.addFirstResult();
                        }
                        return;
                    }

                    if (key === '?') {
                        event.preventDefault();
                        this.shortcutsOpen = true;
                        return;
                    }

                    if (key === '/') {
                        event.preventDefault();
                        this.focusSearch();
                        return;
                    }

                    if (key === '+' || key === '=') {
                        event.preventDefault();
                        this.adjustSelected(1);
                        return;
                    }

                    if (key === '-' || key === '_') {
                        event.preventDefault();
                        this.adjustSelected(-1);
                        return;
                    }

                    if (key === 'ArrowDown') {
                        event.preventDefault();
                        this.moveSelection(1);
                        return;
                    }

                    if (key === 'ArrowUp') {
                        event.preventDefault();
                        this.moveSelection(-1);
                        return;
                    }

                    if (key === 'Delete') {
                        event.preventDefault();
                        this.removeSelected();
                    }
                });
            },

            get modalOpen() {
                return this.paymentOpen || this.promotionOpen || this.discountOpen
                    || this.noteOpen || this.transferOpen || this.splitOpen || this.mergeOpen
                    || !!this.pickedProduct || this.shortcutsOpen;
            },

            get shortcutRows() {
                return [
                    { keys: ['F2'], label: 'Thanh toán (đang mở: xác nhận thanh toán)' },
                    { keys: ['F3'], label: 'Gửi bếp / cập nhật đơn' },
                    { keys: ['F4'], label: 'In tạm tính' },
                    { keys: ['/'], label: 'Tìm món' },
                    { keys: ['Enter'], label: 'Thêm món đầu tiên khi đang ở ô tìm món' },
                    { keys: ['+', '−'], label: 'Tăng / giảm số lượng món đang chọn' },
                    { keys: ['↑', '↓'], label: 'Chọn món trong đơn' },
                    { keys: ['Delete'], label: 'Xóa món đang chọn' },
                    { keys: ['Esc'], label: 'Đóng hộp thoại đang mở' },
                    { keys: ['?'], label: 'Xem bảng phím tắt' },
                ];
            },

            focusSearch() {
                const input = this.$refs.search;
                if (!input) return;
                input.focus();
                input.select();
            },

            /** Món đang được chọn (bằng chuột hoặc phím ↑/↓). */
            get selectedItem() {
                return (this.order.items || []).find((item) => item.id === this.selectedItemId) || null;
            },

            /** Món nhận lệnh +/-: món đang chọn, nếu chưa chọn thì món thêm gần nhất. */
            get quantityTarget() {
                if (this.selectedItem) return this.selectedItem;
                const items = this.order.items || [];
                return items.length ? items[items.length - 1] : null;
            },

            selectItem(id) {
                this.selectedItemId = id;
            },

            moveSelection(step) {
                const items = this.order.items || [];
                if (!items.length) return;

                const index = items.findIndex((item) => item.id === this.selectedItemId);
                const next = index === -1
                    ? (step > 0 ? 0 : items.length - 1)
                    : Math.min(items.length - 1, Math.max(0, index + step));

                this.selectedItemId = items[next].id;
                this.$nextTick(() => {
                    const el = document.querySelector('.cart-item.is-selected');
                    if (el && el.scrollIntoView) el.scrollIntoView({ block: 'nearest' });
                });
            },

            async adjustSelected(delta) {
                const item = this.quantityTarget;
                if (!item || this.busy) return;

                // Hiển thị rõ món nào đang được +/- tác động.
                if (this.selectedItemId !== item.id) this.selectedItemId = item.id;

                await this.adjust(item, delta);
            },

            async removeSelected() {
                // Chỉ xóa khi có món đang chọn rõ ràng — tránh Delete xóa nhầm món cuối.
                const item = this.selectedItem;
                if (!item || this.busy) return;
                await this.removeItem(item);
            },

            async addFirstResult() {
                const first = this.filteredProducts[0];
                if (!first) {
                    toast('Không tìm thấy món phù hợp.', 'error');
                    return;
                }
                await this.chooseProduct(first);
                this.$nextTick(() => this.focusSearch());
            },

            get transferTarget() {
                return this.tables.find((t) => t.id === this.transferTableId) || null;
            },

            get transferFiltered() {
                const keyword = this.transferSearch.trim().toLowerCase();
                let list = this.tables.filter((t) => !t.is_current);

                if (this.transferArea !== 'all') {
                    list = list.filter((t) => t.area_id === this.transferArea);
                }

                if (keyword) {
                    list = list.filter((t) =>
                        (t.code || '').toLowerCase().includes(keyword) ||
                        (t.name || '').toLowerCase().includes(keyword)
                    );
                }

                return list;
            },

            openTransfer() {
                this.transferDone = null;
                this.transferTableId = null;
                this.transferArea = 'all';
                this.transferSearch = '';
                this.transferOpen = true;
            },

            closeTransfer() {
                this.transferOpen = false;
                this.transferDone = null;
            },

            syncTablesAfterTransfer(result) {
                if (result.from) {
                    const previous = this.tables.find((t) => t.id === result.from.id);
                    if (previous) {
                        const stillOccupied = previous.order_code && previous.order_code !== this.order.code;
                        previous.status = stillOccupied ? 'occupied' : 'available';
                        previous.order_code = stillOccupied ? previous.order_code : null;
                    }
                }

                this.tables.forEach((t) => {
                    t.is_current = t.id === result.to?.id;
                    if (t.id === result.to?.id) {
                        t.status = 'occupied';
                        t.order_code = this.order.code;
                    }
                });
            },

            transferDisabled(table) {
                return table.status !== 'available';
            },

            transferBadge(table) {
                return {
                    available: 'Trống',
                    occupied: 'Có khách',
                    reserved: 'Đặt trước',
                }[table.status] || table.status;
            },

            async confirmTransfer() {
                if (!this.transferTarget || this.transferring) return;

                this.transferring = true;
                try {
                    const result = await api('post', this.routes.transfer, {
                        dining_table_id: this.transferTableId,
                    });

                    this.order = result.order;
                    this.transferDone = result;
                    this.syncTablesAfterTransfer(result);
                    // Panel kết quả đã hiện: không bắn toast trùng.
                } catch (error) {
                    toast(error.message, 'error');
                } finally {
                    this.transferring = false;
                }
            },

            /* ------------------------------------------------- tách đơn */

            get splitTables() {
                return this.tables.filter((t) => !t.is_current && t.status === 'available');
            },

            get splitFilteredTables() {
                const keyword = this.splitSearch.trim().toLowerCase();
                let list = this.splitTables;

                if (this.splitArea !== 'all') {
                    list = list.filter((t) => t.area_id === this.splitArea);
                }

                if (keyword) {
                    list = list.filter((t) =>
                        (t.code || '').toLowerCase().includes(keyword) ||
                        (t.name || '').toLowerCase().includes(keyword)
                    );
                }

                return list;
            },

            get splitTarget() {
                return this.splitTables.find((t) => t.id === this.splitTableId) || null;
            },

            get splitSelectedCount() {
                return Object.keys(this.splitQty).filter((id) => Number(this.splitQty[id]) > 0).length;
            },

            /** Trong các món đang chọn, có món nào bếp đã nhận chưa. */
            get splitHasSent() {
                return (this.order.items || []).some(
                    (item) => item.is_sent && (Number(this.splitQty[item.id]) || 0) > 0
                );
            },

            get splitNeedsAck() {
                return this.splitHasSent && !this.splitSentAck;
            },

            get splitSelectedQty() {
                return Object.keys(this.splitQty).reduce((sum, id) => sum + (Number(this.splitQty[id]) || 0), 0);
            },

            /** Đã tick hết các dòng món chưa. */
            get splitAllSelected() {
                const items = this.order.items || [];
                return items.length > 0 && items.every((item) => (Number(this.splitQty[item.id]) || 0) > 0);
            },

            get splitPartsValid() {
                const parts = Number(this.splitParts);
                return Number.isInteger(parts) && parts >= 2 && parts <= 20;
            },

            get splitRemainingQty() {
                const remaining = Number(this.order.quantity_total || 0) - this.splitSelectedQty;
                return Math.max(0, Math.round(remaining * 100) / 100);
            },

            get splitMovingTotal() {
                return (this.order.items || []).reduce(
                    (sum, item) => sum + (Number(this.splitQty[item.id]) || 0) * Number(item.unit_price || 0),
                    0
                );
            },

            /** Đủ điều kiện bấm "Xác nhận tách" (dùng chung cho nút và phím Enter). */
            get splitCanConfirm() {
                if (this.splitBusy || this.splitDone) {
                    return false;
                }

                if (this.splitTargetMode === 'even') {
                    return this.splitPartsValid && (this.order.items || []).length > 0;
                }

                if (!this.splitSelectedCount || this.splitNeedsAck) {
                    return false;
                }

                return this.splitTargetMode === 'table' ? !!this.splitTableId : true;
            },

            openSplit() {
                if (!(this.order.items || []).length) {
                    toast('Đơn chưa có món nào để tách.', 'error');
                    return;
                }

                this.splitDone = null;
                this.splitSentAck = false;
                this.splitQty = {};
                this.splitTargetMode = 'table';
                this.splitTableId = null;
                this.splitArea = 'all';
                this.splitSearch = '';
                this.splitChannel = 'takeaway';
                this.splitCustomerName = '';
                this.splitCustomerPhone = '';
                this.splitNote = '';
                this.splitParts = 2;
                this.splitOpen = true;
            },

            closeSplit() {
                if (this.splitBusy) return;
                this.splitOpen = false;
                this.splitDone = null;
                this.splitSentAck = false;
                this.splitQty = {};
                this.splitTableId = null;
            },

            splitQtyOf(item) {
                return Number(this.splitQty[item.id]) || 0;
            },

            toggleSplitItem(item) {
                const current = this.splitQtyOf(item);
                this.setSplitQty(item, current > 0 ? 0 : Math.min(1, Number(item.quantity) || 1));
            },

            bumpSplitQty(item, delta) {
                this.setSplitQty(item, this.splitQtyOf(item) + delta);
            },

            /** Tick tất cả dòng (mỗi dòng 1 phần); bấm lần nữa để bỏ chọn. */
            toggleSelectAllSplit() {
                if (this.splitAllSelected) {
                    this.splitQty = {};
                    this.splitSentAck = false;
                    return;
                }

                const next = {};

                (this.order.items || []).forEach((item) => {
                    next[item.id] = Math.min(1, Number(item.quantity) || 1);
                });

                this.splitQty = next;
            },

            setSplitQty(item, value) {
                const max = Number(item.quantity) || 0;
                const qty = Math.min(max, Math.max(0, Math.round(value * 100) / 100));
                this.splitQty = { ...this.splitQty, [item.id]: qty };

                // Đổi món đã chọn thì phải xác nhận lại cảnh báo bếp.
                if (!this.splitHasSent) {
                    this.splitSentAck = false;
                }
            },

            async confirmSplit() {
                if (this.splitTargetMode === 'even') {
                    return this.confirmSplitEven();
                }

                if (this.splitBusy || !this.splitSelectedCount) return;

                const items = (this.order.items || [])
                    .filter((item) => this.splitQtyOf(item) > 0)
                    .map((item) => ({ id: item.id, quantity: this.splitQtyOf(item) }));

                if (!items.length) {
                    toast('Chọn ít nhất 1 món để tách.', 'error');
                    return;
                }

                if (this.splitTargetMode === 'table' && !this.splitTableId) {
                    toast('Chọn bàn nhận đơn tách.', 'error');
                    return;
                }

                if (this.splitNeedsAck) {
                    toast('Món đã gửi bếp: xác nhận đã hiểu rủi ro trước khi tách.', 'error');
                    return;
                }

                this.splitBusy = true;
                try {
                    const body = { items, target_mode: this.splitTargetMode };

                    if (this.splitTargetMode === 'table') {
                        body.dining_table_id = this.splitTableId;
                    } else {
                        body.channel = this.splitChannel;
                        body.customer_name = this.splitCustomerName || null;
                        body.customer_phone = this.splitCustomerPhone || null;
                        body.note = this.splitNote || null;
                    }

                    const result = await api('post', this.routes.split, body);

                    this.order = result.order;
                    this.lastPayload = result.order;
                    this.splitDone = result;

                    // Bàn đích chuyển sang có khách để lần tách/gộp sau hiển thị đúng.
                    if (result.target?.table) {
                        const table = this.tables.find((t) => t.id === result.target.table.id);
                        if (table) {
                            table.status = 'occupied';
                            table.order_code = result.target.code;
                        }
                    }

                    // Danh sách gộp là dữ liệu server render lúc mở trang: bổ sung
                    // đơn vừa tách để gộp lại được ngay, không cần tải lại trang.
                    if (result.target) {
                        this.mergeCandidates = [
                            this.mergeCandidateFrom(result.target),
                            ...this.mergeCandidates.filter((c) => c.id !== result.target.id),
                        ];
                    }

                    // Panel kết quả đã hiện: không bắn toast trùng.
                } catch (error) {
                    toast(error.message, 'error');
                } finally {
                    this.splitBusy = false;
                }
            },

            /**
             * Chia đều toàn bộ đơn thành N phần: tạo N-1 đơn mang về, mỗi phần
             * nhận 1/N số lượng từng dòng; đơn gốc giữ phần còn lại.
             */
            async confirmSplitEven() {
                if (this.splitBusy) return;

                const parts = Number(this.splitParts);

                if (!this.splitPartsValid) {
                    toast('Số phần phải là số nguyên từ 2 đến 20.', 'error');
                    return;
                }

                const snapshot = (this.order.items || [])
                    .map((item) => ({ id: item.id, quantity: Number(item.quantity) || 0 }))
                    .filter((item) => item.quantity > 0);

                if (!snapshot.length) {
                    toast('Đơn chưa có món nào để chia.', 'error');
                    return;
                }

                this.splitBusy = true;
                const targets = [];
                let movedCount = 0;
                let movedTotal = 0;

                try {
                    for (let part = 1; part < parts; part += 1) {
                        const items = snapshot
                            .map((item) => ({
                                id: item.id,
                                quantity: Math.floor((item.quantity / parts) * 100) / 100,
                            }))
                            .filter((item) => item.quantity >= 0.01);

                        if (!items.length) {
                            throw new Error('Số lượng mỗi phần quá nhỏ để chia. Giảm số phần rồi thử lại.');
                        }

                        const result = await api('post', this.routes.split, {
                            items,
                            target_mode: 'takeaway',
                            channel: this.splitChannel,
                            customer_name: 'Phần ' + part + '/' + parts,
                            note: this.splitNote || null,
                        });

                        this.order = result.order;
                        this.lastPayload = result.order;
                        movedCount += Number(result.moved_count) || 0;
                        movedTotal += Number(result.moved_total) || 0;

                        targets.push({
                            id: result.target.id,
                            code: result.target.code,
                            total_text: result.target.total_text,
                            url: result.target_url,
                            kitchen_ticket_url: result.target_kitchen_ticket_url,
                        });

                        this.mergeCandidates = [
                            this.mergeCandidateFrom(result.target),
                            ...this.mergeCandidates.filter((c) => c.id !== result.target.id),
                        ];
                    }

                    this.splitDone = {
                        targets,
                        target: null,
                        moved_count: movedCount,
                        moved_total: movedTotal,
                        moved_total_text: this.money(movedTotal),
                        target_url: null,
                        target_kitchen_ticket_url: null,
                    };
                } catch (error) {
                    toast(error.message, 'error');
                } finally {
                    this.splitBusy = false;
                }
            },

            /* --------------------------------------------------- gộp đơn */

            /** Đơn hiển thị theo phạm vi: mặc định "Hôm nay / ca này". */
            get mergeVisible() {
                if (this.mergeScope === 'all') return this.mergeCandidates;

                return this.mergeCandidates.filter((c) => c.is_today || c.in_shift);
            },

            /** Số đơn hiển thị trên badge: khớp với danh sách mặc định. */
            get mergeBadgeCount() {
                return this.mergeVisible.length;
            },

            /** Đơn mở quá 24h — ứng viên tự đóng. */
            get mergeStaleOrders() {
                return this.mergeCandidates.filter((c) => c.is_stale);
            },

            get mergeFiltered() {
                const keyword = this.mergeSearch.trim().toLowerCase();
                if (!keyword) return this.mergeVisible;

                return this.mergeVisible.filter((c) =>
                    (c.code || '').toLowerCase().includes(keyword) ||
                    (c.table || '').toLowerCase().includes(keyword) ||
                    (c.table_area || '').toLowerCase().includes(keyword) ||
                    (c.channel_label || '').toLowerCase().includes(keyword)
                );
            },

            get mergeSelectedList() {
                return this.mergeCandidates.filter((c) => this.mergeSelectedIds.includes(c.id));
            },

            /** Tổng số món của các đơn đang tick, dùng cho dòng cảnh báo. */
            get mergeSelectedItemCount() {
                return this.mergeSelectedList.reduce((sum, c) => sum + (Number(c.item_count) || 0), 0);
            },

            toggleMerge(id) {
                this.mergeSelectedIds = this.mergeSelectedIds.includes(id)
                    ? this.mergeSelectedIds.filter((item) => item !== id)
                    : [...this.mergeSelectedIds, id];
            },

            /** Chuyển payload đơn thành một dòng trong danh sách gộp. */
            mergeCandidateFrom(order) {
                return {
                    id: order.id,
                    code: order.code,
                    type: order.type,
                    type_label: order.type_label,
                    table: order.table ? order.table.name : null,
                    table_area: order.table ? (order.table.area || null) : null,
                    channel_label: order.channel_label,
                    is_online: !!order.is_online,
                    total: Number(order.total) || 0,
                    total_text: order.total_text,
                    item_count: Number(order.item_count) || 0,
                    quantity_total: Number(order.quantity_total) || 0,
                    opened_for: order.opened_for,
                    is_today: true,
                    in_shift: true,
                    is_stale: false,
                };
            },

            openMerge() {
                if (!this.mergeCandidates.length) {
                    toast('Không có đơn đang mở nào khác để gộp.', 'error');
                    return;
                }

                this.mergeSearch = '';
                this.mergeSelectedIds = [];
                this.mergeDone = null;
                this.mergeOpen = true;
            },

            closeMerge() {
                if (this.mergeBusy) return;
                this.mergeOpen = false;
                this.mergeSelectedIds = [];
                this.mergeDone = null;
            },

            async confirmMerge() {
                if (this.mergeBusy || !this.mergeSelectedIds.length) return;

                const ids = [...this.mergeSelectedIds];
                this.mergeBusy = true;
                const sources = [];
                let movedCount = 0;
                let movedTotal = 0;

                try {
                    for (const id of ids) {
                        const candidate = this.mergeCandidates.find((c) => c.id === id);

                        if (!candidate) {
                            continue;
                        }

                        const result = await api('post', this.routes.merge, {
                            source_order_id: id,
                        });

                        this.order = result.order;
                        this.lastPayload = result.order;
                        this.mergeCandidates = this.mergeCandidates.filter((c) => c.id !== id);
                        movedCount += Number(result.moved_count) || 0;
                        movedTotal += Number(result.moved_total) || 0;
                        sources.push({
                            id: result.source.id,
                            code: result.source.code,
                            table: candidate.table,
                        });

                        if (result.released_table) {
                            const table = this.tables.find((t) => t.id === result.released_table.id);
                            if (table) {
                                table.status = 'available';
                                table.order_code = null;
                            }
                        }

                        this.mergeUndo = result.source
                            ? { id: result.source.id, code: result.source.code }
                            : null;
                    }

                    // Giữ modal mở ở màn hình kết quả để có nút hoàn tác.
                    this.mergeDone = {
                        sources,
                        source: sources.length === 1 ? sources[0] : null,
                        moved_count: movedCount,
                        moved_total: movedTotal,
                        moved_total_text: this.money(movedTotal),
                    };

                    // Panel kết quả đã hiện: không bắn toast trùng.
                    this.mergeSelectedIds = [];
                } catch (error) {
                    if (sources.length) {
                        this.mergeDone = {
                            sources,
                            source: sources.length === 1 ? sources[0] : null,
                            moved_count: movedCount,
                            moved_total: movedTotal,
                            moved_total_text: this.money(movedTotal),
                        };
                        this.mergeSelectedIds = [];
                    }

                    toast(error.message, 'error');
                } finally {
                    this.mergeBusy = false;
                }
            },

            /** Hoàn tác lần gộp vừa làm (server giới hạn 10 phút). */
            async undoMerge() {
                if (this.mergeBusy) return;

                this.mergeBusy = true;
                try {
                    const result = await api('post', this.routes.undoMerge, {});

                    this.order = result.order;
                    this.lastPayload = result.order;
                    this.mergeDone = null;
                    this.mergeUndo = null;
                    this.mergeOpen = false;

                    if (result.source) {
                        this.mergeCandidates = [
                            this.mergeCandidateFrom(result.source),
                            ...this.mergeCandidates.filter((c) => c.id !== result.source.id),
                        ];

                        if (result.source.table) {
                            const table = this.tables.find((t) => t.id === result.source.table.id);
                            if (table) {
                                table.status = 'occupied';
                                table.order_code = result.source.code;
                            }
                        }
                    }

                    toast(result.message || 'Đã hoàn tác gộp.');
                } catch (error) {
                    toast(error.message, 'error');
                } finally {
                    this.mergeBusy = false;
                }
            },

            /** Đóng các đơn mở quá 24h (bỏ quên) từ cảnh báo trong hộp gộp. */
            async closeStaleOrders() {
                if (this.staleCloseBusy || !this.mergeStaleOrders.length) return;

                const ids = this.mergeStaleOrders.map((c) => c.id);

                if (!window.confirm('Đóng ' + ids.length + ' đơn mở quá 24h? Đơn có món đã gửi bếp sẽ được bỏ qua.')) {
                    return;
                }

                this.staleCloseBusy = true;
                try {
                    const result = await api('post', this.routes.staleClose, { order_ids: ids });

                    // Bỏ các đơn đã đóng khỏi danh sách gộp rồi tính lại số còn lại.
                    const closedCodes = new Set(result.closed || []);
                    this.mergeCandidates = this.mergeCandidates.filter((c) => !closedCodes.has(c.code));
                    this.mergeStaleCount = this.mergeStaleOrders.length;

                    toast(result.message || 'Đã đóng đơn quá 24h.', (result.closed || []).length ? 'success' : 'error');
                } catch (error) {
                    toast(error.message, 'error');
                } finally {
                    this.staleCloseBusy = false;
                }
            },

            get filteredProducts() {
                const keyword = this.search.trim().toLowerCase();
                let products = [];

                this.catalog.forEach((category) => {
                    if (this.activeCategory === 0 || this.activeCategory === category.id) {
                        products = products.concat(category.products);
                    }
                });

                if (keyword) {
                    products = products.filter((p) => (p.name || '').toLowerCase().includes(keyword));
                }

                return products;
            },

            get sentItems() {
                return (this.order.items || []).filter((item) => item.is_sent);
            },

            get quickAmounts() {
                const total = Number(this.order.total) || 0;
                const base = [total, 50000, 100000, 200000, 500000];
                return [...new Set(base.map((n) => Math.ceil(n / 1000) * 1000))].filter((n) => n >= total).slice(0, 5);
            },

            money,
            initials,

            /** Chuỗi số tiền đã nhóm hàng nghìn, không kèm ký hiệu tiền tệ. */
            moneyInput(value) {
                const n = Math.max(0, Math.round(Number(value) || 0));
                return n ? new Intl.NumberFormat('vi-VN').format(n) : '';
            },

            setPaidAmount(amount) {
                this.paidAmount = Math.max(0, Math.round(Number(amount) || 0));
                this.paidText = this.moneyInput(this.paidAmount);
            },

            /**
             * Ô "Tiền khách đưa": hiển thị dạng 1.500.000 nhưng giá trị dùng để
             * thanh toán vẫn là số nguyên trong paidAmount.
             */
            onPaidInput(event) {
                const el = event.target;
                const raw = String(el.value || '');
                const caret = el.selectionStart === null ? raw.length : el.selectionStart;
                const digitsBefore = raw.slice(0, caret).replace(/\D/g, '').length;
                const digits = raw.replace(/\D/g, '').slice(0, 12);

                this.paidAmount = digits ? parseInt(digits, 10) : 0;
                this.paidText = this.moneyInput(this.paidAmount);
                el.value = this.paidText;

                // Giữ con trỏ ngay sau chữ số vừa gõ thay vì nhảy về cuối ô.
                let pos = 0;
                let seen = 0;
                while (pos < this.paidText.length && seen < digitsBefore) {
                    if (/\d/.test(this.paidText[pos])) seen += 1;
                    pos += 1;
                }
                // Alpine ghi lại x-bind:value ở microtask sau handler (đặt con trỏ
                // về cuối ô), nên phải chờ render xong mới trả con trỏ về đúng chỗ.
                const restoreCaret = () => {
                    try { el.setSelectionRange(pos, pos); } catch (e) { /* ignore */ }
                };
                if (this.$nextTick) {
                    this.$nextTick(restoreCaret);
                } else {
                    setTimeout(restoreCaret, 0);
                }
            },

            async chooseProduct(product) {
                if (!product.variants || !product.variants.length) {
                    toast('Món này chưa có giá bán.', 'error');
                    return;
                }

                const groups = product.modifier_groups || [];

                if (product.variants.length === 1 && !groups.length) {
                    await this.addVariant(product.variants[0], product);
                    return;
                }

                this.openPicker(product);
            },

            openPicker(product) {
                this.pickedProduct = product;
                this.pickerVariantId = product.variants[0]?.id || null;

                const picked = {};
                (product.modifier_groups || []).forEach((group) => {
                    const modifiers = group.modifiers || [];
                    let ids = modifiers.filter((m) => m.is_default).map((m) => m.id);

                    if (!ids.length && Number(group.min_select) > 0) {
                        ids = modifiers.slice(0, Math.max(1, Number(group.min_select))).map((m) => m.id);
                    }

                    picked[group.id] = ids;
                });

                this.pickedModifiers = picked;
            },

            get pickedGroups() {
                return this.pickedProduct?.modifier_groups || [];
            },

            get pickedVariant() {
                return (this.pickedProduct?.variants || []).find((v) => v.id === this.pickerVariantId) || null;
            },

            get pickedModifierPrice() {
                return this.pickedGroups.reduce((total, group) => {
                    const selected = this.pickedModifiers[group.id] || [];
                    return total + (group.modifiers || [])
                        .filter((m) => selected.includes(m.id))
                        .reduce((sum, m) => sum + Number(m.price || 0), 0);
                }, 0);
            },

            get pickedUnitPrice() {
                return Number(this.pickedVariant?.price || 0) + this.pickedModifierPrice;
            },

            get pickedUnitPriceText() {
                return money(this.pickedUnitPrice);
            },

            isModifierSelected(groupId, modifierId) {
                return (this.pickedModifiers[groupId] || []).includes(modifierId);
            },

            toggleModifier(group, modifier) {
                const current = [...(this.pickedModifiers[group.id] || [])];

                if (group.selection_type === 'single') {
                    const isOn = current.includes(modifier.id);

                    if (isOn && Number(group.min_select) === 0) {
                        this.pickedModifiers = { ...this.pickedModifiers, [group.id]: [] };
                    } else {
                        this.pickedModifiers = { ...this.pickedModifiers, [group.id]: [modifier.id] };
                    }

                    return;
                }

                const index = current.indexOf(modifier.id);
                if (index >= 0) {
                    current.splice(index, 1);
                } else {
                    const max = Number(group.max_select) || 0;
                    if (max > 0 && current.length >= max) {
                        toast('“' + group.name + '” chỉ chọn tối đa ' + max + ' mục.', 'error');
                        return;
                    }
                    current.push(modifier.id);
                }

                this.pickedModifiers = { ...this.pickedModifiers, [group.id]: current };
            },

            selectedModifierIds() {
                return this.pickedGroups.flatMap((group) => this.pickedModifiers[group.id] || []);
            },

            async addPicked() {
                const variant = this.pickedVariant;
                if (!variant) {
                    toast('Vui lòng chọn phân loại.', 'error');
                    return;
                }

                const missing = this.pickedGroups.find((group) =>
                    Number(group.min_select) > 0 && (this.pickedModifiers[group.id] || []).length < Number(group.min_select)
                );

                if (missing) {
                    toast('Vui lòng chọn "' + missing.name + '".', 'error');
                    return;
                }

                const info = this.pendingAddInfo(this.pickedProduct, variant, null);

                const ok = await this.mutate('post', this.routes.items, {
                    product_variant_id: variant.id,
                    quantity: 1,
                    modifiers: this.selectedModifierIds(),
                }, 'Đã thêm ' + (this.pickedProduct?.name || 'món'), {
                    op: 'item.add',
                    label: 'Thêm ' + (this.pickedProduct?.name || 'món'),
                    apply: (result) => this.afterQueuedAdd(result, info),
                });

                if (ok) this.pickedProduct = null;
            },

            async addVariant(variant, product) {
                const owner = product || this.findProductOfVariant(variant.id);
                this.pickedProduct = null;

                const info = this.pendingAddInfo(owner, variant, null);

                await this.mutate('post', this.routes.items, {
                    product_variant_id: variant.id,
                    quantity: 1,
                    modifiers: [],
                }, 'Đã thêm ' + variant.name, {
                    op: 'item.add',
                    label: 'Thêm ' + ((owner && owner.name) || variant.name),
                    apply: (result) => this.afterQueuedAdd(result, info),
                });
            },

            findProductOfVariant(variantId) {
                for (const category of this.catalog || []) {
                    const found = (category.products || []).find((product) =>
                        (product.variants || []).some((variant) => variant.id === variantId)
                    );
                    if (found) return found;
                }
                return null;
            },

            async adjust(item, delta) {
                if (!item || this.busy) return;

                const quantity = Number(item.quantity) + delta;

                // Giảm về 0: bỏ món luôn thay vì báo lỗi — thu ngân thao tác nhanh hơn.
                if (quantity < 1) {
                    await this.removeItem(item);
                    return;
                }

                await this.mutate('patch', this.routes.item.replace('__ID__', item.id), { quantity }, null, {
                    op: 'item.update',
                    label: 'Sửa số lượng ' + item.name,
                    targetItemId: item.id,
                    apply: (result) => {
                        if (result && result.removed) {
                            this.applyPendingItemRemove(item.id);
                            return;
                        }
                        this.applyPendingItemChange(item.id, { quantity });
                    },
                });
            },

            async removeItem(item) {
                const items = this.order.items || [];
                const index = items.findIndex((row) => row.id === item.id);
                const fallback = items[index + 1] || items[index - 1] || null;

                const ok = await this.mutate('delete', this.routes.itemDelete.replace('__ID__', item.id), null, 'Đã xóa món', {
                    op: 'item.delete',
                    label: 'Xóa ' + item.name,
                    targetItemId: item.id,
                    apply: () => this.applyPendingItemRemove(item.id),
                });

                if (ok && this.selectedItemId === item.id) {
                    this.selectedItemId = fallback ? fallback.id : null;
                }
            },

            async editItemNote(item) {
                const note = window.prompt('Ghi chú cho món "' + item.name + '":', item.note || '');
                if (note === null) return;
                await this.mutate('patch', this.routes.item.replace('__ID__', item.id), { note: note || null }, null, {
                    op: 'item.update',
                    label: 'Ghi chú ' + item.name,
                    targetItemId: item.id,
                    apply: (result) => {
                        if (result && result.removed) {
                            this.applyPendingItemRemove(item.id);
                            return;
                        }
                        this.applyPendingItemChange(item.id, { note: note || null });
                    },
                });
            },

            async applyDiscount() {
                const amount = Number(this.discountInput) || 0;
                const reason = (this.discountReason || '').trim();

                if (amount > 0 && !reason) {
                    toast('Vui lòng nhập lý do giảm giá.', 'error');
                    return;
                }

                const ok = await this.mutate(
                    'post',
                    this.routes.discount,
                    { discount_amount: amount, reason: reason || null },
                    'Đã cập nhật giảm giá',
                    {
                        op: 'order.discount',
                        label: 'Giảm giá ' + money(amount),
                        apply: () => {
                            this.order.discount_amount = amount;
                            this.recalcTotals();
                        },
                    }
                );

                if (ok) {
                    this.discountOpen = false;
                    this.discountReason = '';
                }
            },

            async saveNote() {
                const ok = await this.mutate('post', this.routes.note, this.noteForm, 'Đã lưu thông tin đơn', {
                    op: 'order.note',
                    label: 'Lưu thông tin đơn',
                });

                if (ok) {
                    this.customerResults = [];
                    this.customerQuery = '';
                    this.pointsInput = Number(this.order.points_redeemed) || 0;
                }

                this.noteOpen = false;
            },

            /* ------------------------------------------- loyalty */

            openPoints() {
                this.pointsInput = Number(this.order.points_redeemed) || 0;
                this.pointsOpen = true;

                this.$nextTick(() => {
                    const input = this.$refs.pointsInput;
                    if (input) { input.focus(); input.select(); }
                });
            },

            async applyPoints() {
                if (this.pointsBusy) return;

                const points = Math.max(0, Math.floor(Number(this.pointsInput) || 0));

                this.pointsBusy = true;
                try {
                    const result = await api('post', this.routes.points, { points });
                    this.order = result;
                    this.lastPayload = result;
                    this.pointsOpen = false;
                    toast(points > 0 ? 'Đã dùng ' + points + ' điểm' : 'Đã bỏ dùng điểm');
                } catch (error) {
                    toast(error.message, 'error');
                } finally {
                    this.pointsBusy = false;
                }
            },

            async clearPoints() {
                this.pointsInput = 0;
                await this.applyPoints();
            },

            async searchCustomers() {
                const query = String(this.customerQuery || '').trim();

                if (query.length < 2 || !this.routes.customerSearch) {
                    this.customerResults = [];
                    return;
                }

                this.customerSearching = true;
                try {
                    const result = await api('get', this.routes.customerSearch + '?q=' + encodeURIComponent(query));
                    this.customerResults = result.customers || [];
                } catch (error) {
                    this.customerResults = [];
                } finally {
                    this.customerSearching = false;
                }
            },

            pickCustomer(customer) {
                if (!customer) return;

                this.noteForm.customer_name = customer.name;
                this.noteForm.customer_phone = customer.phone;
                this.customerQuery = '';
                this.customerResults = [];
            },

            /* ------------------------------------------- promotions */

            async openPromotions() {
                this.promotionOpen = true;
                await this.loadPromotions();
            },

            async loadPromotions() {
                if (!this.routes.promotions) return;

                this.promotionLoading = true;
                try {
                    const result = await api('get', this.routes.promotions);
                    this.promotions = result.promotions || [];
                    if (result.order) {
                        this.order = result.order;
                        this.lastPayload = result.order;
                    }
                } catch (error) {
                    toast(error.message, 'error');
                } finally {
                    this.promotionLoading = false;
                }
            },

            async applyPromotion(promotion) {
                if (this.promotionBusy || !promotion.applicable) return;

                this.promotionBusy = true;
                try {
                    const result = await api('post', this.routes.promotions, { promotion_id: promotion.id });
                    this.order = result;
                    this.lastPayload = result;
                    if (result.promotions) this.promotions = result.promotions;
                    toast('Đã áp dụng ' + promotion.code);
                } catch (error) {
                    toast(error.message, 'error');
                } finally {
                    this.promotionBusy = false;
                }
            },

            async removePromotion() {
                if (this.promotionBusy) return;

                this.promotionBusy = true;
                try {
                    const result = await api('delete', this.routes.promotions);
                    this.order = result;
                    this.lastPayload = result;
                    if (result.promotions) this.promotions = result.promotions;
                    toast('Đã bỏ khuyến mãi');
                } catch (error) {
                    toast(error.message, 'error');
                } finally {
                    this.promotionBusy = false;
                }
            },

            async confirmOrder() {
                const hasUnsent = (this.order.items || []).some((item) => !item.is_sent);

                if (!hasUnsent) {
                    this.printKitchenTicket();
                    return;
                }

                const win = window.open('', 'kitchen_ticket', 'width=480,height=820');
                const ok = await this.mutate('post', this.routes.confirm, {}, 'Đã gửi bếp. Đơn chuyển sang Đang phục vụ.');
                const url = this.lastPayload?.kitchen_ticket;

                if (ok && url) {
                    if (win) {
                        win.location.href = url;
                    } else {
                        toast('Đã gửi bếp. Cho phép popup để tự in phiếu bếp.', 'error');
                    }
                } else if (win) {
                    win.close();
                }
            },

            async openPayment() {
                if (!this.order.items.length) return;

                const pending = await this.pendingSyncCount();
                if (pending > 0) {
                    toast('Còn ' + pending + ' thao tác chưa đồng bộ. Đợi đồng bộ xong mới thanh toán để tránh lệch tiền.', 'error');
                    return;
                }

                if (this.checkoutBlocked) {
                    toast('Bạn chưa mở ca làm việc. Mở ca trước khi thu tiền để doanh thu được tính đúng ca.', 'error');
                    return;
                }
                this.setPaidAmount(this.order.total);
                this.payMethod = 'cash';
                this.paidResult = null;
                this.paymentOpen = true;

                // Sẵn sàng cho thu ngân: bôi đen ô tiền khách đưa, gõ số rồi Enter/F2.
                this.$nextTick(() => {
                    const input = this.$refs.paidInput;
                    if (!input) return;
                    input.focus();
                    input.select();
                });
            },

            /**
             * Vẽ mã VietQR động cho hộp thoại Thanh toán → Chuyển khoản.
             * Chạy trong Alpine effect (x-effect) nên tự vẽ lại khi tổng tiền của đơn đổi.
             */
            renderVietQr(box) {
                if (!box || !this.vietQrConfig || !window.VietQr || !window.qrcode) return;

                const payload = window.VietQr.payload(
                    Math.round(Number(this.order.total) || 0),
                    this.vietQrConfig.bin,
                    this.vietQrConfig.account_no,
                    this.order.code
                );

                if (!payload || box.dataset.payload === payload) return;

                try {
                    const qr = window.qrcode(0, 'M');
                    qr.addData(payload);
                    qr.make();
                    box.innerHTML = qr.createSvgTag({
                        cellSize: 1,
                        margin: 4,
                        scalable: true,
                        alt: 'Mã VietQR chuyển khoản',
                    });
                    box.dataset.payload = payload;
                } catch (e) {
                    box.textContent = 'Không tạo được mã QR.';
                }
            },

            async submitPayment() {
                if (this.paying) return;

                const pending = await this.pendingSyncCount();
                if (pending > 0) {
                    toast('Còn ' + pending + ' thao tác chưa đồng bộ. Không thể thanh toán lúc này.', 'error');
                    return;
                }

                this.paying = true;
                try {
                    const result = await api('post', this.routes.checkout, {
                        payment_method: this.payMethod,
                        paid_amount: this.payMethod === 'cash' ? Number(this.paidAmount) : Number(this.order.total),
                    });

                    this.order = result.order;
                    this.paidResult = result;
                    checkoutSound.play();
                    toast('Thanh toán thành công. Tiền thừa: ' + result.change_text);
                    if (result.stock_warning) {
                        setTimeout(() => toast(result.stock_warning, 'warn'), 500);
                    }
                } catch (error) {
                    toast(error.message, 'error');
                } finally {
                    this.paying = false;
                }
            },

            printReceipt() {
                const url = this.paidResult?.receipt || this.routes.receipt;
                if (!url) return;
                const win = window.open(url, '_blank', 'width=480,height=820');
                if (!win) toast('Trình duyệt đã chặn cửa sổ in. Vui lòng cho phép popup.', 'error');
            },

            printPrebill() {
                if (!this.order.items.length) {
                    toast('Đơn chưa có món nào.', 'error');
                    return;
                }
                const win = window.open(this.routes.prebill, '_blank', 'width=480,height=820');
                if (!win) toast('Trình duyệt đã chặn cửa sổ in. Vui lòng cho phép popup.', 'error');
            },

            printKitchenTicket() {
                if (!this.order.items.length) {
                    toast('Đơn chưa có món nào.', 'error');
                    return;
                }
                const url = this.routes.kitchenTicket;
                if (!url) return;
                const win = window.open(url, '_blank', 'width=480,height=820');
                if (!win) toast('Trình duyệt đã chặn cửa sổ in. Vui lòng cho phép popup.', 'error');
            },

            printLabels() {
                if (!this.sentItems.length) {
                    toast('Chưa có món nào được gửi bếp.', 'error');
                    return;
                }
                const url = this.routes.labels;
                if (!url) return;
                const win = window.open(url, '_blank', 'width=420,height=720');
                if (!win) toast('Trình duyệt đã chặn cửa sổ in. Vui lòng cho phép popup.', 'error');
            },

            finishPayment() {
                window.location.href = this.paidResult?.redirect || this.routes.pos;
            },

            async cancelOrder() {
                if (this.busy) return;

                const reason = window.prompt(
                    'Hủy đơn ' + this.order.code + '. Nhập lý do hủy (bắt buộc):',
                    ''
                );

                if (reason === null) return;

                if (!reason.trim()) {
                    toast('Cần nhập lý do hủy đơn.', 'error');
                    return;
                }

                this.busy = true;
                try {
                    const result = await api('post', this.routes.cancel, { reason: reason.trim() });
                    toast('Đã hủy đơn.');
                    setTimeout(() => { window.location.href = result.redirect || this.routes.pos; }, 700);
                } catch (error) {
                    toast(error.message, 'error');
                } finally {
                    this.busy = false;
                }
            },

            async mutate(method, url, body, successMessage, offline) {
                if (this.busy) return false;
                this.busy = true;
                try {
                    const queueOptions = offline
                        ? Object.assign({ orderId: this.order && this.order.id }, offline)
                        : undefined;

                    const result = await api(method, url, body, queueOptions);
                    this.order = result;
                    this.lastPayload = result;
                    if (successMessage) toast(successMessage);
                    if (result.promotion_notice) toast(result.promotion_notice, 'error');
                    return true;
                } catch (error) {
                    if (error.queued) {
                        toast(error.message, 'warn');
                        return true;
                    }
                    toast(error.message, 'error');
                    return false;
                } finally {
                    this.busy = false;
                }
            },
        };
    };
})();
