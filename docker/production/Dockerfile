FROM node:22-bookworm-slim@sha256:bb1bfa8eeb0ecbb463fc52f1b689d147b73f53cc57ab6cf0d22eb27504e27070 AS assets
WORKDIR /build
COPY package.json package-lock.json webpack.mix.js ./
RUN npm ci --no-fund
COPY resources ./resources
COPY public/fonts ./public/fonts
RUN npm run production

FROM php:8.4.28-apache@sha256:95c1a1dfaaffef4bcfee563838c50620457a3c00196c4bf5ddb66934d707fea2 AS app
RUN apt-get update && apt-get install -y --no-install-recommends unzip libzip-dev libicu-dev libonig-dev \
    && docker-php-ext-install pdo_mysql zip intl mbstring opcache \
    && a2enmod rewrite ssl headers \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2@sha256:faffbcaa22e8687143d4d26d474105f78a9ab13cd2835e3292b52d2768d75e50 /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/html
COPY . .
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --optimize-autoloader \
    && rm -f /usr/local/bin/composer \
    && mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && test ! -e public/storage && test ! -L public/storage
COPY --from=assets /build/public/js /var/www/html/public/js
COPY --from=assets /build/public/css /var/www/html/public/css
COPY docker/production/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/production/start.sh /usr/local/bin/production-start
RUN chmod 755 /usr/local/bin/production-start
EXPOSE 443
ENTRYPOINT ["/usr/local/bin/production-start"]
CMD ["apache2-foreground"]
