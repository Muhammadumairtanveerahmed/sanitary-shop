#!/usr/bin/env bash
# Sanitary Shop Management System — Linode (Ubuntu) deploy script.
# Run ON the server as root (or with sudo) from the folder where you
# uploaded the project zip. It installs PHP + MySQL + Nginx, creates the
# database, copies the app to /var/www/sanitary and configures Nginx.
#
# Change the 3 values below first, then run:
#   sudo bash ubuntu-setup.sh
set -euo pipefail

# ---------- EDIT THESE ----------
APP_DB_PASS="CHANGE_ME_STRONG_PASSWORD"   # MySQL password for the app user
DOMAIN_OR_IP="139.162.28.164"             # Your domain, or leave the IP
ADMIN_PASSWORD="admin12345"               # Initial admin password (must be changed on first login)
# --------------------------------
# Optional: HTTPS for a domain (DuckDNS, e.g. sanitaryshop.duckdns.org).
#   DOMAIN=sanitaryshop.duckdns.org sudo -E bash ubuntu-setup.sh
# If DOMAIN is set, the script uses it as server_name and obtains a free
# HTTPS certificate from Certbot. Without DOMAIN, the site runs on
# IP-only HTTP as before.
# NOTE: The Service Worker / offline mode only works on an HTTPS domain —
# browsers never register a Service Worker on a plain HTTP IP.
DOMAIN="${DOMAIN:-}"
if [ -n "$DOMAIN" ]; then DOMAIN_OR_IP="$DOMAIN"; fi
# Project zip file name (change here if you uploaded it under a different name)
PROJECT_ZIP="${PROJECT_ZIP:-Sanitary-Shop-Management-System-PHP.zip}"
APP_DIR="/var/www/sanitary"

# ---------- Which zip will be used? (stale-zip trap) ----------
# The script always uses the zip in the CURRENT folder — but an old zip
# can be left behind in the deploy folder, and twice the same old zip
# was deployed by mistake.
# So: if a zip exists in both the current folder and /root, the NEWER
# one (by mtime) is used, and its size + sha256 + date are printed at
# the start so you can see which zip was picked.
pick_zip() {
  local here="./$PROJECT_ZIP" root="/root/$PROJECT_ZIP" chosen=""
  if [ -f "$here" ] && [ -f "$root" ]; then
    if [ "$root" -nt "$here" ]; then chosen="$root"; else chosen="$here"; fi
  elif [ -f "$here" ]; then chosen="$here";
  elif [ -f "$root" ]; then chosen="$root";
  else
    echo "Zip not found: $PROJECT_ZIP — place the zip in this folder or in /root."
    exit 1
  fi
  echo "==> Zip: $chosen"
  echo "    size: $(stat -c%s "$chosen") bytes | sha256: $(sha256sum "$chosen" | cut -d' ' -f1) | date: $(stat -c%y "$chosen" | cut -d'.' -f1)"
  echo "    (If this looks like an old zip, upload the correct one and run again.)"
  PROJECT_ZIP="$chosen"
}
pick_zip

if [ "$(id -u)" -ne 0 ]; then
  echo "Run as root or with sudo: sudo bash ubuntu-setup.sh"
  exit 1
fi
# Guard: stop if the password is still the default placeholder.
# (This check does not spell out the full placeholder word, so replacing
#  the password with sed does not break the check itself.)
case "$APP_DB_PASS" in
  *CHANGE_ME*)
    echo "Set APP_DB_PASS in the script first (use a strong password)."
    exit 1
    ;;
esac

echo "==> Installing packages (PHP, MySQL, Nginx)..."
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y -qq php php-fpm php-mysql php-sqlite3 php-mbstring php-curl php-xml php-zip \
  mysql-server nginx unzip curl > /tmp/sanitary-install.log 2>&1 || {
    echo "Install failed. See the log: /tmp/sanitary-install.log"; exit 1; }

PHP_VERSION="$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"
echo "==> PHP $PHP_VERSION found."

echo "==> Creating the MySQL database and user..."
mysql -e "CREATE DATABASE IF NOT EXISTS sanitary_shop CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -e "CREATE USER IF NOT EXISTS 'sanitary'@'127.0.0.1' IDENTIFIED BY '${APP_DB_PASS}';"
mysql -e "GRANT ALL PRIVILEGES ON sanitary_shop.* TO 'sanitary'@'127.0.0.1'; FLUSH PRIVILEGES;"
# The localhost (socket) user is also required, otherwise the schema import fails with "Access denied".
mysql -e "CREATE USER IF NOT EXISTS 'sanitary'@'localhost' IDENTIFIED BY '${APP_DB_PASS}';"
mysql -e "GRANT ALL PRIVILEGES ON sanitary_shop.* TO 'sanitary'@'localhost'; FLUSH PRIVILEGES;"

echo "==> Copying the project to: $APP_DIR"
rm -rf "$APP_DIR"
mkdir -p "$APP_DIR"
unzip -q -o "$PROJECT_ZIP" -d /tmp/sanitary-unzip
cp -r /tmp/sanitary-unzip/sanitary-shop-web/. "$APP_DIR"/
rm -rf /tmp/sanitary-unzip

echo "==> Importing the database schema..."
mysql -h 127.0.0.1 -u sanitary -p"${APP_DB_PASS}" sanitary_shop < "$APP_DIR/database/schema.sql"

echo "==> Writing the config..."
mkdir -p "$APP_DIR/storage"
cat > "$APP_DIR/storage/config.local.php" <<PHP
<?php
return [
  'SANITARY_DB_DRIVER' => 'mysql',
  'SANITARY_DB_HOST' => '127.0.0.1',
  'SANITARY_DB_NAME' => 'sanitary_shop',
  'SANITARY_DB_USER' => 'sanitary',
  'SANITARY_DB_PASS' => '${APP_DB_PASS}',
  'SANITARY_ADMIN_PASSWORD' => '${ADMIN_PASSWORD}',
];
PHP

chown -R www-data:www-data "$APP_DIR"
chmod 750 "$APP_DIR/storage"
find "$APP_DIR" -type d -exec chmod 755 {} \;
find "$APP_DIR" -type f -exec chmod 644 {} \;

echo "==> Configuring Nginx..."
cat > /etc/nginx/sites-available/sanitary <<NGINX
server {
    listen 80;
    server_name ${DOMAIN_OR_IP};
    root ${APP_DIR}/public;
    index index.php;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php${PHP_VERSION}-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
    }

    # Never cache sw.js, otherwise browsers keep running an old Service Worker
    location = /sw.js {
        add_header Cache-Control "no-cache";
        try_files \$uri =404;
    }

    # Never serve storage/ or hidden files over the web
    location ~ /(storage|\.git) {
        deny all;
    }
    location ~ /\. {
        deny all;
    }
}
NGINX
ln -sf /etc/nginx/sites-available/sanitary /etc/nginx/sites-enabled/sanitary
rm -f /etc/nginx/sites-enabled/default
nginx -t
systemctl reload nginx
systemctl enable --now php${PHP_VERSION}-fpm mysql nginx > /dev/null 2>&1 || true

# ---------- HTTPS (only when DOMAIN was given) ----------
if [ -n "$DOMAIN" ]; then
  echo "==> HTTPS: Installing Certbot (domain: $DOMAIN)..."
  apt-get install -y -qq certbot python3-certbot-nginx > /tmp/sanitary-certbot.log 2>&1 || {
    echo "WARNING: Certbot did not install — the site will run on HTTP. Log: /tmp/sanitary-certbot.log"; }
  if [ ! -d "/etc/letsencrypt/live/$DOMAIN" ]; then
    echo "==> HTTPS: Obtaining a certificate (first time)..."
    # DNS must already point at the domain (DuckDNS A record),
    # otherwise this fails — the site still runs on HTTP.
    certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos --register-unsafely-without-email --redirect \
      > /tmp/sanitary-certbot.log 2>&1 || {
      echo "WARNING: No certificate obtained — DNS may not be pointing at the domain yet."
      echo "         Check the DuckDNS A record, then run:"
      echo "         sudo certbot --nginx -d $DOMAIN --non-interactive --agree-tos --register-unsafely-without-email --redirect"
    }
  else
    echo "==> HTTPS: Certificate already exists — not obtained again (the existing one is kept)."
    certbot renew --quiet > /dev/null 2>&1 || true
  fi
  echo ""
  echo "==> Done! Open in your browser: https://${DOMAIN}/"
  echo "    (Offline / Service Worker works ONLY on this HTTPS domain — not on a plain HTTP IP.)"
else
  echo ""
  echo "==> Done! Open in your browser: http://${DOMAIN_OR_IP}/"
  echo "    (IP-only HTTP: the site runs, but Service Worker / offline does NOT work here —"
  echo "     offline mode needs a DuckDNS domain + HTTPS. See deploy/DEPLOY.md.)"
fi
echo "    Login: admin / ${ADMIN_PASSWORD}  (you must change the password on first login)"
