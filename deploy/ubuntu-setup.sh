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
# Project zip ka naam (agar alag naam se upload kiya ho to yahan badlein)
PROJECT_ZIP="${PROJECT_ZIP:-Sanitary-Shop-Management-System-PHP.zip}"
APP_DIR="/var/www/sanitary"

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
if [ -f "$PROJECT_ZIP" ]; then
  unzip -q -o "$PROJECT_ZIP" -d /tmp/sanitary-unzip
  cp -r /tmp/sanitary-unzip/sanitary-shop-web/. "$APP_DIR"/
  rm -rf /tmp/sanitary-unzip
else
  echo "Zip nahi mili: $PROJECT_ZIP — is folder mein zip rakhein ya PROJECT_ZIP badlein."
  exit 1
fi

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

echo ""
echo "==> HO GAYA! Browser mein kholein: http://${DOMAIN_OR_IP}/"
echo "    Login: admin / ${ADMIN_PASSWORD}  (pehli dafa password change karna lazmi hai)"
