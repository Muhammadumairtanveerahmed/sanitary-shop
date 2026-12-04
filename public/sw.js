// Service Worker — Sanitary Shop (ROOT scope '/').
// This file MUST live at public/sw.js (served as /sw.js): a worker under
// /assets/ only controls /assets/* and can never serve page navigations.
// Registered with scope '/' from views/layout.php (and the login /
// change-password pages, which do not use the layout).
//
// What it does:
//  - Install: precache static assets + the LOGIN page (index.php?page=login).
//    The login page is safe to precache: it is the same public HTML for
//    everyone, so a DNS failure / no-network navigation can still open it
//    from cache. App pages are NEVER precached here — a logged-out fetch
//    of a page would cache the login HTML under the wrong URL (guarded by
//    the !res.redirected check below). App pages are cached on visit and
//    by prefetchOfflinePages() in app.js (after login, while online).
//  - Navigations (?page=...): network-first; cache ONLY a same-origin
//    GET 200 response that was NOT redirected (never a 302 login
//    redirect, never a non-200). Cache key is the FULL URL including
//    ?page= (the query string is part of the key). Offline: serve the
//    cached page, otherwise offline.html.
//  - api.php: network-only, NEVER cached (offline calls are held in the
//    IndexedDB queue in sync.js, not in the HTTP cache).
//  - Static assets: stale-while-revalidate.
//  - skipWaiting() + clients.claim(); versioned cache; old caches deleted.
//
// NOTE: Service Workers only run on HTTPS or localhost. On the plain
// HTTP Linode IP this worker cannot register — use the DuckDNS domain
// with Certbot HTTPS (see deploy/DEPLOY.md). On localhost it works.
var CACHE = 'sanitary-shop-v6';
var SHELL = [
  'index.php?page=login',
  'assets/bootstrap.min.css',
  'assets/bootstrap.bundle.min.js',
  'assets/style.css',
  'assets/app.js',
  'assets/sync.js',
  'assets/theme.js',
  'assets/manifest.json',
  'assets/icon.svg',
  'offline.html'
];

self.addEventListener('install', function (e) {
  console.log('[SW] install — caching app shell (' + CACHE + ')');
  e.waitUntil(caches.open(CACHE).then(function (c) {
    return Promise.all(SHELL.map(function (u) {
      return fetch(u).then(function (res) {
        if (res.ok && !res.redirected) { return c.put(u, res); }
        console.log('[SW] install: could not cache', u, '(status ' + res.status + ')');
      }).catch(function (err) {
        console.log('[SW] install: could not cache', u, err);
      });
    }));
  }).then(function () {
    console.log('[SW] install complete');
  }));
  self.skipWaiting();
});

self.addEventListener('activate', function (e) {
  console.log('[SW] activate — deleting old caches');
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k !== CACHE; }).map(function (k) {
      console.log('[SW] deleting old cache:', k);
      return caches.delete(k);
    }));
  }).then(function () {
    console.log('[SW] activate complete, now controlling pages');
  }));
  self.clients.claim();
});

self.addEventListener('fetch', function (e) {
  var url = new URL(e.request.url);
  // Only same-origin GET requests are handled; POSTs and cross-origin
  // requests always go straight to the network.
  if (e.request.method !== 'GET' || url.origin !== self.location.origin) return;
  // API calls are network-only — never cached, never served stale.
  if (url.pathname.indexOf('api.php') !== -1) return;

  // Navigations (page loads, ?page=...): network-first.
  if (e.request.mode === 'navigate') {
    e.respondWith(
      fetch(e.request).then(function (res) {
        // Cache only a real page: 200, same-origin, NOT a redirect.
        // A logged-out request redirects to the login page — caching that
        // under the dashboard/products URL would show the login page
        // offline instead of the real page.
        if (res && res.ok && !res.redirected && res.type === 'basic') {
          var copy = res.clone();
          caches.open(CACHE).then(function (c) { c.put(e.request, copy); });
        }
        return res;
      }).catch(function () {
        // Offline: cached page if we have it, otherwise the fallback page.
        return caches.match(e.request).then(function (hit) {
          if (hit) {
            console.log('[SW] offline — serving cached page:', url.pathname + url.search);
            return hit;
          }
          console.log('[SW] offline — no cached page for', url.pathname + url.search, ', showing offline.html');
          return caches.match('offline.html');
        });
      })
    );
    return;
  }

  // Static assets (css/js/fonts/icons): stale-while-revalidate — serve the
  // cached copy instantly, refresh it in the background.
  e.respondWith(
    caches.match(e.request).then(function (hit) {
      var network = fetch(e.request).then(function (res) {
        if (res && res.ok) {
          var copy = res.clone();
          caches.open(CACHE).then(function (c) { c.put(e.request, copy); });
        }
        return res;
      });
      return hit || network;
    })
  );
});
