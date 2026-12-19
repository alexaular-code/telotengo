/* ============================================================================
 *  TELOTENGO · SERVICE WORKER v1.0
 * ============================================================================ */
const CACHE_VERSION = 'telotengo-v1.0.0';
const CACHE_ESTATICOS = CACHE_VERSION + '-static';
const CACHE_DINAMICO  = CACHE_VERSION + '-dynamic';

const ESTATICOS_PRECACHE = [
    './',
    './manifest.json',
    './assets/logo.png',
    'https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js'
];

const NUNCA_CACHEAR = ['?api=1', '?action='];

self.addEventListener('install', event => {
    event.waitUntil(
        caches.open(CACHE_ESTATICOS)
            .then(cache => cache.addAll(ESTATICOS_PRECACHE).catch(()=>{}))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys().then(keys =>
            Promise.all(keys.filter(k => !k.startsWith(CACHE_VERSION)).map(k => caches.delete(k)))
        ).then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', event => {
    const req = event.request;
    const url = new URL(req.url);
    if (req.method !== 'GET') return;
    if (NUNCA_CACHEAR.some(p => url.href.includes(p))) return;
    const permitido = url.origin === self.location.origin
        || url.hostname.includes('cdn.jsdelivr.net');
    if (!permitido) return;
    if (req.destination === 'style' || req.destination === 'script' ||
        req.destination === 'image' || req.destination === 'font') {
        event.respondWith(cacheFirst(req, CACHE_ESTATICOS)); return;
    }
    event.respondWith(networkFirst(req, CACHE_DINAMICO));
});

async function cacheFirst(req, cacheName) {
    const cache = await caches.open(cacheName);
    const cached = await cache.match(req);
    if (cached) return cached;
    try { const res = await fetch(req); if (res.ok) cache.put(req, res.clone()); return res; }
    catch { return new Response('Offline', { status: 503 }); }
}
async function networkFirst(req, cacheName) {
    const cache = await caches.open(cacheName);
    try {
        const res = await fetch(req);
        if (res.ok) cache.put(req, res.clone());
        return res;
    } catch {
        const cached = await cache.match(req);
        if (cached) return cached;
        return new Response(
            '<html><body style="font-family:sans-serif;text-align:center;padding:50px;background:#fffbeb"><h1>🛵 TeloTengo</h1><p>Sin conexión</p></body></html>',
            { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
        );
    }
}
console.log('[SW] TeloTengo registrado');