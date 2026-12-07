# syntax=docker/dockerfile:1

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
RUN composer dump-autoload --optimize --no-dev

FROM serversideup/php:8.4-fpm-nginx AS dev
USER root
RUN install-php-extensions pdo_mysql
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
USER www-data

FROM serversideup/php:8.4-fpm AS prod
USER root
RUN install-php-extensions pdo_mysql
USER www-data
ENV PHP_OPCACHE_ENABLE=1 \
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_MIGRATION=true \
    AUTORUN_LARAVEL_STORAGE_LINK=true \
    AUTORUN_LARAVEL_CONFIG_CACHE=true \
    AUTORUN_LARAVEL_ROUTE_CACHE=true
COPY --chown=www-data:www-data --from=vendor /app /var/www/html
COPY --chmod=755 docker/entrypoint.d/10-storage-dirs.sh /etc/entrypoint.d/10-storage-dirs.sh

FROM nginx:alpine AS web
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=vendor /app/public /var/www/html/public