# syntax=docker/dockerfile:1
#
# Production image (docs/DEPLOYMENT.md §3). The development tools image is
# docker/dev/Dockerfile and is never deployed. Names stay neutral (app, platform).
#
#   docker build -t app:test .
#
# The image holds no secrets and no environment: APP_KEY, HASH_KEY, the database
# and the rest come from the server at run time. The app refuses to boot as
# production without APP_KEY and HASH_KEY, so build steps that boot it use
# APP_ENV=build and never cache config.

# 1. PHP dependencies without dev packages or scripts. The class map is written
#    after the source is copied, so it covers app/ and modules/ (authoritative).
#    Extensions are checked in the final stage, which has them.
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist \
        --no-interaction --no-progress --ignore-platform-req=ext-*
COPY . .
RUN composer dump-autoload --no-dev --no-scripts --optimize --classmap-authoritative

# 2. Assets: icon sprite, Vite build, Inter font files, then the size budgets.
#    Tailwind reads class names from app/, modules/ and resources/; the admin
#    theme imports Filament's CSS from vendor. .gitignore keeps Tailwind's
#    source scan off vendor/ and the build output, as in a local build.
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY .gitignore vite.config.js budgets.json ./
COPY scripts/build-sprite.mjs scripts/budget.mjs scripts/
COPY resources resources
COPY modules modules
COPY app app
COPY --from=vendor /app/vendor/filament vendor/filament
COPY --from=vendor /app/vendor/laravel/framework/src/Illuminate/Pagination/resources/views vendor/laravel/framework/src/Illuminate/Pagination/resources/views
RUN npm run build && npm run budget

# 3. The app: PHP-FPM and Nginx (serversideup/php, Alpine, ADR-029) on port 8080.
#    TLS ends at the proxy (Coolify, Cloudflare). No Node, no Composer.
#    icu-data-full: Alpine's default ICU data is English only; intl needs the
#    data for every app locale (en, pcm, ha, yo, ig) and en-NG formatting.
FROM serversideup/php:8.4-fpm-nginx-alpine AS app

USER root
RUN install-php-extensions intl bcmath gd exif redis pcntl zip \
    && apk add --no-cache icu-data-full
COPY docker/php/conf.d/zz-app.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY --chmod=755 docker/entrypoint.d/ /etc/entrypoint.d/

# Upload limits agree with zz-app.ini: a member list may be up to 10 MB
# (members.lists.max_upload_mb), plus room for the rest of the form.
ENV PHP_OPCACHE_ENABLE=1 \
    AUTORUN_ENABLED=false \
    SSL_MODE=off \
    PHP_UPLOAD_MAX_FILE_SIZE=12M \
    PHP_POST_MAX_SIZE=14M \
    NGINX_CLIENT_MAX_BODY_SIZE=14M

USER www-data
WORKDIR /var/www/html

COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=vendor /app/vendor vendor
COPY --chown=www-data:www-data --from=assets /app/public/build public/build
COPY --chown=www-data:www-data --from=assets /app/public/fonts public/fonts

# The package list and Filament's published CSS, JS and fonts (public/css, public/js,
# public/fonts/filament), which composer scripts make in a normal install.
RUN APP_ENV=build php artisan package:discover --ansi \
    && APP_ENV=build php artisan filament:assets --ansi
