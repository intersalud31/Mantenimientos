#!/bin/sh
set -eu
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
composer install --no-interaction --prefer-dist --no-scripts
php artisan package:discover
php vendor/phpunit/phpunit/phpunit --do-not-cache-result --fail-on-phpunit-notice --fail-on-phpunit-deprecation
php vendor/phpunit/phpunit/phpunit tests/Integration/Sgi --do-not-cache-result --fail-on-phpunit-notice --fail-on-phpunit-deprecation
