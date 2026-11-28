/*!
 * POS SieuThiTraSua - hang doi thao tac offline (IndexedDB).
 *
 * Quan hay rot Wi-Fi: cac thao tac ghi (them mon, sua so luong, xoa mon,
 * ghi chu don, giam gia) duoc luu tam vao IndexedDB va tu dong gui lai khi
 * co mang. Moi request duoc gan X-Idempotency-Key de server khong ap dung
 * hai lan neu phai thu lai.
 *
 * API: window.POSQueue
 *   enqueue(input) -> {record, merged, removed, mergedAdd}
 *   all(), pendingCount(), failedCount(), clear(), remove(id), retry(id)
 *   flush({force}), onChange(fn)
 */
(function () {
    'use strict';

    if (window.POSQueue) return;

    const DB_NAME = 'pos-offline';
    const DB_VERSION = 1;
    const STORE = 'actions';
    const PENDING = 'pending';
    const FAILED = 'failed';
    const CSRF_ENDPOINT = '/pos/csrf-token';
    const EVENT_CHANGE = 'pos-queue-change';
    const EVENT_SYNCED = 'pos-queue-synced';

    let dbPromise = null;
    let flushing = false;
    let lastError = '';
    let localIdSeq = 0;
    let scheduleTimer = null;
    let listeners = [];
    let counts = { pending: 0, failed: 0 };
    let lastSyncAt = null;

    const nowIso = () => new Date().toISOString();

    const uuid = () => {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        return 'k-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10);
    };

    const nextLocalId = () => {
        localIdSeq += 1;
        // ID am de khong bao gio trung ID that cua server.
        return -(Date.now() % 1e9 * 10 + (localIdSeq % 10));
    };

    /* ----------------------------------------------------------- IndexedDB */

    function openDb() {
        if (dbPromise) return dbPromise;

        dbPromise = new Promise((resolve, reject) => {
            if (!window.indexedDB) {
                reject(new Error('Trinh duyet khong ho tro IndexedDB.'));
                return;
            }

            const request = indexedDB.open(DB_NAME, DB_VERSION);

            request.onupgradeneeded = () => {
                const db = request.result;
                if (!db.objectStoreNames.contains(STORE)) {
                    const store = db.createObjectStore(STORE, { keyPath: 'id', autoIncrement: true });
                    store.createIndex('status', 'status', { unique: false });
                    store.createIndex('createdAt', 'createdAt', { unique: false });
                }
            };

            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error || new Error('Khong mo duoc IndexedDB.'));
        }).catch((error) => {
            dbPromise = null;
            throw error;
        });

        return dbPromise;
    }

    function withStore(mode, fn) {
        return openDb().then((db) => new Promise((resolve, reject) => {
            const tx = db.transaction(STORE, mode);
            const store = tx.objectStore(STORE);
            let result;

            try {
                result = fn(store);
            } catch (error) {
                reject(error);
                return;
            }

            tx.oncomplete = () => resolve(result && result.__request ? result.__request.result : result);
            tx.onerror = () => reject(tx.error || new Error('Loi IndexedDB.'));
            tx.onabort = () => reject(tx.error || new Error('IndexedDB bi huy.'));
        }));
    }

    const requestResult = (request) => ({ __request: request });

    function readAll() {
        return withStore('readonly', (store) => requestResult(store.getAll()))
            .then((rows) => (rows || []).filter(Boolean).sort((a, b) => a.id - b.id));
    }

    function putRecord(record) {
        return withStore('readwrite', (store) => requestResult(store.put(record)));
    }

    function deleteRecord(id) {
        return withStore('readwrite', (store) => requestResult(store.delete(id)));
    }

    function clearStore() {
        return withStore('readwrite', (store) => requestResult(store.clear()));
    }

    /* --------------------------------------------------------------- state */

    function notify() {
        document.dispatchEvent(new CustomEvent(EVENT_CHANGE, { detail: { ...counts, lastError, lastSyncAt } }));
        listeners.forEach((fn) => {
            try { fn({ ...counts, lastError, lastSyncAt }); } catch (e) { /* ignore */ }
        });
        render();
        broadcast();
    }

    async function refreshCounts() {
        try {
            const rows = await readAll();
            counts = {
                pending: rows.filter((r) => r.status === PENDING).length,
                failed: rows.filter((r) => r.status === FAILED).length,
            };
        } catch (e) {
            counts = { pending: 0, failed: 0 };
        }
        return counts;
    }

    /* -------------------------------------------------------------- public */

    function canQueue(method) {
        return ['POST', 'PATCH', 'PUT', 'DELETE'].includes(String(method || '').toUpperCase());
    }

    async function enqueue(input) {
        const method = String(input.method || 'POST').toUpperCase();
        const base = {
            key: uuid(),
            op: input.op || 'mutation',
            label: input.label || 'Thao tac',
            method,
            url: input.url,
            body: input.body ?? null,
            orderId: input.orderId ?? null,
            targetItemId: input.targetItemId ?? null,
            userId: input.userId ?? null,
            localId: null,
            status: PENDING,
            attempts: 0,
            lastError: '',
            createdAt: nowIso(),
        };

        let rows = [];
        try { rows = await readAll(); } catch (e) { rows = []; }

        const pendingRows = rows.filter((r) => r.status === PENDING);
        const findAdd = (localId) => pendingRows.find((r) => r.op === 'item.add' && r.localId === localId);
        const findUpdate = (itemId) => pendingRows.find((r) => r.op === 'item.update' && r.targetItemId === itemId);

        // Sua / xoa mot mon vua them luc offline -> gop vao chinh ban ghi them.
        if (input.op === 'item.update' && Number(input.targetItemId) < 0) {
            const add = findAdd(Number(input.targetItemId));
            if (add) {
                add.body = Object.assign({}, add.body || {}, input.body || {});
                await putRecord(add);
                await refreshCounts();
                notify();
                return { record: add, merged: true, removed: false, mergedAdd: false };
            }
        }

        if (input.op === 'item.delete' && Number(input.targetItemId) < 0) {
            const add = findAdd(Number(input.targetItemId));
            if (add) {
                await deleteRecord(add.id);
                await refreshCounts();
                notify();
                return { record: null, merged: true, removed: true, mergedAdd: false };
            }
        }

        // Xoa mot mon that: bo cac cap nhat dang cho cua mon do (khong can gui).
        if (input.op === 'item.delete') {
            const update = findUpdate(Number(input.targetItemId));
            if (update) await deleteRecord(update.id);
        }

        // Cap nhat so luong / ghi chu mon that: gop cac thay doi lien tiep.
        if (input.op === 'item.update') {
            const existing = findUpdate(Number(input.targetItemId));
            if (existing) {
                existing.body = Object.assign({}, existing.body || {}, input.body || {});
                existing.label = input.label || existing.label;
                existing.createdAt = nowIso();
                await putRecord(existing);
                await refreshCounts();
                notify();
                return { record: existing, merged: true, removed: false, mergedAdd: false };
            }
        }

        // Giam gia / ghi chu don: chi giu ban ghi moi nhat.
        if (input.op === 'order.discount' || input.op === 'order.note') {
            const dup = pendingRows.find((r) => r.op === input.op && r.orderId === base.orderId);
            if (dup) {
                dup.body = base.body;
                dup.label = base.label;
                dup.createdAt = nowIso();
                await putRecord(dup);
                await refreshCounts();
                notify();
                return { record: dup, merged: true, removed: false, mergedAdd: false };
            }
        }

        // Them trung y nguyen mot mon (cung bien the + modifier + ghi chu): cong don so luong.
        if (input.op === 'item.add') {
            const key = JSON.stringify([input.body?.product_variant_id, input.body?.modifiers || [], input.body?.note || null]);
            const dup = pendingRows.find((r) => r.op === 'item.add' && r.orderId === base.orderId
                && JSON.stringify([r.body?.product_variant_id, r.body?.modifiers || [], r.body?.note || null]) === key);
            if (dup) {
                dup.body = Object.assign({}, dup.body, {
                    quantity: Number(dup.body?.quantity || 1) + Number(input.body?.quantity || 1),
                });
                dup.createdAt = nowIso();
                await putRecord(dup);
                await refreshCounts();
                notify();
                return { record: dup, merged: true, removed: false, mergedAdd: true };
            }

            base.localId = nextLocalId();
        }

        const key = await putRecord(base);
        base.id = key;
        await refreshCounts();
        notify();

        return { record: base, merged: false, removed: false, mergedAdd: false };
    }

    async function pendingCount() {
        await refreshCounts();
        return counts.pending;
    }

    async function failedCount() {
        await refreshCounts();
        return counts.failed;
    }

    async function clear() {
        await clearStore();
        await refreshCounts();
        notify();
    }

    async function remove(id) {
        await deleteRecord(id);
        await refreshCounts();
        notify();
    }

    async function retry(id) {
        const rows = await readAll();
        const row = rows.find((r) => r.id === id);
        if (!row) return;
        row.status = PENDING;
        row.lastError = '';
        await putRecord(row);
        await refreshCounts();
        notify();
        scheduleFlush(50);
    }

    /* ---------------------------------------------------------------- sync */

    function currentCsrf() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return (meta && meta.content) || (window.POS && window.POS.csrf) || '';
    }

    function setCsrf(token) {
        if (!token) return;
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) meta.content = token;
        if (window.POS) window.POS.csrf = token;
    }

    async function refreshCsrf() {
        try {
            const response = await fetch(CSRF_ENDPOINT, {
                method: 'GET',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            const type = response.headers.get('content-type') || '';
            if (!response.ok || type.indexOf('json') < 0) return '';
            const data = await response.json();
            if (!data || !data.token) return '';
            setCsrf(data.token);
            return data.token;
        } catch (e) {
            return '';
        }
    }

    async function send(item) {
        let token = currentCsrf();

        const doFetch = (csrf) => fetch(item.url, {
            method: item.method,
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
                'X-Idempotency-Key': item.key,
            },
            body: item.body ? JSON.stringify(item.body) : undefined,
            credentials: 'same-origin',
        });

        let response;
        try {
            response = await doFetch(token);
        } catch (e) {
            return { type: 'network' };
        }

        if (response.status === 419) {
            const fresh = await refreshCsrf();
            if (!fresh) return { type: 'auth' };
            try {
                response = await doFetch(fresh);
            } catch (e) {
                return { type: 'network' };
            }
            if (response.status === 419) return { type: 'auth' };
        }

        if (response.status === 401) return { type: 'auth' };

        let data = null;
        const type = response.headers.get('content-type') || '';
        if (type.indexOf('json') >= 0) {
            try { data = await response.json(); } catch (e) { data = null; }
        }

        if (response.redirected && !data) return { type: 'auth' };

        if (response.ok) return { type: 'ok', data };
        if (response.status >= 500) return { type: 'network' };

        const message = (data && (data.message
            || (data.errors && Object.values(data.errors)[0] && Object.values(data.errors)[0][0])))
            || ('May chu tu choi (HTTP ' + response.status + ').');

        return { type: 'failed', message };
    }

    async function flush(options) {
        const force = !!(options && options.force);

        if (flushing) return { skipped: true };
        if (navigator.onLine === false) return { offline: true };
        if (!currentCsrf()) {
            // Trang khong con token (vi du dang o trang khac) - thu lay moi.
            const fresh = await refreshCsrf();
            if (!fresh) return { auth: true };
        }

        flushing = true;
        lastError = '';
        const summary = { ok: 0, failed: 0, remaining: 0, orderIds: [], auth: false, offline: false };
        const orderIds = new Set();
        const attempted = new Set();

        notify();

        try {
            for (let round = 0; round < 4; round += 1) {
                let rows;
                try {
                    rows = await readAll();
                } catch (e) {
                    lastError = 'Không đọc được hàng đợi trên máy.';
                    break;
                }

                const work = rows.filter((r) => (r.status === PENDING || (force && r.status === FAILED))
                    && !attempted.has(r.id));
                if (!work.length) break;

                let stop = false;

                for (const item of work) {
                    attempted.add(item.id);

                    // Hang doi thuoc tai khoan khac (ca truoc da dang xuat):
                    // khong gui de tranh ghi thao tac vao sai nguoi dung.
                    const currentUser = (window.POS && window.POS.user && window.POS.user.id) || null;
                    if (item.userId && currentUser && Number(item.userId) !== Number(currentUser)) {
                        item.status = FAILED;
                        item.lastError = 'Thao tác thuộc tài khoản khác (ca trước). Đăng nhập lại tài khoản đó hoặc bỏ thao tác này.';
                        await putRecord(item);
                        summary.failed += 1;
                        await refreshCounts();
                        notify();
                        continue;
                    }

                    if (navigator.onLine === false) {
                        summary.offline = true;
                        stop = true;
                        break;
                    }

                    const result = await send(item);

                    if (result.type === 'network') {
                        summary.offline = true;
                        stop = true;
                        break;
                    }

                    if (result.type === 'auth') {
                        summary.auth = true;
                        stop = true;
                        break;
                    }

                    if (result.type === 'failed') {
                        item.status = FAILED;
                        item.attempts = (item.attempts || 0) + 1;
                        item.lastError = result.message;
                        await putRecord(item);
                        summary.failed += 1;
                    } else {
                        await deleteRecord(item.id);
                        summary.ok += 1;
                        if (item.orderId) orderIds.add(Number(item.orderId));
                    }

                    await refreshCounts();
                    notify();
                }

                if (stop) break;
            }

            await refreshCounts();
            summary.remaining = counts.pending;
            summary.orderIds = Array.from(orderIds);
            lastSyncAt = summary.ok ? nowIso() : lastSyncAt;

            if (summary.ok && summary.orderIds.length) {
                document.dispatchEvent(new CustomEvent(EVENT_SYNCED, { detail: { ...summary } }));
            }

            if (summary.auth) {
                lastError = 'Phiên đăng nhập đã hết hạn. Đăng nhập lại để đồng bộ thao tác.';
            }

            if (summary.failed > 0 && window.posToast) {
                window.posToast('Có ' + summary.failed + ' thao tác chưa đồng bộ được. Mở nút hàng đợi để xem chi tiết.', 'error');
            } else if (summary.auth && window.posToast) {
                window.posToast(lastError, 'error');
            }
        } finally {
            flushing = false;
            notify();
        }

        return summary;
    }

    function scheduleFlush(delay) {
        if (scheduleTimer) clearTimeout(scheduleTimer);
        scheduleTimer = setTimeout(() => {
            scheduleTimer = null;
            if (navigator.onLine === false) return;
            pendingCount().then((n) => {
                if (n > 0) flush({ force: false });
            }).catch(() => {});
        }, typeof delay === 'number' ? delay : 800);
    }

    /* ------------------------------------------------------------------ UI */

    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));

    const timeText = (iso) => {
        try {
            return new Date(iso).toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' });
        } catch (e) {
            return '';
        }
    };

    let rendering = false;

    async function render() {
        if (rendering) return;
        rendering = true;

        try {
            const pill = document.getElementById('posSyncPill');
            const pillText = document.getElementById('posSyncText');
            const pillCount = document.getElementById('posSyncCount');
            const total = counts.pending + counts.failed;

            if (pill && pillText && pillCount) {
                pill.hidden = total === 0;
                pill.classList.toggle('is-busy', flushing);
                pill.classList.toggle('is-error', counts.failed > 0 && !flushing);
                pillCount.textContent = String(total);
                if (flushing) {
                    pillText.textContent = ' đang đồng bộ thao tác...';
                } else if (counts.failed > 0) {
                    pillText.textContent = ' thao tác chưa đồng bộ (' + counts.failed + ' lỗi)';
                } else {
                    pillText.textContent = ' thao tác chờ đồng bộ';
                }
            }

            const list = document.getElementById('posQueueList');
            const empty = document.getElementById('posQueueEmpty');
            const summary = document.getElementById('posQueueSummary');
            const syncBtn = document.getElementById('posQueueSyncBtn');
            const clearBtn = document.getElementById('posQueueClearBtn');

            if (summary) {
                if (lastError) {
                    summary.textContent = lastError;
                    summary.hidden = false;
                    summary.classList.add('is-error');
                } else if (total === 0) {
                    summary.textContent = 'Tất cả thao tác đã được lưu lên máy chủ.';
                    summary.hidden = false;
                    summary.classList.remove('is-error');
                } else if (flushing) {
                    summary.textContent = 'Đang gửi thao tác lên máy chủ...';
                    summary.hidden = false;
                    summary.classList.remove('is-error');
                } else {
                    summary.textContent = '';
                    summary.hidden = true;
                }
            }

            if (syncBtn) {
                syncBtn.disabled = flushing || total === 0 || navigator.onLine === false;
                syncBtn.innerHTML = flushing
                    ? '<span class="spinner-border spinner-border-sm me-1"></span> Đang đồng bộ'
                    : '<i class="bi bi-cloud-arrow-up me-1"></i> Đồng bộ ngay';
            }
            if (clearBtn) clearBtn.disabled = flushing || total === 0;

            if (list) {
                const rows = await readAll().catch(() => []);
                if (!rows.length) {
                    list.innerHTML = '';
                    if (empty) empty.hidden = false;
                } else {
                    if (empty) empty.hidden = true;
                    list.innerHTML = rows.map((row) => {
                        const failed = row.status === FAILED;
                        return '<li class="pos-queue__item' + (failed ? ' is-error' : '') + '">'
                            + '<div class="pos-queue__main">'
                            + '<div class="pos-queue__label">' + esc(row.label) + '</div>'
                            + '<div class="pos-queue__meta">' + esc(timeText(row.createdAt))
                            + (failed ? ' - Lỗi: ' + esc(row.lastError || 'không rõ') : ' - chờ đồng bộ')
                            + (row.attempts ? ' - đã thử ' + row.attempts + ' lần' : '')
                            + '</div></div>'
                            + '<div class="pos-queue__actions">'
                            + (failed ? '<button type="button" class="btn btn-sm btn-soft" data-queue-retry="' + row.id + '">Thử lại</button>' : '')
                            + '<button type="button" class="btn btn-sm btn-soft text-danger" data-queue-remove="' + row.id + '">Bỏ</button>'
                            + '</div></li>';
                    }).join('');
                }
            }
        } finally {
            rendering = false;
        }
    }

    function bindUi() {
        const pill = document.getElementById('posSyncPill');
        if (pill) {
            pill.addEventListener('click', (event) => {
                if (event.target.closest('[data-queue-sync]')) return;
                const modalEl = document.getElementById('posQueueModal');
                if (modalEl && window.bootstrap && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
            });
        }

        document.addEventListener('click', (event) => {
            const sync = event.target.closest('#posQueueSyncBtn');
            if (sync) {
                flush({ force: true }).then((result) => {
                    if (result && result.ok) window.posToast && window.posToast('Đã đồng bộ ' + result.ok + ' thao tác.');
                });
                return;
            }

            const clearBtn = event.target.closest('#posQueueClearBtn');
            if (clearBtn && !clearBtn.disabled) {
                if (window.confirm('Xóa toàn bộ thao tác đang chờ đồng bộ? Thao tác đã xóa sẽ KHÔNG được gửi lên máy chủ.')) {
                    clear();
                }
                return;
            }

            const retryBtn = event.target.closest('[data-queue-retry]');
            if (retryBtn) {
                retry(Number(retryBtn.getAttribute('data-queue-retry')));
                return;
            }

            const removeBtn = event.target.closest('[data-queue-remove]');
            if (removeBtn) {
                if (window.confirm('Bỏ thao tác này khỏi hàng đợi? Thao tác này sẽ không được gửi lên máy chủ.')) {
                    remove(Number(removeBtn.getAttribute('data-queue-remove')));
                }
            }
        });

        window.addEventListener('online', () => {
            if (window.posToast) window.posToast('Đã có mạng trở lại - đang đồng bộ thao tác...');
            scheduleFlush(600);
        });

        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') scheduleFlush(400);
        });

        setInterval(() => {
            if (navigator.onLine !== false) {
                pendingCount().then((n) => { if (n > 0) scheduleFlush(200); }).catch(() => {});
            }
        }, 45000);

        // Form POST (tao don mang ve...) khong the xep hang - chan som de khong mat du lieu.
        document.addEventListener('submit', (event) => {
            const form = event.target;
            if (!form || !form.tagName || form.tagName.toLowerCase() !== 'form') return;
            if (String(form.getAttribute('method') || 'GET').toUpperCase() === 'GET') return;
            if (navigator.onLine === false) {
                event.preventDefault();
                if (window.posToast) window.posToast('Mất kết nối mạng: chưa thể tạo đơn mới. Vui lòng đợi có mạng.', 'error');
            }
        }, true);
    }

    /* --------------------------------------------------------------- start */

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => { bindUi(); render(); scheduleFlush(1200); });
    } else {
        bindUi();
        render();
        scheduleFlush(1200);
    }

    // Cap nhat UI khi co thay doi tu tab khac (nhieu quay cung trinh duyet).
    let queueChannel = null;
    if ('BroadcastChannel' in window) {
        try {
            queueChannel = new BroadcastChannel('pos-offline-queue');
            queueChannel.onmessage = () => { refreshCounts().then(render).catch(() => {}); };
        } catch (e) { queueChannel = null; }
    }

    function broadcast() {
        if (!queueChannel) return;
        try { queueChannel.postMessage({ at: Date.now() }); } catch (e) { /* ignore */ }
    }

    window.POSQueue = {
        canQueue,
        enqueue,
        all: readAll,
        pendingCount,
        failedCount,
        clear,
        remove,
        retry,
        flush,
        refresh: () => refreshCounts().then(notify),
        onChange(fn) {
            if (typeof fn === 'function') listeners.push(fn);
        },
        get counts() { return { ...counts }; },
        get syncing() { return flushing; },
        get lastError() { return lastError; },
    };
})();
