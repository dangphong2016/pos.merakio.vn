/*!
 * POS SieuThiTraSua - service worker (PWA app shell).
 *
 * - Trang POS da xem duoc cache lai: rot Wi-Fi van mo lai duoc giao dien.
 * - Tai nguyen tinh (/assets/...) dung stale-while-revalidate.
 * - Khong cache request JSON/AJAX: du lieu don hang phai tuoi.
 * - Khong cache request ghi (POST/PATCH/DELETE); cac thao tac do di qua
 *   hang doi IndexedDB cua trang (xem assets/js/offline-queue.js).
 */
'use strict';

const VERSION = 'pos-shell-v5';
const CACHE = VERSION;
const PRECACHE = [
    '/manifest.json',
    '/favicon.ico',
    '/assets/css/bootstrap.min.css',
    '/assets/css/bootstrap-icons.css',
    '/assets/css/pos.css',
    '/assets/js/bootstrap.bundle.min.js',
    '/assets/js/alpine.min.js',
    '/assets/js/pos.js',
    '/assets/js/offline-queue.js',
];

const NAV_TIMEOUT = 4500;

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(CACHE);
        await Promise.all(PRECACHE.map((url) => cache.add(new Request(url, { credentials: 'same-origin' }))
            .catch(() => null)));
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key)));
        await self.clients.claim();
    })());
});

self.addEventListener('message', (event) => {
    const data = event.data || {};
    if (data.type === 'SKIP_WAITING') self.skipWaiting();
    if (data.type === 'CLEAR_PAGES') {
        // Dang xuat: bo cac trang POS da cache de nguoi dung ke tiep
        // khong thay du lieu cua phien truoc khi offline.
        event.waitUntil((async () => {
            const cache = await caches.open(CACHE);
            const requests = await cache.keys();
            await Promise.all(requests
                .filter((request) => {
                    const path = new URL(request.url).pathname;
                    return path.startsWith('/pos') || path.startsWith('/auth') || path.startsWith('/bill');
                })
                .map((request) => cache.delete(request)));
        })());
    }
    if (data.type === 'PING') event.source && event.source.postMessage({ type: 'PONG', version: VERSION });
});

const isAsset = (url) => url.pathname.startsWith('/assets/')
    || url.pathname === '/manifest.json'
    || url.pathname === '/favicon.ico';

const isHtmlNavigation = (request) => request.mode === 'navigate';

const isCacheableResponse = (response) => response
    && response.status === 200
    && !response.redirected
    && (response.type === 'basic' || response.type === 'default');

async function networkFirst(request, timeout) {
    const cache = await caches.open(CACHE);

    const network = fetch(request).then(async (response) => {
        if (isCacheableResponse(response)) {
            try { await cache.put(request, response.clone()); } catch (e) { /* quota */ }
        }
        return response;
    });

    if (!timeout) {
        try {
            return await network;
        } catch (e) {
            const cached = await cache.match(request, { ignoreSearch: false });
            if (cached) return cached;
            throw e;
        }
    }

    try {
        return await Promise.race([
            network,
            new Promise((_, reject) => setTimeout(() => reject(new Error('timeout')), timeout)),
        ]);
    } catch (e) {
        const cached = await cache.match(request, { ignoreSearch: false });
        if (cached) return cached;
        const shell = await cache.match('/pos', { ignoreSearch: true });
        if (isHtmlNavigation(request) && shell) return shell;
        if (isHtmlNavigation(request)) {
            return new Response(
                '<!doctype html><html lang="vi"><head><meta charset="utf-8">'
                + '<meta name="viewport" content="width=device-width,initial-scale=1">'
                + '<title>POS - Mat ket noi</title>'
                + '<style>body{font-family:system-ui,sans-serif;background:#f6f4f1;color:#2b2320;'
                + 'display:grid;place-items:center;min-height:100vh;margin:0;text-align:center;padding:24px}'
                + 'h1{font-size:20px}button{margin-top:16px;padding:10px 18px;border:0;border-radius:10px;'
                + 'background:#7a4a2f;color:#fff;font-weight:600;font-size:15px}</style></head><body>'
                + '<div><h1>Mat ket noi mang</h1>'
                + '<p>Trang nay chua duoc luu tren may. Hay ket noi Wi-Fi/Internet roi thu lai.</p>'
                + '<button onclick="location.reload()">Thu lai</button></div></body></html>',
                { status: 200, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
            );
        }
        throw e;
    }
}

async function staleWhileRevalidate(request) {
    const cache = await caches.open(CACHE);
    // Khá»›p chÃ­nh xÃ¡c cáº£ query ?v=filemtime: file má»›i (version má»›i) pháº£i Ä‘Æ°á»£c
    // táº£i láº¡i thay vÃ¬ tráº£ báº£n cÅ© trong cache.
    const cached = await cache.match(request);

    const network = fetch(request).then(async (response) => {
        if (isCacheableResponse(response)) {
            try { await cache.put(request, response.clone()); } catch (e) { /* quota */ }
        }
        return response;
    }).catch(() => null);

    return cached || network || Response.error();
}

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') return;

    let url;
    try { url = new URL(request.url); } catch (e) { return; }

    if (url.origin !== self.location.origin) return;

    // AJAX/JSON: khong cache, de trinh duyet xu ly truc tiep (va bao loi mang).
    const accept = request.headers.get('accept') || '';
    if (request.headers.get('x-requested-with') || accept.includes('application/json')) return;

    if (url.pathname.startsWith('/__openclaw__/')) return;

    if (isHtmlNavigation(request)) {
        event.respondWith(networkFirst(request, NAV_TIMEOUT));
        return;
    }

    if (isAsset(url)) {
        event.respondWith(staleWhileRevalidate(request));
        return;
    }

    // GET khac trong cung origin: network-first de du lieu tuoi.
    event.respondWith(networkFirst(request, 0).catch(() => Response.error()));
});

