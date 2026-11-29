FROM ghcr.io/thedevs-cz/php:8.5

ENV APP_ENV="prod" \
    APP_DEBUG=0 \
    PHP_OPCACHE_VALIDATE_TIMESTAMPS=0 \
    FRANKENPHP_WORKER=1

RUN rm -f $PHP_INI_DIR/conf.d/docker-php-ext-xdebug.ini
# Outer request-size ring (the app refuses > 384 KiB itself, before decoding)
RUN printf 'post_max_size=1M\nupload_max_filesize=1M\nmax_input_vars=200\nexpose_php=Off\n' > $PHP_INI_DIR/conf.d/99-wplay-limits.ini

COPY --link --chmod=755 .docker/on-startup.sh /docker-entrypoint.d/

COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader

COPY . .

RUN composer install --no-dev --no-interaction --classmap-authoritative \
    && rm -rf var/cache/* \
    && APP_SECRET=build bin/console cache:warmup

ARG APP_VERSION=dev
ENV APP_VERSION="${APP_VERSION}"

HEALTHCHECK --interval=15s --timeout=5s --start-period=30s --retries=3 \
    CMD curl -fsS http://localhost:80/-/health-check/liveness || exit 1
