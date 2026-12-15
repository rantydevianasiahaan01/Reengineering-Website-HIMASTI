# =========================================================
# Stage 1: Build Aset Frontend (React 19 + Vite + Tailwind)
# =========================================================
FROM node:22.14-alpine AS assets-builder

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY resources ./resources
COPY vite.config.js postcss.config.mjs components.json ./
RUN npm run build

# =========================================================
# Stage 2: Install Dependency PHP Produksi (Composer)
# =========================================================
FROM composer:2.8.6 AS vendor-builder

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --optimize-autoloader \
    --no-scripts

# =========================================================
# Stage 3: Runtime Produksi (PHP 8.4 FPM + Nginx + Non-Root)
# =========================================================
FROM php:8.4.5-fpm-alpine AS app

WORKDIR /var/www/html

RUN apk add --no-cache \
        nginx \
        supervisor \
        curl \
        libpq \
        libpng \
        libjpeg-turbo \
        libwebp \
        freetype \
        libzip \
        libxml2 \
        oniguruma \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        postgresql-dev \
        libpng-dev \
        libjpeg-turbo-dev \
        libwebp-dev \
        freetype-dev \
        libzip-dev \
        libxml2-dev \
        oniguruma-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pgsql \
        gd \
        zip \
        xml \
        mbstring \
        bcmath \
        opcache \
    && apk del .build-deps \
    && rm -rf /var/cache/apk/* /tmp/*

# Buat user non-root dedicated
RUN addgroup -g 1000 -S himasti \
    && adduser -u 1000 -S himasti -G himasti

# Konfigurasi PHP, Nginx, dan Supervisor
COPY docker/php.ini /usr/local/etc/php/conf.d/99-himasti.ini
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh

# Salin kode aplikasi, vendor produksi, dan hasil build Vite
COPY --chown=himasti:himasti . .
COPY --from=vendor-builder --chown=himasti:himasti /app/vendor ./vendor
COPY --from=assets-builder --chown=himasti:himasti /app/public/build ./public/build

# Siapkan direktori writable & hak akses non-root
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh \
    && chmod +x /usr/local/bin/entrypoint.sh \
    && rm -f bootstrap/cache/*.php \
    && mkdir -p \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
        /tmp/nginx/client_temp \
        /tmp/nginx/proxy_temp \
        /tmp/nginx/fastcgi_temp \
        /tmp/nginx/uwsgi_temp \
        /tmp/nginx/scgi_temp \
    && chown -R himasti:himasti \
        /var/www/html/storage \
        /var/www/html/bootstrap/cache \
        /var/www/html/public \
        /tmp/nginx \
    && php artisan package:discover --ansi || true

USER himasti

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8080/up || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
