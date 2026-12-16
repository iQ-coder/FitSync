# One container for the public demo: the React app and the Laravel API on the same address.

FROM node:22-alpine AS web
WORKDIR /web
COPY frontend/package*.json ./
RUN npm ci
COPY frontend/ ./
ENV VITE_API_URL=/api VITE_DEMO=true
RUN npm run build

FROM dunglas/frankenphp:1-php8.3
RUN install-php-extensions opcache pdo_mysql zip @composer
COPY deploy/php.ini /usr/local/etc/php/conf.d/zz-fitsync.ini
WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction
COPY backend/ ./
COPY --from=web /web/dist/ public/
COPY deploy/start.sh deploy/fresh-data.sh /usr/local/bin/
# sed: the scripts must keep Unix line endings even when checked out on Windows.
RUN composer dump-autoload --no-dev --optimize \
    && php artisan package:discover \
    && php artisan storage:link \
    && sed -i 's/\r$//' /usr/local/bin/start.sh /usr/local/bin/fresh-data.sh \
    && chmod +x /usr/local/bin/start.sh /usr/local/bin/fresh-data.sh

ENV APP_ENV=demo APP_DEBUG=false LOG_CHANNEL=stderr LOG_LEVEL=info \
    DB_CONNECTION=sqlite DB_DATABASE=/data/fitsync.sqlite DB_BUSY_TIMEOUT=5000 DB_JOURNAL_MODE=WAL \
    SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync BCRYPT_ROUNDS=10 \
    FITSYNC_OTP_EXPOSE=true TRUSTED_PROXIES=* PORT=8080
CMD ["start.sh"]
