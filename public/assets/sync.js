// Sanitary Shop — sync engine.
// Offline-first: records live in IndexedDB with sync_status pending/synced/failed.
// On reconnect the queue is pushed in order, with idempotency keys, so a retry
// never creates a duplicate. Pending records are only marked synced after the
// server confirms. Local pending sales/purchases are pushed first and are never
// overwritten by a pull; stock is applied as deltas on the server, never by
// blindly overwriting the quantity. Conflict resolution: server updated_at wins
// for master data (products/categories/customers/suppliers/expenses), except local
// pending records, which are pushed first.
(function () {
  'use strict';
  var badge = null;
  function setBadge(text, cls) {
    badge = badge || document.getElementById('sync-badge');
    if (!badge) return;
    badge.textContent = text;
    badge.className = 'badge bg-' + cls;
    bindBadgeClick();
  }
  // Clicking the badge shows WHY items failed — no DevTools needed.
  // Guarded against double-binding: setBadge runs on every update.
  var badgeClickBound = false;
  function failedLines(q) {
    return q.filter(function (i) { return i.status === 'failed'; }).map(function (i) {
      return (i.entity || i.action || 'record') + ' — ' + (i.last_error || 'unknown error');
    });
  }
  function showFailedDetails() {
    getQueue().then(function (q) {
      var lines = failedLines(q);
      alert(lines.length ? ('Sync failed:\n' + lines.join('\n')) : 'No failed items');
    }).catch(function () { alert('Could not read the sync queue'); });
  }
  function bindBadgeClick() {
    if (badgeClickBound || !badge) return;
    badgeClickBound = true;
    badge.addEventListener('click', showFailedDetails);
    badge.style.cursor = 'pointer';
  }
  function csrf() { return document.body.dataset.csrf || ''; }
  // Session expiry: the queue must survive a logged-out session. When a
  // push (or the token refresh) answers 401, syncing stops, the queue is
  // kept intact, and the user is asked to log in again; sync resumes
  // after login (a fresh page load resets this flag).
  var sessionExpired = false;
  function refreshCsrf() {
    // Fetch a fresh token before pushing: the page may have sat open for
    // hours and the session (2h idle timeout) may have expired.
    return fetch('api.php?action=csrf_token', { credentials: 'same-origin' })
      .then(function (r) {
        if (r.status === 401) { sessionExpired = true; return false; }
        return r.json();
      })
      .then(function (d) {
        if (d && d.ok && d.csrf) { document.body.dataset.csrf = d.csrf; return true; }
        return false;
      })
      .catch(function () { return false; }); // network error — keep the stored token
  }
  // Retry with exponential backoff: a failed item waits longer after each
  // attempt (30s, 1m, 2m, 4m, capped at 5m) before it is due again.
  // last_attempt_at (ms since epoch) is stored on the item at each attempt.
  var RETRY_BASE_MS = 30000;
  var RETRY_MAX_MS = 300000;
  function retryDelayMs(item) {
    var a = Math.max(0, item.attempts || 0);
    return Math.min(RETRY_BASE_MS * Math.pow(2, Math.min(a, 4)), RETRY_MAX_MS);
  }
  function isDue(item) {
    if (!item.last_attempt_at) return true;
    return Date.now() - item.last_attempt_at >= retryDelayMs(item);
  }
  function getQueue() {
    // Load both pending and failed items: failed items are retried once
    // their backoff has elapsed. Queue items are never deleted.
    return window.SanitaryDB.openDB().then(function (db) {
      return new Promise(function (resolve, reject) {
        var store = db.transaction('sync_queue', 'readonly').objectStore('sync_queue');
        var idx = store.index('status');
        var out = [];
        var p1 = idx.getAll('pending');
        p1.onsuccess = function () {
          out = out.concat(p1.result || []);
          var p2 = idx.getAll('failed');
          p2.onsuccess = function () { resolve(out.concat(p2.result || [])); };
          p2.onerror = function () { reject(p2.error); };
        };
        p1.onerror = function () { reject(p1.error); };
      });
    });
  }
  function markQueued(item, status) {
    item.status = status;
    return window.SanitaryDB.put('sync_queue', item);
  }
  // Local stores whose records carry sync_status. The entity names used
  // by queueSync are the store names in every case, so item.entity is
  // the store name for products, categories, customers, suppliers,
  // expenses, purchases and sales alike.
  var LOCAL_STORES = ['products', 'categories', 'customers', 'suppliers', 'expenses', 'purchases', 'sales'];
  function showRenameToast(rename, displayName) {
    var msg = "SKU '" + rename.old_sku + "' pehle se thi — '" + displayName + "' ko '" + rename.new_sku + "' kar diya gaya.";
    try {
      if (window.SanitaryDB && typeof window.SanitaryDB.toast === 'function') { window.SanitaryDB.toast(msg, 'success'); }
    } catch (e) { /* a missing toast must never break the sync */ }
  }
  // After the server confirms a queue item, the matching LOCAL record
  // must be marked synced too — pull() skips records still marked
  // pending, so without this the 'Pending sync' row would never
  // disappear. If the server renamed the SKU (duplicate), the local
  // copy gets the new SKU and the user is told. Defensive throughout:
  // this always resolves and can never break the sync.
  function markLocalSynced(item, renamed) {
    var store = item.entity;
    var recUuid = item.record && item.record.uuid;
    var rename = null;
    (renamed || []).forEach(function (r) { if (r && r.uuid === recUuid) rename = r; });
    if (!recUuid || LOCAL_STORES.indexOf(store) === -1) {
      if (rename) showRenameToast(rename, recUuid);
      return Promise.resolve();
    }
    try {
      return window.SanitaryDB.all(store).then(function (recs) {
        var rec = null;
        (recs || []).forEach(function (x) { if (x && x.uuid === recUuid) rec = x; });
        if (!rec) { if (rename) showRenameToast(rename, recUuid); return; }
        rec.sync_status = 'synced';
        if (rename && rename.new_sku) rec.sku = rename.new_sku;
        return window.SanitaryDB.put(store, rec).then(function () {
          if (rename) showRenameToast(rename, rec.name || recUuid);
        });
      }).catch(function () {
        // A store read/write failing must never break the sync; the
        // server already has the record. Still surface a rename.
        if (rename) showRenameToast(rename, recUuid);
      });
    } catch (e) {
      if (rename) showRenameToast(rename, recUuid);
      return Promise.resolve();
    }
  }
  // Conflicts resolved in the last sync run (server version kept).
  var recentConflicts = 0;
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
      .then(function (r) {
        // 401 = session gone: do NOT count this as a failed attempt — the
        // record is fine, the user just has to log in again.
        if (r.status === 401) { var e = new Error('Session expired'); e.sessionExpired = true; throw e; }
        return r.json();
      })
      .then(function (d) {
        if (!d.ok) throw new Error(d.error || 'Sync failed');
        // A per-record failure (e.g. duplicate SKU) is reported in d.failed:
        // do NOT mark this item synced — throw so it flows through the
        // existing failed path below (attempts++, backoff, status failed
        // after 5) with the server's reason in last_error.
        if (d.failed && d.failed.length) {
          var myUuid = item.record && item.record.uuid;
          var hit = null;
          d.failed.forEach(function (f) { if (f && f.uuid === myUuid) hit = f; });
          if (hit) { item.last_error = String(hit.error || 'Sync failed'); throw new Error(item.last_error); }
        }
        // A conflict means the server kept its newer version; the item is
        // resolved (marked synced) so it never retries forever.
        if (d.conflicts && d.conflicts.length) { recentConflicts += d.conflicts.length; }
        return markQueued(item, 'synced').then(function () { return markLocalSynced(item, d.renamed); });
      })
      .catch(function (err) {
        if (err && err.sessionExpired) {
          sessionExpired = true;
          return markQueued(item, 'pending').then(function () { throw err; });
        }
        item.attempts = (item.attempts || 0) + 1;
        item.last_attempt_at = Date.now();
        item.last_error = String(err && err.message || err);
        return markQueued(item, item.attempts >= 5 ? 'failed' : 'pending').then(function () { throw err; });
      });
  }
  var syncing = false;
  var lastEmptySync = 0;
  // Orphan re-queue: a local record stuck 'pending' whose queue item was
  // lost — or was silently marked 'synced' by the old bug that swallowed
  // per-record failures (e.g. a duplicate-SKU product like 'ali') — would
  // otherwise never sync. Give each exactly one new queue item. A record
  // with a live (pending/failed) queue item is untouched; a 'synced'
  // queue item does not block it, but its idempotency key is reused so
  // the server dedupe recognises an already-landed sale/purchase instead
  // of duplicating it. (Local records always carry their original
  // idempotency_key — stamped before they were stored — so the same
  // protection holds when no queue item survives at all.)
  var ORPHAN_SPECS = [
    { store: 'products', action: 'upsert' },
    { store: 'categories', action: 'upsert' },
    { store: 'customers', action: 'upsert' },
    { store: 'suppliers', action: 'upsert' },
    { store: 'expenses', action: 'upsert' },
    { store: 'purchases', action: 'create_purchase' },
    { store: 'sales', action: 'create_sale' }
  ];
  function getAllQueueItems() {
    try {
      return window.SanitaryDB.all('sync_queue').catch(function () { return []; });
    } catch (e) { return Promise.resolve([]); }
  }
  function requeueOrphans() {
    return Promise.resolve().then(function () { return getAllQueueItems(); }).then(function (all) {
      var live = {};
      var syncedKey = {};
      (all || []).forEach(function (it) {
        var u = it && it.record && it.record.uuid;
        if (!u) return;
        if (it.status === 'pending' || it.status === 'failed') { live[u] = true; }
        else if (it.status === 'synced' && it.record.idempotency_key) { syncedKey[u] = it.record.idempotency_key; }
      });
      var jobs = ORPHAN_SPECS.map(function (spec) {
        return window.SanitaryDB.all(spec.store).then(function (recs) {
          var chain = Promise.resolve();
          (recs || []).forEach(function (rec) {
            if (!rec || !rec.uuid || rec.sync_status !== 'pending' || live[rec.uuid]) return;
            live[rec.uuid] = true; // exactly once per scan
            chain = chain.then(function () {
              // Reuse the original idempotency key when one survives, so
              // an already-landed record is deduped, not duplicated.
              if (!rec.idempotency_key && syncedKey[rec.uuid]) { rec.idempotency_key = syncedKey[rec.uuid]; }
              var sortTs = rec.updated_at;
              return window.SanitaryDB.queueSync(spec.store, rec, spec.action).then(function (qi) {
                // Sort before later dependent items (e.g. a sale that
                // references this product).
                qi.created_at = sortTs || rec.updated_at || qi.created_at;
                return window.SanitaryDB.put('sync_queue', qi);
              });
            });
          });
          return chain;
        }).catch(function () { /* one store failing must not block the sync */ });
      });
      return Promise.all(jobs);
    }).catch(function () { /* never break the sync */ });
  }
  function syncNow() {
    if (syncing || !navigator.onLine || sessionExpired) { updateBadge(); return Promise.resolve(); }
    syncing = true;
    recentConflicts = 0;
    setBadge('Syncing…', 'warning');
    return requeueOrphans().then(function () { return getQueue(); }).then(function (queue) {
      var due = queue.filter(isDue);
      if (!due.length) return pull();
      // Fresh CSRF token first: the page may have been open for hours.
      // If the session is gone, stop here — the queue stays intact.
      return refreshCsrf().then(function () {
        if (sessionExpired) return;
        // A failed item whose backoff has elapsed goes back to pending.
        var revive = Promise.resolve();
        due.forEach(function (item) {
          if (item.status === 'failed') { revive = revive.then(function () { return markQueued(item, 'pending'); }); }
        });
        return revive.then(function () {
          var chain = Promise.resolve();
          due.forEach(function (item) {
            chain = chain.then(function () {
              if (sessionExpired) return; // stop pushing once the session is gone
              return pushOne(item);
            }).catch(function () {});
          });
          return chain.then(function () { if (!sessionExpired) return pull(); });
        });
      });
    }).then(function () {
      lastEmptySync = Date.now();
      if (sessionExpired) { setBadge('Session expired — please log in again', 'danger'); }
      else { setBadge('Synced', 'success'); }
      return reconcilePendingWithServer();
    }).catch(function () {
      lastEmptySync = Date.now();
      if (sessionExpired) { setBadge('Session expired — please log in again', 'danger'); }
      else { setBadge('Sync failed — will retry', 'danger'); }
    }).finally(function () { syncing = false; updateBadge(); });
  }
  var lastPull = localStorage.getItem('sanitary_last_pull') || '2000-01-01 00:00:00';
  function pull() {
    return fetch('api.php?action=sync_pull&since=' + encodeURIComponent(lastPull))
      .then(function (r) {
        if (r.status === 401) { sessionExpired = true; return null; }
        return r.json();
      })
      .then(function (d) {
        if (!d || !d.ok) return;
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
  // Reconcile local records left 'pending' even though the SERVER already has
  // them. This happens when a queue item was marked synced but the matching
  // local record was not (e.g. a duplicate-SKU rename, or an older client),
  // and pull() deliberately skips pending records. Match by UUID against the
  // server list: only records the server actually has are cleared. Genuinely
  // new local records (not on the server) stay pending and still sync.
  function reconcilePendingWithServer() {
    if (!navigator.onLine || sessionExpired) return Promise.resolve();
    var jobs = LOCAL_STORES.map(function (store) {
      return fetch('api.php?action=list&entity=' + encodeURIComponent(store), { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) {
          if (!d || !d.ok || !d.rows) return;
          var byUuid = {};
          d.rows.forEach(function (srv) { if (srv && srv.uuid) byUuid[srv.uuid] = srv; });
          return window.SanitaryDB.all(store).then(function (local) {
            var chain = Promise.resolve();
            (local || []).forEach(function (rec) {
              if (!rec || !rec.uuid || rec.sync_status !== 'pending') return;
              var srv = byUuid[rec.uuid];
              if (!srv || srv.sync_status === 'pending') return; // not confirmed yet
              chain = chain.then(function () {
                return window.SanitaryDB.put(store, Object.assign({}, rec, {
                  sync_status: 'synced',
                  sku: srv.sku !== undefined ? srv.sku : rec.sku,
                  updated_at: srv.updated_at || rec.updated_at
                }));
              });
            });
            return chain;
          });
        })
        .catch(function () {});
    });
    return Promise.all(jobs).then(function () {
      // Let app.js remove the yellow "Pending sync" rows it injected.
      try { window.dispatchEvent(new Event('sanitary-pending-changed')); } catch (e) {}
    });
  }

  function updateBadge() {
    if (!navigator.onLine) { setBadge('Offline', 'secondary'); return; }
    if (sessionExpired) { setBadge('Session expired — please log in again', 'danger'); return; }
    getQueue().then(function (q) {
      var pending = q.filter(function (i) { return i.status === 'pending'; }).length;
      var failed = q.filter(function (i) { return i.status === 'failed'; }).length;
      var due = q.filter(isDue).length;
      // Dashboard "Pending Sync Records" card: show the local queue count
      // too, so offline-saved records are visible even before they sync.
      var dash = document.getElementById('dash-pending-sync');
      if (dash) { dash.textContent = String(pending + failed); }
      // Hovering the badge shows the same failure reasons as clicking it.
      var badgeEl = document.getElementById('sync-badge');
      if (badgeEl) { badgeEl.title = failedLines(q).join('\n'); }
      if (failed > 0) { setBadge('Sync failed: ' + failed + ' — retrying', 'danger'); }
      else if (pending > 0) { setBadge('Pending sync: ' + pending, 'warning'); }
      else if (recentConflicts > 0) { setBadge('Synced — ' + recentConflicts + ' conflict' + (recentConflicts > 1 ? 's' : '') + ': server version kept', 'warning'); }
      else { setBadge('Online', 'success'); }
      if (due > 0 && !syncing) { syncNow(); return; }
      // Empty queue: still pull so local master data stays fresh, but
      // throttled to at most once a minute (always on first load).
      if (!syncing && pending === 0 && failed === 0 && Date.now() - lastEmptySync >= 60000) {
        lastEmptySync = Date.now();
        syncNow();
      }
    }).catch(function () { setBadge('Online', 'success'); });
  }
  window.addEventListener('online', function () { sessionExpired = false; setBadge('Back online — syncing…', 'warning'); syncNow(); });
  window.addEventListener('offline', function () { setBadge('Offline', 'secondary'); });
  document.addEventListener('DOMContentLoaded', updateBadge);
  // Clear stale "Pending sync" ghosts on every page load: a local record
  // whose UUID already exists on the server was synced by an older client
  // and must not keep showing as pending forever.
  document.addEventListener('DOMContentLoaded', function () {
    if (navigator.onLine) { reconcilePendingWithServer(); }
  });
  setInterval(updateBadge, 30000);
  window.SanitarySync = { syncNow: syncNow, updateBadge: updateBadge, pull: pull, reconcilePendingWithServer: reconcilePendingWithServer };
})();
