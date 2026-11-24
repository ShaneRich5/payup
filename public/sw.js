/**
 * PayUp's service worker. It makes the app installable and keeps it from
 * showing the browser's "no internet" page, without ever caching a page:
 * pages hold one person's bills and must always come fresh from the server.
 *
 * - Page loads go to the network; offline, they get /offline.html instead.
 * - Built assets under /build/assets/ have content hashes in their names, so
 *   they never change and are served from the cache once fetched.
 * - Everything else (Inertia visits, the API, POSTs) is left alone.
 *
 * Bump VERSION when offline.html or the files it uses change.
 */
const VERSION = 'v1';
const SHELL_CACHE = `payup-shell-${VERSION}`;
const ASSET_CACHE = 'payup-assets';
const MAX_ASSETS = 80;
const OFFLINE_URL = '/offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(SHELL_CACHE)
            .then((cache) => cache.addAll([OFFLINE_URL, '/favicon.svg']))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter(
                            (key) =>
                                key.startsWith('payup-shell-') &&
                                key !== SHELL_CACHE,
                        )
                        .map((key) => caches.delete(key)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() => caches.match(OFFLINE_URL)),
        );

        return;
    }

    if (url.pathname.startsWith('/build/assets/')) {
        event.respondWith(fromAssetCache(request));
    }
});

async function fromAssetCache(request) {
    const cache = await caches.open(ASSET_CACHE);
    const cached = await cache.match(request);

    if (cached) {
        return cached;
    }

    const response = await fetch(request);

    if (response.ok) {
        await cache.put(request, response.clone());
        await trimAssetCache(cache);
    }

    return response;
}

/**
 * Each deploy adds new hashed files; drop the oldest so old builds don't
 * pile up on the phone.
 */
async function trimAssetCache(cache) {
    const keys = await cache.keys();

    await Promise.all(
        keys
            .slice(0, Math.max(0, keys.length - MAX_ASSETS))
            .map((key) => cache.delete(key)),
    );
}
