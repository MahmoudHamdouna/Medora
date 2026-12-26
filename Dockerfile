FROM node:24-bookworm-slim@sha256:57701ab7c5e907b8a28c043c4ae5dad66156fc2016bc05602f07d688cf2c0202 AS assets
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN npm run build

FROM serversideup/php:8.4-fpm-nginx@sha256:e0f6a99c3a7b889f1544b1c76073bad748015890119e54b109999ce1793e181d
USER root
RUN install-php-extensions intl
WORKDIR /var/www/html
COPY --chown=www-data:www-data composer.json composer.lock ./
USER www-data
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY --chown=www-data:www-data . .
RUN test ! -e .env && test ! -e public/hot && test ! -e bootstrap/cache/config.php \
    && mkdir -p bootstrap/cache storage/app/private storage/app/public storage/logs \
        storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && composer dump-autoload --no-dev --optimize --no-interaction \
    && composer check-platform-reqs --no-dev
COPY --from=assets --chown=www-data:www-data /build/public/build ./public/build
COPY --chmod=755 deploy/50-medora.sh /etc/entrypoint.d/50-medora.sh
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr APP_TIMEZONE=Asia/Jerusalem \
    DB_CONNECTION=pgsql DB_SSLMODE=require QUEUE_CONNECTION=sync SESSION_SECURE_COOKIE=true \
    PHP_OPCACHE_ENABLE=1 PHP_FPM_PM_MAX_CHILDREN=4
EXPOSE 8080
