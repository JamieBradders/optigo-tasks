ARG PHP_VERSION=8.4
ARG NODE_VERSION=22

FROM serversideup/php:${PHP_VERSION}-fpm-nginx-trixie AS base
USER root
# Umbrel's app data belongs to 1000:1000.
# The base image tells browsers to use only HTTPS for the whole hostname, on every port. Behind an HTTPS proxy that would break other apps
# on the same machine that use plain HTTP, so leave that choice to the proxy.
RUN docker-php-serversideup-set-id www-data 1000:1000 \
    && docker-php-serversideup-set-file-permissions --owner 1000:1000 \
    && install -d -o 1000 -g 1000 /data \
    && sed -i '/Strict-Transport-Security/d' /etc/nginx/server-opts.d/security.conf
USER www-data
WORKDIR /var/www/html

FROM base AS vendor
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY --chown=www-data:www-data . .
RUN composer dump-autoload --no-dev --optimize

FROM node:${NODE_VERSION}-trixie-slim AS node_modules
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci

# Wayfinder runs `php artisan` while the frontend is built, so this stage needs both PHP and Node.
FROM vendor AS assets
COPY --from=node_modules /usr/local/bin/node /usr/local/bin/node
COPY --from=node_modules --chown=www-data:www-data /app/node_modules ./node_modules
ENV VITE_APP_NAME="OptiGo Tasks"
RUN node_modules/.bin/vp build

FROM base AS production
ARG APP_VERSION=dev
# TRUSTED_PROXY is the base image's setting, which otherwise trusts Cloudflare's IP header. The base image's migrations are turned off
# because docker/entrypoint.d runs them, after a backup.
ENV APP_NAME="OptiGo Tasks" \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    PHP_OPCACHE_ENABLE=1 \
    TRUSTED_PROXY=off \
    AUTORUN_LARAVEL_MIGRATION=false \
    HEALTHCHECK_PATH=/up
# Without these, the image would carry the base image's name, version and licence.
LABEL org.opencontainers.image.title="OptiGo Tasks" \
    org.opencontainers.image.description="Plan and track work in Projects and Tasks, on your own server." \
    org.opencontainers.image.version="${APP_VERSION}" \
    org.opencontainers.image.licenses="AGPL-3.0-only" \
    org.opencontainers.image.authors="Jamie Bradley" \
    org.opencontainers.image.vendor="OptiGo" \
    org.opencontainers.image.url="https://github.com/JamieBradders/optigo-tasks" \
    org.opencontainers.image.source="https://github.com/JamieBradders/optigo-tasks" \
    org.opencontainers.image.documentation="https://github.com/JamieBradders/optigo-tasks"
COPY --from=vendor --chown=www-data:www-data /var/www/html ./
COPY --from=assets --chown=www-data:www-data /var/www/html/public/build ./public/build
COPY --chmod=755 docker/entrypoint.d/ /etc/entrypoint.d/
# The version shown in settings. It is a file so that it can't be changed by setting an environment variable.
RUN echo "$APP_VERSION" > VERSION
# The base image asks for SIGQUIT, which its process manager ignores, so Docker would kill the app after 10 seconds on every stop.
STOPSIGNAL SIGTERM
