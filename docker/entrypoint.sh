#!/bin/sh
# Anything other than the default "serve" command is run as-is, which is how the
# queue worker service reuses this image.
if [ "$1" != "serve" ]; then
    exec "$@"
fi

set -e

cd /var/www/html

[ -f .env ] || cp .env.example .env
[ -n "${APP_KEY:-}" ] || php artisan key:generate --force --no-interaction
[ -f database/database.sqlite ] || touch database/database.sqlite

php artisan migrate --seed --force --no-interaction

exec php artisan serve --host=0.0.0.0 --port=8000
