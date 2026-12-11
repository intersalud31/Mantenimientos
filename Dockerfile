FROM php:8.4.28-cli@sha256:150f2510d8d74a01a9dffa2fcaf1ec59050b9b8d6cf5c29ffa32b668f4fa0f01
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libzip-dev libicu-dev libonig-dev \
    && docker-php-ext-install pdo_mysql zip intl mbstring \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2@sha256:faffbcaa22e8687143d4d26d474105f78a9ab13cd2835e3292b52d2768d75e50 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . /var/www/html
