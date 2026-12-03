# Architecture — Sanitary Shop Management System

Core PHP 8 (no framework), MySQL with a SQLite offline fallback, Bootstrap 5,
Vanilla JavaScript, IndexedDB, Service Worker, PWA. One request flows like this:

```
Browser ──> public/index.php (front controller, ?page= routing)
              └─> src/bootstrap.php (sessions, security headers, config, DB)
                    ├─> config/app.php (settings + storage/config.local.php overrides)
                    ├─> src/Core/db.php (PDO, schema, seeds, stock movements, sync logs)
                    ├─> src/Core/auth.php (login, roles, password change)
                    └─> src/Core/helpers.php (escaping, CSRF, UUID, invoices)
              └─> views/<page>.php (page logic + HTML, inside views/layout.php)
Browser ──> public/api.php (JSON REST API: list, search_products, create_sale,
            sync_push, sync_pull, pending_count)
```

## Folder structure

```
sanitary-shop-web/
├── public/             Web root — the ONLY folder the web server serves.
│   ├── index.php       Front controller: every page goes through here.
│   ├── api.php         JSON REST API used by the app and by sync.
│   ├── sw.js           Service Worker at the ROOT (scope '/') — the only
│   │                    place a worker can control page navigations.
│   ├── offline.html    Fallback page shown when offline and no cached page.
│   ├── .htaccess       Apache hardening (no directory listing, no dotfiles).
│   └── assets/         CSS/JS (Bootstrap vendored locally), PWA manifest,
│                       app icon. No CDN, so it works offline. assets/sw.js
│                       is only a retiring stub that unregisters the old
│                       /assets/-scoped worker (see below).
├── config/
│   └── app.php         All settings in one place. Secrets live in
│                       storage/config.local.php (git-ignored) or env vars,
│                       never in code that goes to GitHub.
├── src/
│   ├── bootstrap.php   Runs on every request: session, headers, DB connect.
│   └── Core/           Framework-free core: db.php, auth.php, helpers.php.
├── views/              One file per page. Each view handles its own form
│                       POST (with CSRF check) and then prints HTML.
├── database/
│   └── schema.sql      Full MySQL schema: 13 tables, UUIDs, foreign keys,
│                       indexes. Also the source of truth for db_init().
├── storage/            Writable runtime data ONLY (git-ignored):
│   ├── sanitary_shop.sqlite   SQLite fallback when MySQL is unreachable.
│   ├── config.local.php       Local secrets (DB password, admin password).
│   └── logs/                  App logs.
├── scripts/
│   └── router.php      Router for PHP's built-in server (local testing).
├── deploy/
│   ├── ubuntu-setup.sh Ubuntu/Linode deploy: PHP + MySQL + Nginx, DB,
│   │                    schema import, Nginx site. Idempotent — safe to
│   │                    re-run (schema uses IF NOT EXISTS).
│   └── DEPLOY.md       Step-by-step deploy guide (Roman Urdu).
└── docs/
    └── ARCHITECTURE.md This file.
```

## Rules of the structure

1. **Only `public/` is web-accessible.** `config/`, `src/`, `views/`,
   `database/` and `storage/` must never be served directly. Nginx only
   serves `public/`; Apache `.htaccess` blocks dotfiles and sensitive
   extensions as a second layer.
2. **Config is separate from code.** Nothing secret is hard-coded.
   `config/app.php` reads env vars first, then `storage/config.local.php`.
3. **One entry point.** All pages go through `public/index.php` with a
   whitelisted `?page=` value, so login and the forced password change
   cannot be bypassed by guessing a file name.
4. **Database access only through PDO + prepared statements**, in
   `src/Core/db.php`. Stock never changes without a `stock_movements` row,
   and sales/purchases run inside transactions.
5. **Offline-first.** The browser keeps its own copy in IndexedDB
   (`public/assets/app.js`, `sync.js`). Pending records are queued with
   UUIDs and idempotency keys and are never deleted before the server
   confirms them. Stock moves as deltas, never as absolute overwrites.
   Every form marked `data-offline-entity` saves to IndexedDB and queues
   for sync when there is no internet — sales, purchases, products,
   categories, customers, suppliers and expenses all work this way, as
   well as deletes. The server applies queued records idempotently
   (`api.php` `sync_push` / `create_sale` / `create_purchase`).

## Service Worker — scope, HTTPS, and caching

- **Root scope.** `public/sw.js` is served as `/sw.js` and registered
  with `scope: '/'` from `views/layout.php` and from the login /
  change-password pages. A worker under `assets/` only controls
  `/assets/*` and can never serve page navigations — that was the
  original offline failure. The old `assets/sw.js` is now a stub that
  unregisters the retired worker and deletes its `sanitary-shop-v3`
  cache. Cache name is versioned (`sanitary-shop-v4`); activate deletes
  all older caches. `skipWaiting()` + `clients.claim()` are on.
- **HTTPS is required.** Service Workers only register on HTTPS or
  localhost. The live site's plain HTTP IP (`http://139.162.28.164/`)
  can NEVER run the worker — offline only works on the DuckDNS domain
  with Certbot HTTPS (`deploy/DEPLOY.md`). The code is HTTPS-ready (no
  hard-coded `http://` URLs anywhere in the app) and the deploy script
  takes an optional `DOMAIN` env var that sets `server_name` and
  obtains a Let's Encrypt certificate. Nginx serves `/sw.js` with
  `Cache-Control: no-cache` so browsers never run a stale worker.
- **Install precaches static assets only** (bootstrap, style.css,
  app.js, sync.js, theme.js, manifest.json, icon, offline.html) — never
  pages, because a logged-out fetch would cache the login HTML under
  the wrong URL.
- **Fetch.** `api.php` is network-only, never cached. Navigations are
  network-first and cached ONLY on a same-origin 200 response that was
  not redirected (a 302 login redirect is never cached); the cache key
  is the full URL including `?page=`. Offline, the cached page is
  served, otherwise `offline.html`. Static assets are
  stale-while-revalidate.
- **Prefetch.** After login, `prefetchOfflinePages()` in `app.js`
  fetches all 10 `?page=` URLs once per tab session (online only), so
  the worker caches their real HTML and every page opens offline.

## Offline sync — how it behaves

- **Retry.** A failed push increments `attempts` and stamps
  `last_attempt_at` on the queue item. After 5 attempts the item is
  `failed`, not deleted. `sync.js` retries failed items with exponential
  backoff (30s, 1m, 2m, 4m, capped at 5m); a retried item goes back to
  `pending`. The badge shows `Sync failed: N — retrying` while any item
  is failed.
- **Pull.** `syncNow()` always ends with a `pull()`, even with an empty
  queue, so local master data (products for offline POS search) stays
  fresh. The empty-queue pull is throttled to at most once a minute,
  except on first load / fresh login, when it runs immediately. `sync_pull`
  covers products, categories, customers, suppliers and expenses — never
  sales or purchases (relational items, server-rendered reports).
- **Conflicts.** Offline records carry `updated_at` (ISO, stamped by
  `queueSync` in `app.js`). On `sync_push` the server compares it with
  the row's `updated_at`: if the server's is newer, the overwrite is
  skipped and the record is reported in `conflicts: [{entity, uuid}]`
  (the server version wins). Records without a parseable `updated_at`
  apply as before. The client marks conflicted queue items `synced` so
  they never retry forever, and the badge shows the conflict count.
- **Forms.** Every data-changing form (`data-offline-entity`) is
  submitted with `fetch`, not a plain navigation: online, a 200 means
  the save landed and the browser navigates to the server's redirect
  URL; if the fetch throws (dead route — the `ERR_ADDRESS_UNREACHABLE`
  case — even while `navigator.onLine` is true) the record is queued
  offline instead of being lost on a browser error page. Offline the
  record goes straight into IndexedDB with a UUID idempotency key,
  `updated_at` (ISO) and status `pending`, with the toast "Saved
  offline, will sync automatically". POS sales carry `product_uuid` as
  well as `product_id`, so a product created offline can be sold
  offline too; an offline sale also deducts stock from the local
  IndexedDB copy. Pending records are shown at the top of the lists,
  marked "Pending sync".
- **CSRF / session.** Before pushing, `sync.js` fetches a fresh token
  from `api.php?action=csrf_token` (GET, session-authenticated). A 401
  means the session expired: syncing stops, the queue stays intact,
  and the badge asks the user to log in again; sync resumes after
  login. A 401 never counts as a failed attempt.
- **Status.** The `#sync-badge` in `views/layout.php` shows `Online`,
  `Offline`, `Pending sync: N`, `Sync failed: N — retrying`,
  `Syncing…`, `Synced`, the conflict note above, and `Session expired
  — please log in again`. The dashboard "Pending Sync Records" card is
  updated from the local queue count as well.
6. **No dummy pages.** Every `?page=` value maps to a working view; there
   are no placeholder buttons or dead links.

## Where to add a new feature

- New page: add `views/<name>.php`, add the name to `$allowed` and `$titles`
  in `public/index.php`, and add the link in `views/layout.php`.
- New API action: add a branch in `public/api.php` (session auth + CSRF on
  POST, JSON out through `api_out()` / `api_err()`).
- New table: add it to `database/schema.sql` AND to `db_init()` in
  `src/Core/db.php`, so both MySQL and the SQLite fallback create it.
- New setting: add it to `config/app.php` with a safe default.
