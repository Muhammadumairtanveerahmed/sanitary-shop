#!/usr/bin/env bash
# Sanitary Shop Management System — Linode (Ubuntu) deploy script.
# Run ON the server as root (or with sudo) from the folder where you
# uploaded the project zip. It installs PHP + MySQL + Nginx, creates the
# database, copies the app to /var/www/sanitary and configures Nginx.
#
# Pehle neeche wali 3 values badal lein, phir chalao:
#   sudo bash ubuntu-setup.sh
set -euo pipefail

# ---------- EDIT THESE ----------
APP_DB_PASS="CHANGE_ME_STRONG_PASSWORD"   # MySQL password for the app user
DOMAIN_OR_IP="139.162.28.164"             # apna domain likhein, ya IP rehne dein
ADMIN_PASSWORD="admin12345"               # pehla admin password (login par change karna lazmi hai)
# --------------------------------
# Optional: domain ke liye HTTPS (DuckDNS, jaise sanitaryshop.duckdns.org).
#   DOMAIN=sanitaryshop.duckdns.org sudo -E bash ubuntu-setup.sh
# DOMAIN set ho to script server_name domain rakhega aur Certbot se free
# HTTPS certificate lega. DOMAIN na ho to aaj jaisa hi IP-only HTTP chalta hai.
# NOTE: Service Worker / offline sirf HTTPS domain par kaam karta hai —
# plain HTTP IP par browser SW register hi nahi karta.
DOMAIN="${DOMAIN:-}"
if [ -n "$DOMAIN" ]; then DOMAIN_OR_IP="$DOMAIN"; fi
# Project zip ka naam (agar alag naam se upload kiya ho to yahan badlein)
PROJECT_ZIP="${PROJECT_ZIP:-Sanitary-Shop-Management-System-PHP.zip}"
APP_DIR="/var/www/sanitary"

# ---------- Kaunsi zip use hogi? (stale-zip trap) ----------
# Script hamesha CURRENT folder ki zip use karta hai — lekin deploy folder
# mein purani zip pari reh jati hai, aur do dafa wahi purani zip lag gayi.
# Is liye: current folder aur /root dono mein zip ho to NAYI wali (mtime)
# use hogi, aur size + sha256 + date shuru mein hi print hogi taake aap
# dekh sakein kaunsi zip lagi.
pick_zip() {
  local here="./$PROJECT_ZIP" root="/root/$PROJECT_ZIP" chosen=""
  if [ -f "$here" ] && [ -f "$root" ]; then
    if [ "$root" -nt "$here" ]; then chosen="$root"; else chosen="$here"; fi
  elif [ -f "$here" ]; then chosen="$here";
  elif [ -f "$root" ]; then chosen="$root";
  else
    echo "Zip nahi mili: $PROJECT_ZIP — is folder ya /root mein zip rakhein."
    exit 1
  fi
  echo "==> Zip: $chosen"
  echo "    size: $(stat -c%s "$chosen") bytes | sha256: $(sha256sum "$chosen" | cut -d' ' -f1) | date: $(stat -c%y "$chosen" | cut -d'.' -f1)"
  echo "    (Agar ye purani zip lagti hai to sahi zip upload karein aur dobara chalao.)"
  PROJECT_ZIP="$chosen"
}
pick_zip

if [ "$(id -u)" -ne 0 ]; then
  echo "Root ya sudo se chalao: sudo bash ubuntu-setup.sh"
  exit 1
fi
# Guard: password abhi bhi default placeholder par hai to ruko.
# (Ye check poora placeholder lafz nahi likhta, taake sed se password
#  badalne par ye check khud kharab na ho.)
case "$APP_DB_PASS" in
  *CHANGE_ME*)
    echo "Pehle script mein APP_DB_PASS badlein (ek mazboot password likhein)."
    exit 1
    ;;
esac

echo "==> Packages install ho rahe hain (PHP, MySQL, Nginx)..."
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y -qq php php-fpm php-mysql php-sqlite3 php-mbstring php-curl php-xml php-zip \
  mysql-server nginx unzip curl > /tmp/sanitary-install.log 2>&1 || {
    echo "Install fail ho gaya. Log dekhein: /tmp/sanitary-install.log"; exit 1; }

PHP_VERSION="$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"
echo "==> PHP $PHP_VERSION mila."

echo "==> MySQL database aur user ban raha hai..."
mysql -e "CREATE DATABASE IF NOT EXISTS sanitary_shop CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -e "CREATE USER IF NOT EXISTS 'sanitary'@'127.0.0.1' IDENTIFIED BY '${APP_DB_PASS}';"
mysql -e "GRANT ALL PRIVILEGES ON sanitary_shop.* TO 'sanitary'@'127.0.0.1'; FLUSH PRIVILEGES;"
# localhost (socket) user bhi chahiye, warna schema import "Access denied" dega.
mysql -e "CREATE USER IF NOT EXISTS 'sanitary'@'localhost' IDENTIFIED BY '${APP_DB_PASS}';"
mysql -e "GRANT ALL PRIVILEGES ON sanitary_shop.* TO 'sanitary'@'localhost'; FLUSH PRIVILEGES;"

echo "==> Project copy ho raha hai: $APP_DIR"
rm -rf "$APP_DIR"
mkdir -p "$APP_DIR"
unzip -q -o "$PROJECT_ZIP" -d /tmp/sanitary-unzip
cp -r /tmp/sanitary-unzip/sanitary-shop-web/. "$APP_DIR"/
rm -rf /tmp/sanitary-unzip

echo "==> Database schema import ho raha hai..."
mysql -h 127.0.0.1 -u sanitary -p"${APP_DB_PASS}" sanitary_shop < "$APP_DIR/database/schema.sql"

echo "==> Config likhi ja rahi hai..."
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

echo "==> Nginx configure ho raha hai..."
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

    # sw.js kabhi cache na ho, warna browser purana Service Worker chalata rahe
    location = /sw.js {
        add_header Cache-Control "no-cache";
        try_files \$uri =404;
    }

    # storage/ aur hidden files kabhi web se na khulein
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

# ---------- HTTPS (sirf jab DOMAIN diya gaya ho) ----------
if [ -n "$DOMAIN" ]; then
  echo "==> HTTPS: Certbot install ho raha hai (domain: $DOMAIN)..."
  apt-get install -y -qq certbot python3-certbot-nginx > /tmp/sanitary-certbot.log 2>&1 || {
    echo "WARNING: Certbot install nahi hua — site HTTP par chalegi. Log: /tmp/sanitary-certbot.log"; }
  if [ ! -d "/etc/letsencrypt/live/$DOMAIN" ]; then
    echo "==> HTTPS: certificate liya ja raha hai (pehli dafa)..."
    # DNS ko pehle domain par point hona chahiye (DuckDNS A record),
    # warna ye fail hoga — site phir bhi HTTP par chalti rahegi.
    certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos --register-unsafely-without-email --redirect \
      > /tmp/sanitary-certbot.log 2>&1 || {
      echo "WARNING: Certificate nahi mila — shayad DNS abhi point nahi hua."
      echo "         DuckDNS par A record check karein, phir ye chalao:"
      echo "         sudo certbot --nginx -d $DOMAIN --non-interactive --agree-tos --register-unsafely-without-email --redirect"
    }
  else
    echo "==> HTTPS: certificate pehle se hai — dobara nahi liya (purana safe hai)."
    certbot renew --quiet > /dev/null 2>&1 || true
  fi
  echo ""
  echo "==> HO GAYA! Browser mein kholein: https://${DOMAIN}/"
  echo "    (Offline / Service Worker SIRF is https domain par kaam karega — plain HTTP IP par nahi.)"
else
  echo ""
  echo "==> HO GAYA! Browser mein kholein: http://${DOMAIN_OR_IP}/"
  echo "    (IP-only HTTP: site chalegi, lekin Service Worker / offline IS par NAHI chalega —"
  echo "     offline ke liye DuckDNS domain + HTTPS chahiye. Dekhein deploy/DEPLOY.md.)"
fi
echo "    Login: admin / ${ADMIN_PASSWORD}  (pehli dafa password change karna lazmi hai)"
