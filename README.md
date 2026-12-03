# Sanitary Shop Management System

Offline-first, web-based shop management for a sanitary shop. Core PHP 8 (no framework), MySQL with a SQLite offline fallback, Bootstrap 5 (vendored locally, so it works without internet), Vanilla JavaScript, IndexedDB, Service Worker and PWA.

## What it does

- **Dashboard** — total products, today's sales, total purchases, today's profit, low stock, total customers, pending sync records
- **Products** — full CRUD, SKU/barcode, category, purchase/sale price, quantity, unit (Piece/Box/Meter/Kg/Litre/Set/Packet), min-stock alert, search + pagination
- **Categories** — Pipes, Taps and Faucets, Wash Basins, Toilets and Commodes, Showers, Bathroom Accessories, Water Tanks, Fittings and Accessories, plus custom categories
- **POS** — search products, cart, change qty, discount, subtotal/grand total, select customer, unique invoice numbers, print receipt, stock auto-deducts
- **Purchases** — supplier purchases, items, invoice, stock auto-increases, history
- **Customers** — CRUD, purchase history, balance, payment records
- **Suppliers** — CRUD, purchase history, balance, payment tracking
- **Expenses** — daily expenses by category, amount, date, history
- **Reports** — daily / weekly / monthly sales, purchase, profit & loss, inventory, customer balance, supplier balance; date filters + CSV export
- **Offline-first** — everything works offline in IndexedDB; on reconnect it auto-syncs with idempotency keys, never deletes pending records before server confirmation, stock moves as deltas, server `updated_at` wins for master data except pending local records which are pushed first
- **Security** — login, `password_hash`, secure sessions, CSRF on every POST, prepared statements, input validation, escaped output

## Run it (local, offline)

Aasan tareeqa (Roman Urdu):
1. Python ya XAMPP ki zaroorat nahi — sirf PHP chahiye.
2. Is folder mein terminal kholo aur chalao:
   ```
   php -S 127.0.0.1:8000 -t public scripts/router.php
   ```
   Ya Windows par XAMPP mein is folder ko `htdocs/sanitary` mein copy karo aur Apache + MySQL start karo.
3. Browser mein kholo: `http://127.0.0.1:8000/`
4. Login: username `admin`, password `admin12345` — pehli dafa password change karna lazmi hai.

Without MySQL the app uses the SQLite file `storage/sanitary_shop.sqlite` automatically, so it works fully offline on one computer.

## Use MySQL (cloud sync)

1. MySQL mein database banao aur `database/schema.sql` import karo:
   ```
   mysql -u root -p < database/schema.sql
   ```
2. `storage/config.local.php` banao (ye file Git mein nahi jati):
   ```php
   <?php
   return [
     'SANITARY_DB_DRIVER' => 'mysql',
     'SANITARY_DB_HOST' => '127.0.0.1',
     'SANITARY_DB_NAME' => 'sanitary_shop',
     'SANITARY_DB_USER' => 'root',
     'SANITARY_DB_PASS' => 'your-password',
     'SANITARY_ADMIN_PASSWORD' => 'ChooseAStrongPassword123',
   ];
   ```
   Environment variables with the same names also work.

## Files

```
public/index.php        front controller, ?page= routing, login required
public/api.php          REST API: list, search, create_sale, sync_push, sync_pull
public/sw.js            Service Worker at the ROOT (scope '/') + offline.html fallback
public/assets/          bootstrap.min.css/js (vendored), style.css, app.js, sync.js, theme.js (light/dark mode), manifest.json, icon.svg
config/app.php          settings: MySQL default + SQLite fallback, admin login
src/bootstrap.php       sessions, security headers, DB init
src/Core/db.php         PDO, schema creation, seed data, stock movements, sync logs
src/Core/auth.php       login, password change, session
src/Core/helpers.php    escaping, CSRF, UUID, invoice numbers
views/                  layout + dashboard, products, categories, pos, purchases,
                        customers, suppliers, expenses, reports, settings, login
database/schema.sql     full MySQL schema (13 tables)
storage/                writable runtime data: SQLite fallback file + config.local.php (git-ignored)
deploy/                 Ubuntu/Linode deploy script + guide
docs/                   architecture notes
```

## Test it

1. `php -l` on every PHP file — all must say "No syntax errors".
2. Start the server above and open the login page — it must return 200, not 500.
3. Log in as admin, change the password, add a product, make a POS sale, check the Dashboard totals and that stock went down.
4. Record a purchase, check stock went up.
5. Reports page: pick Daily / Weekly / Monthly, check totals, export CSV.
6. Offline test: stop the network (or open DevTools → Network → Offline), add a product and make a sale — both must save locally, the badge must say Offline / Pending sync. Go back online — the badge must change to Syncing, then Synced, and the sale must appear in Reports.
7. Duplicate test: sync the same sale twice (same idempotency key) — only one sale must exist.

## Notes / limits

- Sync endpoints are built for this app's own server (`api.php`); there is no hosted cloud to sync to — MySQL is the cloud database when you point the app at one.
- The Service Worker (`public/sw.js`, scope `/`) caches the app shell; API calls are network-only so offline sales are held in IndexedDB, not lost. **It only registers on HTTPS or localhost** — on the plain HTTP IP it cannot register, so use the DuckDNS domain + Certbot HTTPS from `deploy/DEPLOY.md` for offline to work.
- Light / dark mode: the toggle button (top right, on every page and the login page) switches Bootstrap's `data-bs-theme`. The choice is saved in the browser (localStorage); a first-time visitor gets their system preference. The theme is applied by a tiny script in `<head>` so the page never flashes the wrong colours.
- Offline forms: when there is no internet, saving a product, category, customer, supplier, expense or purchase (and deletes) does not fail — the record is saved in IndexedDB and queued, then pushed to the server automatically when the internet returns (idempotency keys stop duplicates). Sales were already queued this way; the other forms use the same queue now.
- Default admin password is `admin12345` and must be changed on first login. Change it in production.
