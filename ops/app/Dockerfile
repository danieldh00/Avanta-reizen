# syntax=docker/dockerfile:1
# Laravel API image (PHP-FPM 8.5). Build from the repository root:
#   docker build -f ops/app/Dockerfile -t avanta-api .
# The same image runs the API (php-fpm), the queue worker and the scheduler; only the command differs
# (see ops/docker-compose.yml). Runs as www-data and works with a read-only root filesystem: the only writable
# paths are the storage volume and /tmp.

FROM php:8.5-fpm-alpine@sha256:cb7b14ce4f380d9c3785a6a5c88fb1624026bdf6c907c5620605809cc541adc5 AS base
# Runtime libraries plus the extensions Laravel needs on top of the official image: pdo_pgsql (PostgreSQL),
# intl (locale-aware formatting), pcntl (graceful stop of queue:work), gd with JPEG, PNG and WebP (photo variants of
# the media library), exif (orientation of uploaded photos) and zip (Excel exports with OpenSpout). fcgi provides
# cgi-fcgi for the health check.
# `apk upgrade` pulls in Alpine security fixes that are not yet in the base image. APK_REFRESH (week number, set by
# deploy/apps01/install.sh) rebuilds this layer; without it the build cache keeps the old packages.
ARG APK_REFRESH=""
RUN echo "Alpine updates ${APK_REFRESH:-undated}" \
  && apk upgrade --no-cache \
  && apk add --no-cache fcgi icu-libs libpq libjpeg-turbo libpng libwebp libzip \
  && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev postgresql-dev libjpeg-turbo-dev libpng-dev \
    libwebp-dev libzip-dev \
  && docker-php-ext-configure gd --with-jpeg --with-webp \
  && docker-php-ext-install -j"$(nproc)" exif gd intl pcntl pdo_pgsql zip \
  && apk del --no-network .build-deps \
  && rm -rf /tmp/* /usr/src/php*
COPY ops/app/php.ini /usr/local/etc/php/conf.d/zz-avanta.ini
COPY ops/app/www.conf /usr/local/etc/php-fpm.d/zz-avanta.conf
WORKDIR /var/www/html

FROM base AS vendor
COPY --from=composer:2@sha256:faffbcaa22e8687143d4d26d474105f78a9ab13cd2835e3292b52d2768d75e50 /usr/bin/composer /usr/bin/composer
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist
COPY backend/ ./
# post-autoload-dump runs `artisan package:discover`, which writes bootstrap/cache/packages.php at build time, so the
# read-only image does not need a writable bootstrap/cache.
RUN composer dump-autoload --no-dev --optimize --no-interaction \
  && rm -rf tests .env .env.example phpunit.xml

FROM base
COPY --from=vendor /var/www/html /var/www/html
COPY --chmod=0755 ops/app/entrypoint.sh /usr/local/bin/avanta-entrypoint
COPY --chmod=0755 ops/app/healthcheck.sh /usr/local/bin/avanta-healthcheck
# storage/ is the only writable application path; it becomes a volume in compose. A fresh named volume copies this
# skeleton (with its www-data ownership) from the image.
# storage/app/media (photo variants, own volume) is readable for nginx, which serves it read-only under /api-media/;
# storage/app/media-incoming (uploads waiting for the worker) stays private like the rest.
RUN mkdir -p storage/app/private storage/app/public storage/app/media storage/app/media-incoming \
    storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
  && chown -R www-data:www-data storage \
  && chmod -R u+rwX,go-rwx storage \
  && chmod go+rx storage/app/media
# Logs: stderr for the container log, plus warnings and errors in the log book (app_log, Beheer > Logboek).
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stack \
    LOG_STACK=stderr,app_log \
    LOG_STDERR_FORMATTER=Monolog\\Formatter\\JsonFormatter
USER www-data
EXPOSE 9000
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 CMD ["avanta-healthcheck"]
ENTRYPOINT ["avanta-entrypoint"]
CMD ["php-fpm", "--nodaemonize"]
