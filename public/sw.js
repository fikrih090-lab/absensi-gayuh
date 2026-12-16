const CACHE_VERSION = 'absensi-gayuhnet-v7';
const OFFLINE_URL = '/offline.html';

const PRECACHE_ASSETS = [
    OFFLINE_URL,
    '/manifest.webmanifest',
    '/favicon-32x32.png',
    '/apple-touch-icon.png',
    '/icons/icon-192x192.png',
    '/icons/icon-512x512.png',
    '/images/logo-gayuh.webp',
];

const STATIC_PATH_PREFIXES = ['/build/', '/icons/', '/images/', '/models/'];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE_VERSION)
            .then((cache) => cache.addAll(PRECACHE_ASSETS))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter((key) => key !== CACHE_VERSION)
                        .map((key) => caches.delete(key))
                )
            )
            .then(() => self.clients.claim())
    );
});

self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    // Only intercept same-origin requests and strictly never cache private media or auth routes.
    if (url.origin !== self.location.origin) {
        return;
    }

    // Never intercept private media, logout, or file export downloads (Excel/PDF).
    if (
        url.pathname.startsWith('/media/') ||
        url.pathname === '/logout' ||
        url.pathname.includes('/export/')
    ) {
        return;
    }

    // Network-First for all HTML page navigations so Laravel sessions, CSRF tokens, and WIB time stay fresh.
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(async () => {
                const cache = await caches.open(CACHE_VERSION);
                return (await cache.match(OFFLINE_URL)) || Response.error();
            })
        );
        return;
    }

    // Stale-While-Revalidate for public static assets (Vite build, icons, brand images).
    const isStaticAsset =
        STATIC_PATH_PREFIXES.some((prefix) => url.pathname.startsWith(prefix)) ||
        url.pathname === '/manifest.webmanifest' ||
        url.pathname === '/favicon.ico' ||
        url.pathname === '/favicon-32x32.png' ||
        url.pathname === '/apple-touch-icon.png';

    if (!isStaticAsset) {
        return;
    }

    event.respondWith(
        caches.open(CACHE_VERSION).then(async (cache) => {
            const cached = await cache.match(request);

            // Model weights under /models/ are immutable binaries; serve Cache-First to avoid re-downloading ~6MB per visit.
            if (cached && url.pathname.startsWith('/models/')) {
                return cached;
            }

            const networkPromise = fetch(request)
                .then((response) => {
                    if (response && response.status === 200 && response.type === 'basic') {
                        cache.put(request, response.clone());
                    }
                    return response;
                })
                .catch(() => cached || Response.error());

            return cached || networkPromise;
        })
    );
});
