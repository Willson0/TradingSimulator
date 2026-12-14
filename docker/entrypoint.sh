#!/bin/sh
set -eu

if [ "$1" = apache2-foreground ]; then
    : "${APP_KEY:?Set APP_KEY in .env.docker}"
    mkdir -p /data
    touch /data/database.sqlite
    chown www-data:www-data /data /data/database.sqlite
    su -s /bin/sh www-data -c 'php artisan migrate --force --no-interaction'
fi

exec docker-php-entrypoint "$@"
