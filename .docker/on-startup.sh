#!/usr/bin/env bash
# Runs from /docker-entrypoint.d/ before FrankenPHP starts (thedevs php image).
set -e

ENVIRONMENT="${APP_ENV:-dev}"

if [[ "$ENVIRONMENT" == "dev" ]]; then
    echo "== dev: composer install =="
    rm -rf var/cache/*
    composer install --no-interaction
fi

if [[ "$SKIP_DATABASE_MIGRATIONS" != "true" ]]; then
    wait-for-it "${DATABASE_HOST:-db}:${DATABASE_PORT:-5432}" --timeout=30
    time bin/console doctrine:migrations:migrate -vv --allow-no-migration --all-or-nothing --no-interaction
    bin/console app:seed-games --no-interaction
else
    echo "== Skipping database migrations =="
fi

mkdir -p var/cache var/log
chmod -R 777 var
