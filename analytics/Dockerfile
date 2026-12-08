FROM php:8.5-fpm-bookworm

RUN usermod -u 1000 www-data && groupmod -g 1000 www-data

RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        curl \
        ca-certificates \
        libzip-dev \
        libsqlite3-dev \
        $PHPIZE_DEPS \
    && docker-php-ext-install zip bcmath \
    && docker-php-ext-install pdo_sqlite \
    && apt-get purge -y --auto-remove $PHPIZE_DEPS \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY packages/ecommerce-kafka-consume /var/www/packages/ecommerce-kafka-consume
COPY packages/ecommerce-gateway-trust /var/www/packages/ecommerce-gateway-trust
COPY packages/ecommerce-observability /var/www/packages/ecommerce-observability
COPY analytics/composer.json analytics/composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts --no-autoloader

COPY analytics/ .

RUN composer install --no-interaction --prefer-dist --optimize-autoloader \
    && cp .env.example .env \
    && php artisan key:generate --force --no-interaction \
    && touch database/database.sqlite

COPY analytics/docker/entrypoint.sh /usr/local/bin/analytics-entrypoint
RUN chmod +x /usr/local/bin/analytics-entrypoint

ENTRYPOINT ["analytics-entrypoint"]
CMD ["php-fpm"]