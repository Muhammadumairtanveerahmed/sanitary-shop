# syntax=docker/dockerfile:1
# Sanitary Shop Management System — Core PHP 8 (no framework), PHP-FPM image.
# Pair with docker-compose.yml (Nginx + MySQL). No build step; no secrets baked in.
FROM php:8.2-fpm

# System libraries for the required PHP extensions
RUN apt-get update && apt-get install -y --no-install-recommends \
        libzip-dev \
        zlib1g-dev \
        libonig-dev \
        libxml2-dev \
        libsqlite3-dev \
    && docker-php-ext-install pdo_mysql pdo_sqlite mbstring zip xml bcmath \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

# Application code (Core PHP; public/ is the web root served by Nginx)
COPY . .

# Writable runtime storage (SQLite fallback + logs + local config are NOT baked in)
RUN mkdir -p /var/www/html/storage/logs \
    && chown -R www-data:www-data /var/www/html/storage \
    && chmod -R 775 /var/www/html/storage

# PHP-FPM listens on 9000 (not exposed publicly; Nginx proxies to it)
EXPOSE 9000
CMD ["php-fpm"]
