# syntax=docker/dockerfile:1

# ---------------------------------------------------------------------------
# Base: PHP 8.4 with the extensions this project needs.
# composer.json requires "php": "^8.4" and config/database.php talks to
# PostgreSQL, so both constraints are baked into a single base image that
# the dependency and runtime stages share.
# ---------------------------------------------------------------------------
FROM php:8.4-fpm-bookworm AS phpbase

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libpq-dev \
        libicu-dev \
        libzip-dev \
        libonig-dev \
        unzip \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pgsql \
        intl \
        zip \
        mbstring \
        bcmath \
        opcache \
        pcntl \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

# ---------------------------------------------------------------------------
# 1. PHP dependencies.
# Composer runs on the real PHP 8.4 base so the platform check declared in
# composer.json is evaluated against the runtime that will execute the code.
# This stage runs before the asset build because the stylesheet imports
# vendor/livewire/flux/dist/flux.css and uses @source globs into vendor/.
# ---------------------------------------------------------------------------
FROM phpbase AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
        --no-dev \
        --no-interaction \
        --no-progress \
        --no-scripts \
        --no-autoloader \
        --prefer-dist

COPY . .
RUN composer dump-autoload \
        --no-dev \
        --optimize \
        --classmap-authoritative \
        --no-scripts

# ---------------------------------------------------------------------------
# 2. Frontend assets (Vite 8 + Tailwind 4, built with pnpm).
# ---------------------------------------------------------------------------
FROM node:22-bookworm-slim AS assets

WORKDIR /app

ENV PNPM_HOME=/pnpm
ENV PATH=$PNPM_HOME:$PATH

RUN corepack enable

COPY package.json pnpm-lock.yaml* .npmrc* ./
RUN if [ -f pnpm-lock.yaml ]; then \
        pnpm install --frozen-lockfile; \
    else \
        pnpm install --no-frozen-lockfile; \
    fi

COPY vite.config.js ./
COPY resources ./resources
COPY public ./public

# resources/css/app.css imports vendor/livewire/flux/dist/flux.css and scans
# vendor/ through @source, so the production vendor tree must be present here.
COPY --from=vendor /app/vendor ./vendor

RUN pnpm run build

# ---------------------------------------------------------------------------
# 3. Application runtime (php-fpm, no web server).
# ---------------------------------------------------------------------------
FROM phpbase AS runtime

ENV APP_ENV=production
ENV APP_DEBUG=false

WORKDIR /var/www/html

COPY --from=vendor /app /var/www/html
COPY --from=assets /app/public/build /var/www/html/public/build

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint

RUN chmod +x /usr/local/bin/entrypoint \
    && mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && php artisan package:discover --ansi \
    && php artisan vendor:publish --tag=laravel-assets --force --ansi \
    && php artisan storage:link --no-interaction --force \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/entrypoint"]
CMD ["php-fpm"]

# ---------------------------------------------------------------------------
# 4. Web server (nginx).
# Built from this same file so both images share the asset stage and nginx
# serves the hashed build output itself instead of proxying every asset
# through PHP-FPM.
# ---------------------------------------------------------------------------
FROM nginx:1.27-alpine AS nginx

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
# Serve the runtime stage's public tree, not the assets-only one: runtime is
# where `vendor:publish --tag=laravel-assets` lands the package assets and where
# `storage:link` creates public/storage. The path is /var/www/html because that
# is where the runtime stage copies the application; /app only exists in the
# assets stage, and referencing it here would fail the build.
COPY --from=runtime /var/www/html/public /var/www/html/public

EXPOSE 80
