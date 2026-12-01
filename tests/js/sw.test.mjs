// Rules for the member app's service worker (ADR-034, M3 S3.15). Runs the rendered
// worker (env SW_FILE, from /sw.js) in a vm context with a fake `self`, a fake Cache
// Storage and a stub fetch. Node built-ins only: node:test, node:assert, node:vm.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const ORIGIN = 'https://app.test';
const CARD = '/app/card/offline';
const SOURCE = readFileSync(process.env.SW_FILE ?? '', 'utf8');

// In-memory Cache Storage keyed by absolute URL.
class FakeCache {
    constructor() {
        this.entries = new Map();
    }
    key(request) {
        return new URL(typeof request === 'string' ? request : request.url, ORIGIN).href;
    }
    async match(request) {
        const found = this.entries.get(this.key(request));
        return found ? found.clone() : undefined;
    }
    async put(request, response) {
        this.entries.set(this.key(request), response.clone());
    }
    async add(request) {
        this.entries.set(this.key(request), new Response('precached ' + this.key(request), { status: 200 }));
    }
    async addAll(requests) {
        for (const request of requests) {
            await this.add(request);
        }
    }
    async delete(request) {
        return this.entries.delete(this.key(request));
    }
    async keys() {
        return [...this.entries.keys()].map((url) => new Request(url));
    }
}

class FakeCacheStorage {
    constructor() {
        this.stores = new Map();
    }
    async open(name) {
        if (!this.stores.has(name)) {
            this.stores.set(name, new FakeCache());
        }
        return this.stores.get(name);
    }
    async match(request) {
        for (const store of this.stores.values()) {
            const found = await store.match(request);
            if (found) {
                return found;
            }
        }
        return undefined;
    }
    async delete(name) {
        return this.stores.delete(name);
    }
    async has(name) {
        return this.stores.has(name);
    }
    async keys() {
        return [...this.stores.keys()];
    }
}

// Loads a fresh worker. `network(request)` answers fetches; throw for "offline".
function load({ now = 1_800_000_000_000 } = {}) {
    const listeners = {};
    const caches = new FakeCacheStorage();
    const world = {
        now,
        network: async () => new Response('ok', { status: 200 }),
        fetched: [],
    };
    const context = {
        self: {
            location: new URL(ORIGIN + '/sw.js'),
            addEventListener: (type, fn) => {
                listeners[type] = fn;
            },
            skipWaiting: async () => {},
            clients: { claim: async () => {} },
        },
        caches,
        fetch: async (request) => {
            world.fetched.push(request);
            return world.network(request);
        },
        Date: { now: () => world.now },
        URL,
        Request,
        Response,
        Headers,
        Promise,
        console,
    };
    vm.createContext(context);
    vm.runInContext(SOURCE, context);

    // Dispatches a fetch event. Returns the response promise, or null when the
    // worker does not intercept the request.
    function dispatch(path, { mode = 'no-cors', method = 'GET' } = {}) {
        const request = new Request(ORIGIN + path, { method });
        Object.defineProperty(request, 'mode', { value: mode });
        let responded = null;
        const pending = [];
        listeners.fetch({
            request,
            respondWith: (promise) => {
                responded = Promise.resolve(promise);
            },
            waitUntil: (promise) => pending.push(promise),
        });
        return responded === null ? null : responded.then(async (response) => {
            await Promise.all(pending);
            return response;
        });
    }

    async function lifecycle(type) {
        const pending = [];
        listeners[type]({ waitUntil: (promise) => pending.push(promise) });
        await Promise.all(pending);
    }

    async function cardEntries() {
        if (!(await caches.has('member-card-v1'))) {
            return [];
        }
        return (await caches.open('member-card-v1')).keys();
    }

    return { world, caches, dispatch, lifecycle, cardEntries };
}

function cardResponse(expires, extra = {}) {
    return new Response('<p>card</p>', {
        status: 200,
        headers: { 'Content-Type': 'text/html', 'X-Card-Cacheable': '1', 'X-Card-Expires': String(expires), ...extra },
    });
}

function redirectedTo(path) {
    const response = new Response('<p>sign in</p>', { status: 200, headers: { 'Content-Type': 'text/html' } });
    Object.defineProperty(response, 'redirected', { value: true });
    Object.defineProperty(response, 'url', { value: ORIGIN + path });
    return response;
}

const offline = async () => {
    throw new TypeError('Failed to fetch');
};

async function installed(options) {
    const sw = load(options);
    await sw.lifecycle('install');
    await sw.lifecycle('activate');
    return sw;
}

async function storeCard(sw, expiresSeconds) {
    sw.world.network = async () => cardResponse(expiresSeconds);
    await sw.dispatch(CARD);
}

test('stores the card on a 200 with X-Card-Cacheable', async () => {
    const sw = await installed();
    await storeCard(sw, 1_900_000_000);

    const entries = await sw.cardEntries();
    assert.equal(entries.length, 1);
    assert.equal(new URL(entries[0].url).pathname, CARD);

    // A second save replaces the copy: still one entry.
    await storeCard(sw, 1_900_000_100);
    const again = await sw.cardEntries();
    assert.equal(again.length, 1);
    const cached = await (await sw.caches.open('member-card-v1')).match(CARD);
    assert.equal(cached.headers.get('X-Card-Expires'), '1900000100');
});

test('does not store a 200 without X-Card-Cacheable', async () => {
    const sw = await installed();
    sw.world.network = async () => new Response('<p>card</p>', { status: 200 });
    await sw.dispatch(CARD);

    assert.equal((await sw.cardEntries()).length, 0);
});

test('deletes the copy on a 404', async () => {
    const sw = await installed();
    await storeCard(sw, 1_900_000_000);

    sw.world.network = async () => new Response('Not found', { status: 404 });
    const response = await sw.dispatch(CARD);

    assert.equal(response.status, 404);
    assert.equal(await sw.caches.has('member-card-v1'), false);
});

test('deletes the copy on a redirect to /sign-in', async () => {
    const sw = await installed();
    await storeCard(sw, 1_900_000_000);

    sw.world.network = async () => redirectedTo('/sign-in');
    await sw.dispatch(CARD);

    assert.equal(await sw.caches.has('member-card-v1'), false);
});

test('keeps the copy on a network error', async () => {
    const sw = await installed();
    await storeCard(sw, 1_900_000_000);

    sw.world.network = offline;
    await sw.dispatch(CARD).catch(() => null);

    assert.equal((await sw.cardEntries()).length, 1);
});

test('deletes the copy on a navigation with X-Clear-Offline: card', async () => {
    for (const path of ['/welcome', '/sign-in', '/sign-in/code']) {
        const sw = await installed();
        await storeCard(sw, 1_900_000_000);

        sw.world.network = async () => new Response('<p>welcome</p>', { status: 200, headers: { 'X-Clear-Offline': 'card' } });
        const pending = sw.dispatch(path, { mode: 'navigate' });
        assert.notEqual(pending, null, `${path} is intercepted to read the header`);
        const response = await pending;

        assert.equal(response.status, 200);
        assert.equal(await sw.caches.has('member-card-v1'), false, path);
    }
});

test('keeps the copy on a navigation without the header', async () => {
    const sw = await installed();
    await storeCard(sw, 1_900_000_000);

    sw.world.network = async () => new Response('<p>deals</p>', { status: 200 });
    await sw.dispatch('/app/deals', { mode: 'navigate' });

    assert.equal((await sw.cardEntries()).length, 1);
});

test('offline /app/card gets the copy before it expires and /offline after', async () => {
    const sw = await installed({ now: 1_800_000_000_000 });
    await storeCard(sw, 1_800_000_000 + 60);

    sw.world.network = offline;
    const before = await sw.dispatch('/app/card', { mode: 'navigate' });
    assert.equal(await before.text(), '<p>card</p>');

    sw.world.now = (1_800_000_000 + 61) * 1000;
    const after = await sw.dispatch('/app/card', { mode: 'navigate' });
    assert.equal(await after.text(), `precached ${ORIGIN}/offline`);
    assert.equal(await sw.caches.has('member-card-v1'), false, 'an expired copy is removed');
});

test('offline /app/card with no copy gets /offline', async () => {
    const sw = await installed();
    sw.world.network = offline;

    const response = await sw.dispatch('/app/card', { mode: 'navigate' });
    assert.equal(await response.text(), `precached ${ORIGIN}/offline`);
});

test('offline /app/me gets /offline', async () => {
    const sw = await installed();
    await storeCard(sw, 1_900_000_000);
    sw.world.network = offline;

    const response = await sw.dispatch('/app/me', { mode: 'navigate' });
    assert.equal(await response.text(), `precached ${ORIGIN}/offline`);
});

test('never caches /app/card or any other member page', async () => {
    const sw = await installed();
    for (const path of ['/app/card', '/app', '/app/me', '/app/wallet']) {
        sw.world.network = async () => cardResponse(1_900_000_000);
        await sw.dispatch(path, { mode: 'navigate' });
        await sw.dispatch(path);
    }

    assert.equal((await sw.cardEntries()).length, 0);
    const shell = (await sw.caches.keys()).find((name) => name.startsWith('app-shell-'));
    const urls = (await (await sw.caches.open(shell)).keys()).map((request) => new URL(request.url).pathname);
    assert.deepEqual(urls.filter((path) => path.startsWith('/app/') || path === '/app'), []);
});

test('/admin, /union, /livewire and /install are never intercepted', async () => {
    const sw = await installed();
    for (const path of ['/admin', '/admin/users', '/union', '/union/x/members', '/livewire/update', '/install']) {
        assert.equal(sw.dispatch(path, { mode: 'navigate' }), null, path);
        assert.equal(sw.dispatch(path), null, path);
    }
});

test('a non-GET request is never intercepted', async () => {
    const sw = await installed();
    assert.equal(sw.dispatch('/sign-out', { mode: 'navigate', method: 'POST' }), null);
    assert.equal(sw.dispatch(CARD, { method: 'POST' }), null);
});

test('activate keeps member-card-v1 and drops old app-shell caches', async () => {
    const sw = load();
    await sw.caches.open('app-shell-old');
    await sw.caches.open('member-card-v1');
    await sw.lifecycle('install');
    await sw.lifecycle('activate');

    const names = await sw.caches.keys();
    assert.equal(names.includes('app-shell-old'), false);
    assert.equal(names.includes('member-card-v1'), true);
    assert.equal(names.filter((name) => name.startsWith('app-shell-')).length, 1);
});
