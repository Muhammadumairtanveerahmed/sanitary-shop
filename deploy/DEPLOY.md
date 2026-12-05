# Deploying to an Ubuntu VPS (Linode)

This guide deploys the Sanitary Shop Management System to an Ubuntu 24.04 VPS (tested on a Linode 2 GB instance, Singapore region). It installs PHP, MySQL and Nginx, creates the database, imports the schema, and configures Nginx — optionally with a free HTTPS domain, which is **required for offline mode**.

> Replace `<server-ip>` with your server's IP address throughout this guide.

## Requirements

- SSH access to the server (root or a sudo user)
- The project zip: `Sanitary-Shop-Management-System-PHP.zip` (which includes the `deploy/` folder)
- A domain with HTTPS is required for the Service Worker / offline mode (see [Domain + HTTPS](#domain--https-duckdns--required-for-offline-mode) below). On a plain HTTP IP the site runs, but offline mode never works.

## Steps

### 1. Upload the zip to the server (from your computer)

```bash
scp Sanitary-Shop-Management-System-PHP.zip root@<server-ip>:/root/
```

If root login is disabled, use your sudo username instead, for example `scp ... umair@<server-ip>:/home/umair/`.

### 2. Log in to the server

```bash
ssh root@<server-ip>
```

### 3. Run the setup script

```bash
cd /root   # or the folder you uploaded the zip to
unzip -o Sanitary-Shop-Management-System-PHP.zip
cd sanitary-shop-web/deploy
nano ubuntu-setup.sh
```

Edit the three values at the top of the script:

- `APP_DB_PASS` — a strong password for the MySQL app user
- `DOMAIN_OR_IP` — your domain if you have one, otherwise your server IP
- `ADMIN_PASSWORD` — the first admin password (default `admin12345`)

Then run:

```bash
sudo bash ubuntu-setup.sh
```

The script installs PHP, MySQL and Nginx, creates the database, imports the schema, and configures Nginx.

**Important — which zip was used?** The script prints the zip's **size, sha256 and date** at the start. If an old zip is sitting in the deploy folder, the script picks the **newer** one (comparing `/root` and the current folder by modification time). Always compare the printed size with the size of the zip you uploaded.

### 4. Open it in the browser

IP-only deployment:

```
http://<server-ip>/
```

Domain + HTTPS deployment:

```
https://<your-subdomain>.duckdns.org/
```

Log in with username `admin` and the password from `ADMIN_PASSWORD`. You must change the password on first login.

## Domain + HTTPS (DuckDNS) — required for offline mode

A Service Worker only runs on **HTTPS or localhost**. On a plain HTTP IP (`http://<server-ip>/`) the browser never registers the worker, so offline mode can never work there. A free domain and free HTTPS work like this:

### 1. Create a subdomain on DuckDNS (free, 2 minutes)

1. Open **https://www.duckdns.org** in your browser and sign in with GitHub or Google.
2. In the **Sub domains** box, enter a name, for example `sanitaryshop` — the full domain becomes `sanitaryshop.duckdns.org`.
3. Click **add domain**.
4. In the IP box below it, enter your server's IP and click **update ip**.
5. Wait 1–2 minutes, then verify from your computer (PowerShell):
   ```powershell
   nslookup sanitaryshop.duckdns.org
   ```
   The answer should be your server's IP. (Use your own subdomain name.)

### 2. Run the script with the domain on the server

```bash
ssh root@<server-ip>
cd /root
unzip -o Sanitary-Shop-Management-System-PHP.zip
cd sanitary-shop-web/deploy
DOMAIN=sanitaryshop.duckdns.org sudo -E bash ubuntu-setup.sh
```

(`-E` is required — without it, sudo drops the `DOMAIN` variable. Use your own subdomain name.)

The script will:
- Set `server_name` in Nginx to the domain
- Install Certbot and obtain a **free Let's Encrypt certificate** (first time only)
- Redirect HTTP to HTTPS
- Keep an existing certificate instead of obtaining a new one

Then open: **`https://sanitaryshop.duckdns.org/`**

### 3. Offline test (HTTPS domain only)

1. Open `https://sanitaryshop.duckdns.org/`, log in
2. Press **Ctrl+Shift+R** (loads the latest code), wait 10 seconds
3. Turn the network OFF → open Products / POS → add a product, make a sale → you should see **"Offline — saved locally"** and the badge should show **"Pending sync"**
4. Turn the network ON → the badge should change to **"Synced"**

**Remember:** offline mode never works on `http://<server-ip>/` — that is a browser restriction, not an app bug. Always use the `https://` domain link.

## Troubleshooting

- Nginx test: `sudo nginx -t`
- PHP errors: `sudo tail -50 /var/log/nginx/error.log`
- App data folder: `/var/www/sanitary/storage` (the SQLite fallback file is created here)
- MySQL check: `sudo mysql -e "SHOW DATABASES;"` — `sanitary_shop` should be listed
- Domain DNS check: `nslookup <your-subdomain>.duckdns.org` — it should return your server's IP
- To obtain a certificate manually: `sudo certbot --nginx -d <your-subdomain>.duckdns.org --non-interactive --agree-tos --register-unsafely-without-email --redirect`
- Service Worker check: open the site in the browser, press **F12 → Console** — you should see `[SW] registered, scope: https://<your-domain>/`. If you see `registration failed` or nothing at all, you are on the HTTP IP — use the HTTPS domain instead.

## Important notes

- `storage/config.local.php` holds the database password — never commit it to a public repository.
- Change the default admin password on first login.
- **Do not change the database password (`APP_DB_PASS`) after deploying** — the script rewrites the config on every deploy, so only change the password when you are about to deploy again, and keep it identical in MySQL and in the script.
