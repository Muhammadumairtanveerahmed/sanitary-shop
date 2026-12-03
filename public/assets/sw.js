// RETIRED worker — the app now registers /sw.js (scope '/') instead of
// assets/sw.js (scope '/assets/'). A worker under /assets/ can only
// control /assets/* requests, so it could never serve page navigations.
// This stub only unregisters the old worker and deletes its v3 cache, so
// the new root worker takes over. (Only the old 'sanitary-shop-v3' cache
// is deleted here; the new worker's 'sanitary-shop-v4' cache is left alone.)
var OLD_CACHE = 'sanitary-shop-v3';
self.addEventListener('install', function () {
  console.log('[SW] old /assets worker retiring — unregistering');
  self.skipWaiting();
});
self.addEventListener('activate', function (e) {
  e.waitUntil(
    caches.delete(OLD_CACHE).then(function () {
      console.log('[SW] old worker unregistered');
      return self.registration.unregister();
    })
  );
});
