// Service worker for the hub PWA.
//
// IMPORTANT: the app is deployed often. The SW must NEVER cache or serve dynamic
// content — .php pages, API/AJAX responses, or JS/CSS — because a stale copy silently
// overrides a deploy (people would run yesterday's page from cache with no error).
// The SW therefore only pre-caches the static icon/manifest shell; every other request
// is a pure network passthrough (the browser's normal HTTP cache still applies). Bump
// CACHE_VERSION on any change so the activate handler deletes the previous cache.
//
// The app may live in a sub-folder (HUB_BASE, e.g. '/hub'). footer.php registers this
// file at HUB_BASE + '/sw.js' with scope HUB_BASE + '/', so the base is read from the
// registration's scope: '' at the web root, '/hub' in a sub-folder.
const BASE = (function () {
    try {
        return new URL(self.registration.scope).pathname.replace(/\/$/, '');
    } catch (e) {
        return new URL(self.location.href).pathname.replace(/\/sw\.js$/, '');
    }
})();
const CACHE_VERSION = 'v1';
// One cache per install: two hubs on the same host keep separate caches.
const CACHE_NAME = 'hub-shell-' + CACHE_VERSION + ':' + BASE;
const urlsToCache = [
    BASE + '/img/icon-192-light.png',
    BASE + '/manifest.json'
];

// Install - pre-cache only the static shell.
self.addEventListener('install', event => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then(cache => cache.addAll(urlsToCache))
            .catch(err => console.log('Cache install failed:', err))
    );
    self.skipWaiting();
});

// Activate - delete every previous cache version of this install.
self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys().then(cacheNames => Promise.all(
            cacheNames
                .filter(n => n.startsWith('hub-shell-') && n.endsWith(':' + BASE) && n !== CACHE_NAME)
                .map(n => caches.delete(n))
        ))
    );
    self.clients.claim();
});

// Fetch - only the static shell is served from cache (network-first, cache on offline
// fail). EVERYTHING ELSE is a pure network passthrough: the SW does not intercept or
// cache it, so no page/API/JS is ever served stale.
self.addEventListener('fetch', event => {
    if (event.request.method !== 'GET') return;
    if (!event.request.url.startsWith(self.location.origin)) return;
    const url = new URL(event.request.url);
    if (!urlsToCache.includes(url.pathname)) return;   // dynamic → browser handles it directly
    event.respondWith(
        fetch(event.request)
            .then(response => {
                if (response.status === 200) {
                    const clone = response.clone();
                    caches.open(CACHE_NAME).then(cache => cache.put(event.request, clone));
                }
                return response;
            })
            .catch(() => caches.match(event.request))
    );
});
