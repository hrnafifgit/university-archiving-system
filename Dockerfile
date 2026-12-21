# Stage 1: PHP 8.4 FPM runtime & Composer production dependencies
FROM php:8.4-fpm-alpine AS php_base

RUN apk add --no-cache \
    $PHPIZE_DEPS \
    linux-headers \
    musl-dev \
    nginx \
    postgresql-client \
    postgresql-dev \
    libsodium-dev \
    libpng-dev \
    libzip-dev \
    zip \
    unzip \
    curl \
    supervisor \
    && docker-php-ext-install pdo pdo_pgsql sodium bcmath gd zip opcache pcntl sockets

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.* ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
RUN composer install --no-dev --optimize-autoloader --prefer-dist --no-interaction

# Stage 2: Build offline Vite assets (CSS, JS, Cairo fonts, FontAwesome)
FROM node:22-alpine AS assets_builder

WORKDIR /app
COPY --from=php_base /var/www/html /app
RUN npm ci --no-audit --no-fund && npm run build

# Stage 3: Final production runtime image (without Node/npm)
FROM php_base AS final

COPY --from=assets_builder /app/public/build /var/www/html/public/build

COPY docker/nginx.conf /etc/nginx/http.d/default.conf.template
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/opcache.ini /usr/local/etc/php/conf.d/opcache.ini
COPY docker/uploads.ini /usr/local/etc/php/conf.d/uploads.ini
COPY docker/zz-php-fpm-pool.conf /usr/local/etc/php-fpm.d/zz-php-fpm-pool.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh \
    && chmod +x /usr/local/bin/entrypoint.sh \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache \
    && chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD sh -c 'curl -fsS "http://127.0.0.1:${PORT:-80}/up" >/dev/null || exit 1'

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
