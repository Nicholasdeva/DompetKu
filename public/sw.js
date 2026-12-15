const CACHE_PREFIX = 'dompetku-static-';
const CACHE_NAME = `${CACHE_PREFIX}v3`;
const STATIC_ASSETS = [
    '/images/dompetku-logo-horizontal.png',
    '/favicon.png',
    '/apple-touch-icon.png',
    '/icons/dompetku-192.png',
    '/icons/dompetku-512.png',
    '/icons/dompetku-maskable-512.png',
    '/offline.html',
];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE_NAME).then((cache) => cache.addAll(STATIC_ASSETS)));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((key) => key.startsWith(CACHE_PREFIX) && key !== CACHE_NAME).map((key) => caches.delete(key)))));
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    const requestUrl = new URL(event.request.url);

    if (event.request.method !== 'GET' || requestUrl.origin !== self.location.origin) {
        return;
    }

    if (STATIC_ASSETS.includes(requestUrl.pathname)) {
        event.respondWith(caches.open(CACHE_NAME).then(async (cache) => {
            const cached = await cache.match(event.request);

            return cached || fetch(event.request);
        }));

        return;
    }

    if (event.request.mode === 'navigate') {
        event.respondWith(fetch(event.request).catch(async () => {
            const cache = await caches.open(CACHE_NAME);

            return cache.match('/offline.html');
        }));
    }
});
