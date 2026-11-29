# Development tools image. Used only on computers with Docker (docker-compose.yml).
# Production uses its own image (S1.16).
FROM node:22-bookworm-slim AS node

FROM serversideup/php:8.4-cli

USER root

# gd is built with WebP support by install-php-extensions.
RUN install-php-extensions intl bcmath gd exif pcntl redis zip pdo_pgsql

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip rsync postgresql-client redis-tools \
    && rm -rf /var/lib/apt/lists/*

# Node 22
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -sf /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -sf /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

# Composer 2 ships with the base image; fail the build if it does not.
RUN composer --version

# The repo is mounted from the host.
RUN git config --system --add safe.directory /app

ENV COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /app

CMD ["sleep", "infinity"]
