// Service Worker — caches the app shell and assets so the shop works offline.
// API calls and POSTs are never cached; they go to the network or fail fast
// so the IndexedDB queue in sync.js can hold them.
// NOTE: only static assets are pre-cached at install. Dynamic pages
// (index.php?page=...) are NOT pre-cached here: the worker installs before
// login, and a logged-out fetch of a page redirects to the login page, so
// the login HTML would be cached under the wrong URL and shown offline
// instead of the real page. Pages are cached after login by the background
// prefetch in app.js (prefetchOfflinePages), when the user is logged in and
// each page returns its real HTML. The fetch handler below also caches every
// page the user visits while online.
// Each file is cached on its own, so one failed fetch never blocks the rest.
var CACHE = 'sanitary-shop-v3';
var SHELL = [
  './',
  'assets/bootstrap.min.css', 'assets/bootstrap.bundle.min.js',
  'assets/style.css', 'assets/app.js', 'assets/sync.js', 'assets/theme.js',
  'assets/manifest.json'
];
self.addEventListener('install', function (e) {
  e.waitUntil(caches.open(CACHE).then(function (c) {
    return Promise.all(SHELL.map(function (u) {
      return fetch(u).then(function (res) {
        if (res.ok) { return c.put(u, res); }
      }).catch(function () {});
    }));
  }));
  self.skipWaiting();
});
self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k !== CACHE; }).map(function (k) { return caches.delete(k); }));
  }));
  self.clients.claim();
});
self.addEventListener('fetch', function (e) {
  var url = new URL(e.request.url);
  if (e.request.method !== 'GET') return; // never cache POSTs
  if (url.pathname.indexOf('api.php') !== -1) return; // API is network-only
  e.respondWith(
    caches.match(e.request).then(function (hit) {
      return hit || fetch(e.request).then(function (res) {
        var copy = res.clone();
        caches.open(CACHE).then(function (c) { c.put(e.request, copy); });
        return res;
      }).catch(function () { return caches.match('index.php?page=dashboard'); });
    })
  );
});
