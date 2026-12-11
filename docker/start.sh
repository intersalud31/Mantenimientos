#!/bin/sh
set -eu
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
composer install --no-interaction --prefer-dist --no-scripts
php artisan package:discover --ansi
# Do not generate keys, migrate or import data at startup.
exec php artisan serve --host=0.0.0.0 --port=8000
