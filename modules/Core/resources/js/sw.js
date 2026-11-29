// The member app's service worker (DESIGN.md §8). Served by ServiceWorkerController,
// which fills in the version and the precache list. Same-origin GET requests only;
// nothing is written while offline.
const VERSION = '__VERSION__';
const CACHE = `app-shell-${VERSION}`;
const PRECACHE = __PRECACHE__;
const NEVER = ['/admin', '/union', '/livewire', '/install', '/sign-in'];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE)
            .then((cache) => cache.addAll(PRECACHE))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys
                .filter((key) => key.startsWith('app-shell-') && key !== CACHE)
                .map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

function skipped(url) {
    return NEVER.some((prefix) => url.pathname === prefix || url.pathname.startsWith(prefix + '/') || url.pathname.startsWith(prefix + '-'))
        || url.pathname.startsWith('/livewire');
}

function cacheFirst(request) {
    return caches.match(request).then((cached) => cached || fetch(request).then((response) => {
        if (response.ok) {
            const copy = response.clone();
            caches.open(CACHE).then((cache) => cache.put(request, copy));
        }
        return response;
    }));
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin || skipped(url)) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match('/offline')));
        return;
    }

    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/app-icon')) {
        event.respondWith(cacheFirst(request));
    }
});
