#!/bin/sh
set -eu
if [ -e /var/www/html/public/storage ] || [ -L /var/www/html/public/storage ]; then
    echo 'Refusing to expose public/storage.' >&2
    exit 1
fi
if [ "${APP_ENV:-}" != production ] || [ "${APP_DEBUG:-}" != false ] || [ "${SESSION_SECURE_COOKIE:-}" != true ]; then
    echo 'Production security settings are missing.' >&2
    exit 1
fi
test -n "${APP_KEY:-}" && test -n "${DB_HOST:-}" && test -n "${DB_DATABASE:-}" && test -n "${DB_USERNAME:-}" && test -n "${DB_PASSWORD:-}"
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
exec "$@"
