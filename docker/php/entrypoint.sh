#!/bin/sh
set -eu

APP_RUNTIME_UID="$(stat -c '%u' /var/www/app 2>/dev/null || echo 1000)"
APP_RUNTIME_GID="$(stat -c '%g' /var/www/app 2>/dev/null || echo 1000)"
CURRENT_UID="$(id -u)"

mkdir -p /var/www/app/var/cache /var/www/app/var/log /var/app/storage/input /var/app/storage/output

if [ "${CURRENT_UID}" = "0" ]; then
    chown -R "${APP_RUNTIME_UID}:${APP_RUNTIME_GID}" /var/www/app/var /var/app/storage

    if [ "${1:-}" = "php-fpm" ]; then
        sed -ri "s/^user = .*/user = ${APP_RUNTIME_UID}/" /usr/local/etc/php-fpm.d/www.conf
        sed -ri "s/^group = .*/group = ${APP_RUNTIME_GID}/" /usr/local/etc/php-fpm.d/www.conf
    fi
fi

if [ ! -f /var/www/app/vendor/autoload.php ]; then
    git config --global --add safe.directory /var/www/app || true

    while ! mkdir /tmp/convertoria-composer-lock 2>/dev/null; do
        [ -f /var/www/app/vendor/autoload.php ] && break
        sleep 1
    done

    if [ ! -f /var/www/app/vendor/autoload.php ]; then
        composer install --no-interaction --prefer-dist
    fi

    rmdir /tmp/convertoria-composer-lock 2>/dev/null || true
fi

exec "$@"
