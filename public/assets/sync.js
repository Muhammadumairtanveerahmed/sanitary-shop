// Sanitary Shop — sync engine.
// Offline-first: records live in IndexedDB with sync_status pending/synced/failed.
// On reconnect the queue is pushed in order, with idempotency keys, so a retry
// never creates a duplicate. Pending records are only marked synced after the
// server confirms. Local pending sales/purchases are pushed first and are never
// overwritten by a pull; stock is applied as deltas on the server, never by
// blindly overwriting the quantity. Conflict resolution: server updated_at wins
// for master data (products/categories/customers/suppliers), except local
// pending records, which are pushed first.
(function () {
  'use strict';
  var badge = null;
  function setBadge(text, cls) {
    badge = badge || document.getElementById('sync-badge');
    if (!badge) return;
    badge.textContent = text;
    badge.className = 'badge bg-' + cls;
  }
  function csrf() { return document.body.dataset.csrf || ''; }
  function getQueue() {
    return window.SanitaryDB.openDB().then(function (db) {
      return new Promise(function (resolve, reject) {
        var req = db.transaction('sync_queue', 'readonly').objectStore('sync_queue').index('status').getAll('pending');
        req.onsuccess = function () { resolve(req.result || []); };
        req.onerror = function () { reject(req.error); };
      });
    });
  }
  function markQueued(item, status) {
    item.status = status;
    return window.SanitaryDB.put('sync_queue', item);
  }
  function pushOne(item) {
    var action = item.action;
    var url, body;
    if (action === 'create_sale') {
      url = 'api.php?action=create_sale';
      body = JSON.stringify(item.record);
    } else if (action === 'create_purchase') {
      url = 'api.php?action=create_purchase';
      body = JSON.stringify(item.record);
    } else {
      // 'upsert' and 'delete' both go through sync_push; a delete record
      // carries _delete:true and is applied by uuid on the server.
      url = 'api.php?action=sync_push';
      body = JSON.stringify({ entity: item.entity, records: [item.record] });
    }
    return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf() }, body: body })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d.ok) throw new Error(d.error || 'Sync failed');
        return markQueued(item, 'synced');
      })
      .catch(function (err) {
        item.attempts = (item.attempts || 0) + 1;
        item.last_error = String(err && err.message || err);
        return markQueued(item, item.attempts >= 5 ? 'failed' : 'pending').then(function () { throw err; });
      });
  }
  var syncing = false;
  function syncNow() {
    if (syncing || !navigator.onLine) { updateBadge(); return Promise.resolve(); }
    syncing = true;
    setBadge('Syncing…', 'warning');
    return getQueue().then(function (queue) {
      if (!queue.length) return pull();
      var chain = Promise.resolve();
      queue.forEach(function (item) { chain = chain.then(function () { return pushOne(item); }).catch(function () {}); });
      return chain.then(pull);
    }).then(function () {
      setBadge('Synced', 'success');
    }).catch(function () {
      setBadge('Sync failed — will retry', 'danger');
    }).finally(function () { syncing = false; updateBadge(); });
  }
  var lastPull = localStorage.getItem('sanitary_last_pull') || '2000-01-01 00:00:00';
  function pull() {
    return fetch('api.php?action=sync_pull&since=' + encodeURIComponent(lastPull))
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d.ok) return;
        var changes = d.changes || {};
        var jobs = [];
        Object.keys(changes).forEach(function (store) {
          (changes[store] || []).forEach(function (rec) {
            // Do not overwrite a local record that is still pending sync.
            jobs.push(window.SanitaryDB.all(store).then(function (local) {
              var mine = local.find(function (x) { return x.uuid === rec.uuid; });
              if (mine && mine.sync_status === 'pending') return;
              return window.SanitaryDB.put(store, Object.assign({}, rec, { sync_status: 'synced' }));
            }));
          });
        });
        return Promise.all(jobs).then(function () {
          lastPull = d.server_time || new Date().toISOString();
          localStorage.setItem('sanitary_last_pull', lastPull);
        });
      })
      .catch(function () { /* offline — pull later */ });
  }
  function updateBadge() {
    if (!navigator.onLine) { setBadge('Offline', 'secondary'); return; }
    getQueue().then(function (q) {
      var pending = q.filter(function (i) { return i.status === 'pending'; }).length;
      if (pending > 0) { setBadge('Pending sync: ' + pending, 'warning'); syncNow(); }
      else { setBadge('Online', 'success'); }
    }).catch(function () { setBadge('Online', 'success'); });
  }
  window.addEventListener('online', function () { setBadge('Back online — syncing…', 'warning'); syncNow(); });
  window.addEventListener('offline', function () { setBadge('Offline', 'secondary'); });
  document.addEventListener('DOMContentLoaded', updateBadge);
  setInterval(updateBadge, 30000);
  window.SanitarySync = { syncNow: syncNow, updateBadge: updateBadge, pull: pull };
})();
