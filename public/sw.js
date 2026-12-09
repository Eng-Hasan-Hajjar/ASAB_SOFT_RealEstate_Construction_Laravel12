/*
 * V10-F01 — ASAB SOFT service worker.
 *
 * SECURITY MODEL (deliberate, per customer data-protection requirements):
 *  - The cache holds ONLY versioned static assets (CSS/JS/images) and the
 *    branded offline page.
 *  - Every page navigation and every dynamic request is NETWORK-ONLY. Customer
 *    pages, financial data and login/session responses are NEVER written to the
 *    Cache Storage, so a shared device can never show a previous user's or a
 *    previous company's data after logout — offline you get the neutral
 *    offline page instead.
 *  - CACHE_VERSION is bumped per release; activation deletes older caches,
 *    which is the cache-update mechanism between releases.
 */
const CACHE_VERSION = 'asab-static-v12.0.0';
const STATIC_ASSETS = [
  '/assets/css/app.css',
  '/assets/css/asab-v6.css',
  '/assets/css/asab-v7.css',
  '/assets/css/asab-v10.css',
  '/assets/css/asab-v12.css',
  '/assets/js/app.js',
  '/assets/js/asab-v6.js',
  '/assets/js/asab-v10.js',
  '/assets/images/brand.svg',
  '/assets/images/icon-192.png',
  '/assets/images/icon-512.png',
  '/offline.html',
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_VERSION)
      .then((cache) => cache.addAll(STATIC_ASSETS))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((key) => key !== CACHE_VERSION).map((key) => caches.delete(key))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const request = event.request;
  if (request.method !== 'GET') return; // never intercept mutations
  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return; // third-party: untouched

  // Page navigations: network-only with a neutral offline fallback (no tenant data).
  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request).catch(() => caches.match('/offline.html'))
    );
    return;
  }

  // Static assets only: cache-first, then network (and refresh the cache copy).
  const isStatic = STATIC_ASSETS.some((path) => url.pathname === path)
    || /^\/assets\/(css|js|images)\//.test(url.pathname);
  if (!isStatic) return; // everything else (APIs, documents, assistant…): network-only

  event.respondWith(
    caches.match(request).then((cached) => {
      const network = fetch(request).then((response) => {
        if (response && response.ok) {
          const copy = response.clone();
          caches.open(CACHE_VERSION).then((cache) => cache.put(request, copy));
        }
        return response;
      });
      return cached || network;
    })
  );
});
