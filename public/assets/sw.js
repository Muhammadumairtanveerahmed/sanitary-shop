// Service Worker — caches the app shell and assets so the shop works offline.
// API calls and POSTs are never cached; they go to the network or fail fast
// so the IndexedDB queue in sync.js can hold them.
// NOTE: each file is cached on its own, so one failed fetch (e.g. a page
// that redirects when logged out) never blocks the rest of the shell.
var CACHE = 'sanitary-shop-v2';
var SHELL = [
  './', 'index.php?page=login', 'index.php?page=dashboard', 'index.php?page=pos',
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
