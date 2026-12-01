// The member app's service worker (DESIGN.md §8). Served by ServiceWorkerController,
// which fills in the version and the precache list. Same-origin GET requests only;
// nothing is written while offline.
const VERSION = '__VERSION__';
const CACHE = `app-shell-${VERSION}`;
const PRECACHE = __PRECACHE__;
const NEVER = ['/admin', '/union', '/livewire', '/install', '/sign-in'];

// The offline member card (ADR-034): one page in its own cache, only while the
// server marks it cacheable and only until its expiry. Removed when the server
// answers anything else for it, or when a page says X-Clear-Offline: card.
const CARD_CACHE = 'member-card-v1';
const CARD_PAGE = '/app/card/offline';
const CARD_TAB = '/app/card';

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

function dropCard() {
    return caches.delete(CARD_CACHE);
}

// Network first; the response decides whether the saved copy stays.
function saveCard(request) {
    return fetch(request).then((response) => {
        const own = !response.redirected && new URL(response.url || request.url).pathname === CARD_PAGE;
        if (response.status === 200 && own && response.headers.get('X-Card-Cacheable') === '1') {
            const copy = response.clone();
            return caches.open(CARD_CACHE).then((cache) => cache.put(CARD_PAGE, copy)).then(() => response);
        }
        return dropCard().then(() => response);
    }, () => savedCard().then((saved) => saved || Response.error()));
}

// The saved copy while its X-Card-Expires (unix seconds) is still ahead.
function savedCard() {
    return caches.open(CARD_CACHE)
        .then((cache) => cache.match(CARD_PAGE, { ignoreVary: true }))
        .then((saved) => {
            const expires = saved ? Number(saved.headers.get('X-Card-Expires')) : 0;
            if (saved && expires * 1000 > Date.now()) {
                return saved;
            }
            return saved ? dropCard().then(() => undefined) : undefined;
        });
}

function clearIfAsked(response) {
    return response.headers.get('X-Clear-Offline') === 'card' ? dropCard().then(() => response) : response;
}

function navigate(request, url) {
    return fetch(request).then(clearIfAsked, () => (url.pathname === CARD_TAB
        ? savedCard().then((saved) => saved || caches.match('/offline'))
        : caches.match('/offline')));
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    // Sign-in screens are never cached, but their answer may clear the card.
    if (request.mode === 'navigate' && (url.pathname === '/sign-in' || url.pathname.startsWith('/sign-in/'))) {
        event.respondWith(fetch(request).then(clearIfAsked));
        return;
    }

    if (skipped(url)) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(navigate(request, url));
        return;
    }

    if (url.pathname === CARD_PAGE) {
        event.respondWith(saveCard(request));
        return;
    }

    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/app-icon')) {
        event.respondWith(cacheFirst(request));
    }
});
