#!/bin/sh
#
# Container entrypoint for the application image.
# Runs once per container start, before php-fpm takes over.
#
set -eu

cd /var/www/html

fix_permissions() {
    chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true
    chmod -R ug+rwX storage bootstrap/cache 2>/dev/null || true
}

# A named volume mounted over storage/ keeps its content across deploys, but it
# may have been created by an older image or with different ownership.
mkdir -p \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

fix_permissions

if [ "${APP_ENV:-production}" = "production" ] && [ "${APP_DEBUG:-false}" != "false" ]; then
    echo "WARNING: APP_DEBUG is enabled while APP_ENV=production." >&2
fi

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    echo "==> Running database migrations"
    php artisan migrate --force --no-interaction
fi

if [ "${RUN_STORAGE_LINK:-true}" = "true" ]; then
    php artisan storage:link --no-interaction >/dev/null 2>&1 || true
fi

if [ "${CACHE_APP:-true}" = "true" ]; then
    echo "==> Caching configuration and compiled views"
    php artisan config:cache --no-interaction
    php artisan view:cache --no-interaction
fi

# Anything written above (config cache, compiled views, logs) belongs to root,
# so hand the writable tree back to PHP before starting.
fix_permissions

exec "$@"
