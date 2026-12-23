# SPDX-License-Identifier: AGPL-3.0-only
ARG PHP_IMAGE=serversideup/php:8.4-fpm-nginx

FROM ${PHP_IMAGE} AS vendor
USER root
WORKDIR /build
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-scripts --prefer-dist --no-autoloader
COPY . .
RUN composer dump-autoload --optimize

FROM node:22-alpine AS assets
WORKDIR /build
COPY package.json package-lock.json .npmrc vite.config.js ./
RUN npm ci
COPY resources resources
RUN npm run build

FROM ${PHP_IMAGE}
ENV PHP_OPCACHE_ENABLE=1
COPY --chown=www-data:www-data --from=vendor /build /var/www/html
COPY --chown=www-data:www-data --from=assets /build/public/build /var/www/html/public/build
