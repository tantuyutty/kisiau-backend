# syntax=docker/dockerfile:1

FROM composer:2 AS composer

FROM dunglas/frankenphp:1-php8.5-trixie AS app

WORKDIR /app

RUN install-php-extensions pdo_pgsql zip opcache \
    && setcap -r /usr/local/bin/frankenphp

COPY composer.json composer.lock artisan ./
COPY app/ app/
COPY bootstrap/ bootstrap/
COPY config/ config/
COPY database/ database/
COPY public/ public/
COPY resources/views/ resources/views/
COPY routes/ routes/

RUN --mount=from=composer,source=/usr/bin/composer,target=/usr/local/bin/composer \
    mkdir -p bootstrap/cache storage/app/private storage/app/public \
        storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && composer install --no-dev --no-interaction --no-progress --optimize-autoloader \
    && chown -R 10001:10001 bootstrap/cache storage /config /data

FROM node:24-bookworm-slim AS assets

WORKDIR /app

COPY package.json package-lock.json .npmrc ./
RUN npm ci

COPY vite.config.js ./
COPY resources/ resources/
COPY --from=app /app/vendor/laravel/framework/src/Illuminate/Pagination/resources/views/ vendor/laravel/framework/src/Illuminate/Pagination/resources/views/
RUN npm run build

FROM app AS production

COPY --from=assets /app/public/build/ public/build/

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    SERVER_NAME=:8080 \
    SERVER_ROOT=/app/public

USER 10001:10001
EXPOSE 8080

HEALTHCHECK CMD ["curl", "--fail", "--silent", "--show-error", "--output", "/dev/null", "http://127.0.0.1:8080/up"]
