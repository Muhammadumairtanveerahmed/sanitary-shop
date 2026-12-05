# Sanitary Shop Management System

![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8.0-4479A1?logo=mysql&logoColor=white)
![SQLite](https://img.shields.io/badge/SQLite-3-003B57?logo=sqlite&logoColor=white)
![PWA](https://img.shields.io/badge/PWA-Offline--First-5A0FC8?logo=pwa&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?logo=bootstrap&logoColor=white)

An **offline-first shop management system** for a sanitaryware store — point of sale, inventory, purchases, customers, suppliers, expenses and reports in one web app. It keeps working with no internet connection and syncs automatically when the connection returns.

Built with **core PHP 8 (no framework)**, **MySQL** with a **SQLite fallback**, **Bootstrap 5** (vendored, no CDN), vanilla JavaScript, **IndexedDB**, a **Service Worker** and **PWA** support.

## Features

- **Dashboard** — total products, today's sales, total purchases, today's profit, low-stock alerts, total customers and pending sync records
- **Products** — full CRUD, SKU / barcode, category, purchase and sale prices, quantity, unit (Piece, Box, Meter, Kg, Litre, Set, Packet), minimum-stock alerts, search and pagination
- **Categories** — Pipes, Taps and Faucets, Wash Basins, Toilets and Commodes, Showers, Bathroom Accessories, Water Tanks, Fittings and Accessories, plus custom categories
- **Point of Sale** — product search, cart, quantity changes, discounts, subtotal and grand total, customer selection, unique invoice numbers, printable receipts, automatic stock deduction
- **Purchases** — supplier purchases with line items and invoices; stock increases automatically, with full history
- **Customers** — CRUD, purchase history, balances and payment records
- **Suppliers** — CRUD, purchase history, balances and payment tracking
- **Expenses** — daily expenses by category, amount and date, with history
- **Reports** — daily, weekly and monthly sales, purchases, profit & loss, inventory, customer balances and supplier balances, with date filters and CSV export
- **Offline-first** — every module works offline. Records are stored in IndexedDB and synced to the server on reconnect with idempotency keys, so nothing is lost and nothing is duplicated. Pending records are never deleted before the server confirms them, and stock always moves as deltas.
- **Sync status** — a live badge shows Online, Offline, Pending sync, Syncing, Synced, or Sync failed with retry; failed items are retried with exponential backoff and never silently dropped. Duplicate SKUs are repaired automatically on sync.
- **Security** — login with `password_hash`, secure sessions, CSRF protection on every POST, prepared statements, input validation and escaped output
- **Dark / light mode** — theme toggle on every page and on the login page; the choice is saved in the browser and follows the system preference on first visit

## Tech stack

| Layer | Technology |
| --- | --- |
| Backend | Core PHP 8 (no framework), PDO |
| Database | MySQL 8 (primary), SQLite (automatic fallback) |
| Frontend | Bootstrap 5.3 (vendored), vanilla JavaScript |
| Offline | IndexedDB, Service Worker, PWA manifest |
| Server | Nginx or Apache, PHP-FPM |

## Quick start (local)

No Python or XAMPP required — PHP is enough.

```bash
# From the project folder:
php -S 127.0.0.1:8000 -t public scripts/router.php
```

Then open `http://127.0.0.1:8000/` and log in with username `admin` and password `admin12345`. You must change the password on first login.

Without MySQL, the app automatically uses the SQLite file `storage/sanitary_shop.sqlite`, so it works fully offline on a single computer.

On Windows with XAMPP, copy this folder to `htdocs/sanitary` and start Apache and MySQL instead.

## Using MySQL

1. Create the database and import the schema:
   ```bash
   mysql -u root -p < database/schema.sql
   ```
2. Create `storage/config.local.php` (this file is git-ignored and never committed):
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

## Deploying to a server

See **[deploy/DEPLOY.md](deploy/DEPLOY.md)** — it installs PHP, MySQL and Nginx on an Ubuntu VPS, imports the schema, configures Nginx, and optionally sets up a free HTTPS domain (DuckDNS + Let's Encrypt). HTTPS is required for the offline Service Worker; on plain HTTP the site runs but offline mode does not.

## Project structure

```
public/index.php        Front controller, ?page= routing, login required
public/api.php          JSON API: list, search, create_sale, sync_push, sync_pull
public/sw.js            Service Worker at the root (scope '/') + offline.html fallback
public/assets/          Bootstrap (vendored), style.css, app.js, sync.js,
                        theme.js (light/dark mode), manifest.json, icon.svg
config/app.php          Settings: MySQL default + SQLite fallback, admin login
src/bootstrap.php       Sessions, security headers, DB init
src/Core/db.php         PDO, schema creation, seed data, stock movements, sync logs
src/Core/auth.php       Login, password change, sessions
src/Core/helpers.php    Escaping, CSRF, UUIDs, invoice numbers
views/                  Layout + dashboard, products, categories, POS, purchases,
                        customers, suppliers, expenses, reports, settings, login
database/schema.sql     Full MySQL schema (13 tables)
storage/                Runtime data only (git-ignored): SQLite fallback file,
                        config.local.php, logs
deploy/                 Ubuntu deploy script + guide
docs/                   Architecture notes
```

See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) for the full architecture, the offline sync rules and the Service Worker design.

## Testing

1. Run `php -l` on every PHP file — all must report "No syntax errors".
2. Start the local server above and open the login page — it must return 200, not 500.
3. Log in as admin, change the password, add a product, make a POS sale, and check the dashboard totals and that stock went down.
4. Record a purchase and check that stock went up.
5. On the Reports page, try Daily / Weekly / Monthly, check the totals and export a CSV.
6. Offline test: stop the network (or open DevTools → Network → Offline), add a product and make a sale — both must save locally and the badge must show Offline / Pending sync. Go back online — the badge must change to Syncing, then Synced, and the sale must appear in Reports.
7. Duplicate test: sync the same sale twice (same idempotency key) — only one sale must exist.

## Notes

- The sync endpoints are built for this app's own server (`api.php`); there is no hosted cloud to sync to — MySQL is the cloud database when you point the app at one.
- The Service Worker (`public/sw.js`, scope `/`) caches the app shell; API calls are network-only, so offline sales are held in IndexedDB, never lost. **It only registers on HTTPS or localhost** — on a plain HTTP IP it cannot register, so use the HTTPS domain from `deploy/DEPLOY.md` for offline mode.
- When there is no internet, saving a product, category, customer, supplier, expense or purchase (and deletes) does not fail — the record is saved in IndexedDB and queued, then pushed to the server automatically when the connection returns. A duplicate SKU shows a clear error instead of failing silently, and a record saved offline appears immediately in the list as "Pending sync".
- The default admin password is `admin12345` and must be changed on first login. Change it in production.
- Never commit `storage/config.local.php` — it holds the database password.
