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
│   ├── .htaccess       Apache hardening (no directory listing, no dotfiles).
│   └── assets/         CSS/JS (Bootstrap vendored locally), Service Worker,
│                       PWA manifest. No CDN, so it works offline.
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
- **Status.** The `#sync-badge` in `views/layout.php` shows `Online`,
  `Offline`, `Pending sync: N`, `Sync failed: N — retrying`,
  `Syncing…`, `Synced`, and the conflict note above.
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
