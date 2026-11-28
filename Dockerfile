# syntax=docker/dockerfile:1

# Production image: one container that serves the app, drains the queue and runs
# the scheduler. Single-container deployment keeps platforms that bill per
# service (Railway, Render) cheap while still processing jobs in the background.

FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY . .
RUN npm run build

FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
        --no-dev \
        --no-interaction \
        --no-progress \
        --prefer-dist \
        --optimize-autoloader \
        --no-scripts

COPY . .
COPY --from=assets /app/public/build /app/public/build

RUN composer dump-autoload --no-dev --optimize --no-scripts

FROM php:8.4-fpm-alpine

RUN apk add --no-cache bash nginx supervisor postgresql-client curl \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev oniguruma-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql mbstring bcmath pcntl opcache \
    && apk del .build-deps \
    && rm -rf /var/cache/apk/*

# php-fpm clears the environment by default, which would hide the platform's
# env vars from Laravel. Keep them, and size the pool for a small instance.
RUN sed -i \
        -e 's/^pm = dynamic/pm = ondemand/' \
        -e 's/^pm.max_children = .*/pm.max_children = 4/' \
        /usr/local/etc/php-fpm.d/www.conf \
    && printf '\nclear_env = no\npm.max_requests = 500\n' >> /usr/local/etc/php-fpm.d/www.conf

WORKDIR /var/www/html

COPY --from=vendor /app /var/www/html
COPY docker/production/nginx.conf.template /etc/nginx/nginx.conf.template
COPY docker/production/supervisord.conf /etc/supervisord.conf
COPY docker/production/start.sh /usr/local/bin/start

RUN chmod +x /usr/local/bin/start \
    && rm -f bootstrap/cache/*.php \
    && mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=structured \
    LOG_STREAM=php://stderr \
    QUEUE_CONNECTION=database \
    CACHE_STORE=database \
    SESSION_DRIVER=database

EXPOSE 8080

CMD ["/usr/local/bin/start"]
