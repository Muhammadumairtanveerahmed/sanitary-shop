// Sanitary Shop — frontend: IndexedDB (offline-first store), POS cart, toasts.
// All CRUD works offline against IndexedDB first; sync.js pushes the queue.
(function () {
  'use strict';
  var DB_NAME = 'sanitary-shop', DB_VERSION = 1;
  var STORES = ['products', 'categories', 'sales', 'sale_items', 'purchases', 'purchase_items', 'customers', 'suppliers', 'expenses', 'payments', 'sync_queue'];
  var dbPromise = null;

  function openDB() {
    if (dbPromise) return dbPromise;
    dbPromise = new Promise(function (resolve, reject) {
      var req = indexedDB.open(DB_NAME, DB_VERSION);
      req.onupgradeneeded = function (e) {
        var db = e.target.result;
        STORES.forEach(function (s) {
          if (!db.objectStoreNames.contains(s)) {
            var store = db.createObjectStore(s, { keyPath: 'uuid' });
            if (s === 'sync_queue') store.createIndex('status', 'status', { unique: false });
            if (s === 'products') store.createIndex('name', 'name', { unique: false });
          }
        });
      };
      req.onsuccess = function (e) { resolve(e.target.result); };
      req.onerror = function (e) { reject(e.target.error); };
    });
    return dbPromise;
  }
  function idbPut(store, record) {
    return openDB().then(function (db) {
      return new Promise(function (resolve, reject) {
        var tx = db.transaction(store, 'readwrite');
        tx.objectStore(store).put(record);
        tx.oncomplete = resolve; tx.onerror = function () { reject(tx.error); };
      });
    });
  }
  function idbAll(store) {
    return openDB().then(function (db) {
      return new Promise(function (resolve, reject) {
        var req = db.transaction(store, 'readonly').objectStore(store).getAll();
        req.onsuccess = function () { resolve(req.result || []); };
        req.onerror = function () { reject(req.error); };
      });
    });
  }
  function uuid() {
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
      var r = Math.random() * 16 | 0, v = c === 'x' ? r : (r & 0x3 | 0x8);
      return v.toString(16);
    });
  }
  // Queue a record for sync. Never delete a pending record before server confirmation.
  // The idempotency key is stamped onto the record too, so the server can
  // recognise a retry of the same record.
  function queueSync(entity, record, action) {
    var item = { uuid: uuid(), entity: entity, action: action || 'upsert', record: record, idempotency_key: uuid(), status: 'pending', attempts: 0, created_at: new Date().toISOString() };
    if (!record.idempotency_key) { record.idempotency_key = item.idempotency_key; }
    // Stamp the record's edit time (ISO) so the server can resolve
    // conflicts: the server's newer updated_at wins on sync_push.
    if (!record.updated_at) { record.updated_at = new Date().toISOString(); }
    return idbPut('sync_queue', item).then(function () { return item; });
  }
  function toast(msg, type) {
    var wrap = document.getElementById('toast-wrap');
    if (!wrap) { alert(msg); return; }
    var el = document.createElement('div');
    el.className = 'toast show align-items-center text-white bg-' + (type === 'error' ? 'danger' : 'success');
    el.innerHTML = '<div class="d-flex"><div class="toast-body"></div><button type="button" class="btn-close btn-close-white me-2 m-auto"></button></div>';
    el.querySelector('.toast-body').textContent = msg;
    el.querySelector('.btn-close').addEventListener('click', function () { el.remove(); });
    wrap.appendChild(el);
    setTimeout(function () { el.remove(); }, 4000);
  }
  window.SanitaryDB = { openDB: openDB, put: idbPut, all: idbAll, queueSync: queueSync, uuid: uuid, toast: toast };

  // ---------- POS ----------
  var cart = [];
  function money(n) { return 'Rs ' + Number(n || 0).toLocaleString('en-US'); }
  function renderCart() {
    var body = document.getElementById('pos-cart');
    if (!body) return;
    body.innerHTML = '';
    var sub = 0;
    cart.forEach(function (item, i) {
      var amt = item.price * item.qty; sub += amt;
      var tr = document.createElement('tr');
      tr.innerHTML = '<td></td><td></td><td></td><td></td><td></td>';
      tr.children[0].textContent = item.name;
      tr.children[1].textContent = money(item.price);
      var qty = document.createElement('input');
      qty.type = 'number'; qty.min = '1'; qty.value = item.qty; qty.className = 'form-control form-control-sm'; qty.style.width = '70px';
      qty.addEventListener('change', function () { item.qty = Math.max(1, parseInt(qty.value, 10) || 1); renderCart(); });
      tr.children[2].appendChild(qty);
      tr.children[3].textContent = money(amt);
      var btn = document.createElement('button');
      btn.className = 'btn btn-sm btn-outline-danger'; btn.textContent = 'x';
      btn.addEventListener('click', function () { cart.splice(i, 1); renderCart(); });
      tr.children[4].appendChild(btn);
      body.appendChild(tr);
    });
    var disc = parseFloat(document.getElementById('pos-disc').value || '0') || 0;
    document.getElementById('pos-sub').textContent = money(sub);
    document.getElementById('pos-total').textContent = money(Math.max(sub - disc, 0));
  }
  function initPOS() {
    var search = document.getElementById('pos-search');
    if (!search) return;
    var results = document.getElementById('pos-results');
    var timer = null;
    search.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(function () {
        var q = search.value.trim();
        if (q.length < 1) { results.innerHTML = ''; return; }
        fetch('api.php?action=search_products&q=' + encodeURIComponent(q))
          .then(function (r) { return r.json(); })
          .then(function (d) {
            results.innerHTML = '';
            (d.rows || []).forEach(function (p) {
              var b = document.createElement('button');
              b.type = 'button'; b.className = 'list-group-item list-group-item-action';
              b.textContent = p.name + ' — ' + money(p.sale_price) + ' (stock ' + p.quantity + ')';
              b.addEventListener('click', function () {
                if (p.quantity <= 0) { toast('Out of stock: ' + p.name, 'error'); return; }
                var found = cart.find(function (c) { return c.product_id === p.id; });
                if (found) { if (found.qty + 1 > p.quantity) { toast('Not enough stock.', 'error'); return; } found.qty += 1; }
                else { cart.push({ product_id: p.id, product_uuid: p.uuid, name: p.name, price: Number(p.sale_price), qty: 1 }); }
                renderCart();
              });
              results.appendChild(b);
            });
            if (!(d.rows || []).length) { results.innerHTML = '<div class="list-group-item text-muted">No products found.</div>'; }
          })
          .catch(function () {
            // Offline: search the local IndexedDB copy.
            idbAll('products').then(function (rows) {
              results.innerHTML = '';
              rows.filter(function (p) { return (p.name || '').toLowerCase().indexOf(q.toLowerCase()) !== -1; }).slice(0, 10).forEach(function (p) {
                var b = document.createElement('button');
                b.type = 'button'; b.className = 'list-group-item list-group-item-action';
                b.textContent = p.name + ' — ' + money(p.sale_price) + ' (offline, stock ' + (p.quantity || 0) + ')';
                b.addEventListener('click', function () { cart.push({ product_id: p.id, product_uuid: p.uuid, name: p.name, price: Number(p.sale_price), qty: 1 }); renderCart(); });
                results.appendChild(b);
              });
            });
          });
      }, 250);
    });
    document.getElementById('pos-disc').addEventListener('input', renderCart);
    document.getElementById('pos-clear').addEventListener('click', function () { cart = []; renderCart(); });
    document.getElementById('pos-save').addEventListener('click', function () {
      if (!cart.length) { toast('Bill is empty.', 'error'); return; }
      var disc = parseFloat(document.getElementById('pos-disc').value || '0') || 0;
      var sub = cart.reduce(function (a, i) { return a + i.price * i.qty; }, 0);
      var sale = {
        uuid: uuid(), idempotency_key: uuid(),
        customer_id: parseInt(document.getElementById('pos-customer').value, 10) || null,
        discount: disc, payment_method: document.getElementById('pos-pay').value,
        items: cart, subtotal: sub, total: Math.max(sub - disc, 0), sale_date: new Date().toISOString().slice(0, 10)
      };
      var csrf = document.body.dataset.csrf || '';
      var msg = document.getElementById('pos-msg');
      function showReceipt(inv, total) {
        var r = document.getElementById('pos-receipt');
        r.classList.remove('d-none');
        var lines = ['Sanitary Shop', 'Invoice: ' + inv, 'Date: ' + sale.sale_date, '------------------------'];
        cart.forEach(function (i) { lines.push(i.name + ' x ' + i.qty + ' = ' + money(i.price * i.qty)); });
        lines.push('------------------------', 'Discount: ' + money(disc), 'Total: ' + money(total), 'Thank you!');
        r.innerHTML = '<pre class="border p-3 bg-white"></pre>';
        r.querySelector('pre').textContent = lines.join('\n');
        window.print();
      }
      fetch('api.php?action=create_sale', {
        method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(sale)
      }).then(function (r) { return r.json(); }).then(function (d) {
        if (!d.ok) throw new Error(d.error || 'Sale failed');
        msg.innerHTML = '<div class="alert alert-success">Sale saved. Invoice <b>' + d.invoice_no + '</b> — ' + money(d.total) + '</div>';
        showReceipt(d.invoice_no, d.total);
        cart = []; renderCart();
        if (window.SanitarySync) window.SanitarySync.updateBadge();
      }).catch(function (err) {
        // Offline: keep the sale in IndexedDB and queue it — never lose it.
        // Deduct the stock locally too, so the offline stock counts stay
        // right until the sale syncs (the server applies the same delta).
        cart.forEach(function (it) {
          idbAll('products').then(function (rows) {
            var p = rows.find(function (x) {
              return (it.product_id && x.id === it.product_id) || (it.product_uuid && x.uuid === it.product_uuid);
            });
            if (!p) return;
            p.quantity = Math.max(0, (p.quantity || 0) - it.qty);
            return idbPut('products', p);
          }).catch(function () {});
        });
        idbPut('sales', Object.assign({}, sale, { sync_status: 'pending' }))
          .then(function () { return queueSync('sales', sale, 'create_sale'); })
          .then(function () {
            msg.innerHTML = '<div class="alert alert-warning">Offline — sale saved locally and queued for sync. It will sync when internet returns.</div>';
            cart = []; renderCart();
            if (window.SanitarySync) window.SanitarySync.updateBadge();
          });
      });
    });
    renderCart();
  }
  document.addEventListener('DOMContentLoaded', initPOS);

  // ---------- Offline forms ----------
  // Any form marked data-offline-entity saves to IndexedDB + the sync queue
  // when there is no internet, instead of losing the data on a failed POST.
  // data-offline-kind: 'save' (default), 'delete' or 'purchase'.
  // Online the form is posted with fetch (not a plain navigation): the
  // server redirects after save and fetch follows it, so a 200 means the
  // save landed and we navigate to the redirected URL — exactly like the
  // old plain POST. But if the network is dead (navigator says online
  // yet the server is unreachable — the ERR_ADDRESS_UNREACHABLE case),
  // the fetch throws and the data is queued offline instead of being
  // lost on a browser error page.
  function queueOfflineForm(form, entity, kind, fd) {
    var rec = { uuid: (fd.get('uuid') || uuid()), idempotency_key: uuid(), updated_at: new Date().toISOString(), sync_status: 'pending' };
    function done(msg) {
      toast(msg || 'Offline — saved locally. It will sync when internet returns.', 'success');
      form.reset();
      if (window.SanitarySync) window.SanitarySync.updateBadge();
      // Show the just-queued record immediately: re-render the pending
      // rows (idempotent — previously injected rows are removed first).
      try { if (typeof renderPendingRows === 'function') renderPendingRows(); } catch (e) {}
    }
    if (kind === 'delete') {
      rec._delete = true;
      queueSync(entity, rec, 'delete').then(function () { done('Offline — delete queued. It will sync when internet returns.'); });
      return;
    }
    if (kind === 'purchase') {
      rec.supplier_id = fd.get('supplier_id') || null;
      rec.invoice_no = fd.get('invoice_no') || '';
      rec.purchase_date = fd.get('purchase_date') || new Date().toISOString().slice(0, 10);
      rec.items = [];
      fd.forEach(function (v, k) {
        var m = k.match(/^items\[(\d+)\]\[(\w+)\]$/);
        if (!m) return;
        var i = parseInt(m[1], 10);
        rec.items[i] = rec.items[i] || {};
        rec.items[i][m[2]] = v;
      });
      rec.items = rec.items.filter(function (x) { return !!x; });
      if (!rec.items.length) { toast('Add at least one product.', 'error'); return; }
      idbPut('purchases', rec)
        .then(function () { return queueSync('purchases', rec, 'create_purchase'); })
        .then(function () { done(); });
      return;
    }
    fd.forEach(function (v, k) {
      if (k === 'csrf' || k === 'act' || k === 'id' || k === 'uuid') return;
      rec[k] = v;
    });
    idbPut(entity, rec)
      .then(function () { return queueSync(entity, rec, 'upsert'); })
      .then(function () { done(); });
  }
  function initOfflineForms() {
    document.querySelectorAll('form[data-offline-entity]').forEach(function (form) {
      form.addEventListener('submit', function (ev) {
        if (ev.defaultPrevented) return; // e.g. user cancelled a delete confirm
        ev.preventDefault();
        var entity = form.getAttribute('data-offline-entity');
        var kind = form.getAttribute('data-offline-kind') || 'save';
        var fd = new FormData(form);
        if (navigator.onLine) {
          fetch(form.action || window.location.href, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (res) {
              if (res.ok) { window.location.href = res.url; return; } // follow the server's redirect
              if (res.status === 401 || res.status === 419) { toast('Session expired — please log in again.', 'error'); return; }
              queueOfflineForm(form, entity, kind, fd);
            })
            .catch(function () { queueOfflineForm(form, entity, kind, fd); });
          return;
        }
        queueOfflineForm(form, entity, kind, fd);
      });
    });
  }
  document.addEventListener('DOMContentLoaded', initOfflineForms);

  // ---------- Pending records in the lists ----------
  // A page served offline is a snapshot from the last online visit, so
  // records saved offline would be invisible in the list. Inject the
  // pending local records at the top of the table, marked "Pending sync".
  // (Deletes queued offline cannot be hidden the same way — the cached
  // rows carry no uuid in the DOM — but the delete itself still syncs.)
  var PENDING_LISTS = {
    products: { store: 'products', cells: function (r, look) {
      return [r.name || '', r.sku || '', (look.categories || {})[r.category_id] || '', 'Rs ' + money(r.purchase_price || 0), 'Rs ' + money(r.sale_price || 0), String(r.quantity || 0), r.unit || 'Piece'];
    }, lookups: ['categories'] },
    categories: { store: 'categories', cells: function (r) { return [r.name || '', '—']; } },
    customers: { store: 'customers', cells: function (r) { return [r.name || '', r.phone || '', r.address || '', 'Rs 0', 'Rs 0']; } },
    suppliers: { store: 'suppliers', cells: function (r) { return [r.name || '', r.phone || '', r.address || '', 'Rs 0', 'Rs 0']; } },
    expenses: { store: 'expenses', cells: function (r) { return [(r.expense_date || '').slice(0, 10), r.category || '', 'Rs ' + money(r.amount || 0), r.note || '']; } },
    purchases: { store: 'purchases', cells: function (r, look) {
      return [r.invoice_no || '', (r.purchase_date || '').slice(0, 10), (look.suppliers || {})[r.supplier_id] || '—', 'Rs ' + money(r.total || 0)];
    }, lookups: ['suppliers'] }
  };
  // Drop rows injected by an earlier renderPendingRows() call. Injected
  // rows carry data-pending-row; server-rendered rows never do, so this
  // can never remove a real row. Makes re-rendering idempotent.
  function clearPendingRows(tbody) {
    var old = tbody.querySelectorAll('tr[data-pending-row]');
    for (var i = 0; i < old.length; i++) { old[i].remove(); }
  }
  function renderPendingRows() {
    var m = window.location.search.match(/[?&]page=([^&]+)/);
    var cfg = PENDING_LISTS[m ? m[1] : 'dashboard'];
    if (!cfg) return;
    var tbody = document.querySelector('table.table-striped tbody'); // the main list (not the small form/history tables)
    if (!tbody) return;
    clearPendingRows(tbody);
    idbAll(cfg.store).then(function (rows) {
      var pending = rows.filter(function (r) { return r.sync_status === 'pending'; });
      if (!pending.length) return;
      var lookJobs = (cfg.lookups || []).map(function (store) {
        return idbAll(store).then(function (ls) {
          var map = {};
          ls.forEach(function (x) { map[x.id] = x.name; });
          var out = {}; out[store] = map; return out;
        });
      });
      return Promise.all(lookJobs).then(function (parts) {
        var look = {};
        parts.forEach(function (p) { Object.assign(look, p); });
        // Drop the "No ... found." placeholder row, if that is all there is.
        var ph = tbody.querySelector('tr td.text-muted[colspan]');
        if (ph && ph.closest('tr')) { ph.closest('tr').remove(); }
        // A second render may have appended rows while this one was
        // waiting on IndexedDB — drop them before appending, so the
        // table ends up with exactly one set of pending rows.
        clearPendingRows(tbody);
        pending.forEach(function (r) {
          var tr = document.createElement('tr');
          tr.className = 'table-warning';
          tr.setAttribute('data-pending-row', '1');
          cfg.cells(r, look).forEach(function (txt) {
            var td = document.createElement('td'); td.textContent = txt; tr.appendChild(td);
          });
          var badgeTd = document.createElement('td');
          badgeTd.innerHTML = '<span class="badge bg-warning text-dark">Pending sync</span>';
          tr.appendChild(badgeTd);
          tbody.insertBefore(tr, tbody.firstChild);
        });
      });
    }).catch(function () {});
  }
  document.addEventListener('DOMContentLoaded', renderPendingRows);
  // After a successful sync, server-confirmed records are marked synced in
  // IndexedDB — drop the yellow "Pending sync" rows without a page reload.
  window.addEventListener('sanitary-pending-changed', renderPendingRows);

  // ---------- Offline page prefetch ----------
  // Once per tab session, while online, fetch every app page in the
  // background so the Service Worker caches them. Then every page opens
  // offline — not just the ones the user happened to visit before.
  // (The worker's fetch handler caches each successful GET.)
  // This runs after login, so each page returns its real HTML instead of
  // the login redirect the worker would cache at install time.
  function prefetchOfflinePages() {
    if (!navigator.onLine) return;
    try { if (sessionStorage.getItem('sanitary-prefetch-done')) return; } catch (e) { return; }
    var pages = ['dashboard', 'pos', 'products', 'categories', 'customers', 'suppliers', 'purchases', 'expenses', 'reports', 'settings'];
    try { sessionStorage.setItem('sanitary-prefetch-done', '1'); } catch (e) {}
    pages.forEach(function (p) {
      fetch('index.php?page=' + p, { credentials: 'same-origin' }).catch(function () {});
    });
  }
  document.addEventListener('DOMContentLoaded', prefetchOfflinePages);
})();
