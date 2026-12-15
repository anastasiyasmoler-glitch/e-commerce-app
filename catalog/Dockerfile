FROM php:8.5-fpm-bookworm

# Match container www-data uid/gid to the host user (1000) so bind-mounted
# storage/ and bootstrap/cache files keep host-writable ownership.
RUN usermod -u 1000 www-data && groupmod -g 1000 www-data

RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        curl \
        ca-certificates \
        libpq-dev \
        libzip-dev \
        libicu-dev \
        $PHPIZE_DEPS \
    && docker-php-ext-install pdo_pgsql zip bcmath intl \
    && apt-get purge -y --auto-remove $PHPIZE_DEPS \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY packages/ecommerce-kafka-consume /var/www/packages/ecommerce-kafka-consume
COPY packages/ecommerce-kafka-publish /var/www/packages/ecommerce-kafka-publish
COPY packages/ecommerce-gateway-trust /var/www/packages/ecommerce-gateway-trust
COPY packages/ecommerce-observability /var/www/packages/ecommerce-observability
COPY catalog/composer.json catalog/composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts --no-autoloader

COPY catalog/ .

RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer install --no-interaction --prefer-dist --optimize-autoloader \
    && cp .env.example .env \
    && php artisan key:generate --force --no-interaction \
    && php artisan filament:assets --ansi --no-interaction \
    && mkdir -p /opt/catalog-public-seed \
    && cp -a public/. /opt/catalog-public-seed/

COPY catalog/docker/entrypoint.sh /usr/local/bin/catalog-entrypoint
RUN chmod +x /usr/local/bin/catalog-entrypoint

ENTRYPOINT ["catalog-entrypoint"]
CMD ["php-fpm"]