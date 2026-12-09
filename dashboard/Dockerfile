FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev

FROM node:24-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json* ./
RUN npm ci
COPY --from=vendor /app ./
RUN npm run build

FROM serversideup/php:8.5-fpm-nginx
USER root
RUN install-php-extensions gd imagick
USER www-data
ENV AUTORUN_ENABLED=true \
    PHP_OPCACHE_ENABLE=1 \
    LOG_CHANNEL=stderr
COPY --chown=www-data:www-data --from=vendor /app /var/www/html
COPY --chown=www-data:www-data --from=assets /app/public/build /var/www/html/public/build
ARG GIT_COMMIT
ARG BUILD_DATE
ENV GIT_COMMIT=$GIT_COMMIT \
    BUILD_DATE=$BUILD_DATE
