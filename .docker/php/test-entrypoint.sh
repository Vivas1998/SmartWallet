#!/bin/sh
set -eu
[ "$APP_ENV" = testing ] && [ "$DB_HOST" = mysql_test ] && [ "$DB_DATABASE" = smartwallet_test ] || exit 1
# Laravel reads this file during bootstrap. Never load or overwrite a mounted environment.
[ ! -e .env ] || { echo 'El contenedor de pruebas debe iniciarse sin .env externo.' >&2; exit 1; }
touch .env
export APP_KEY="$(php -r 'echo "base64:".base64_encode(random_bytes(32));')"
mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs public
cp -R /opt/public/. public/
if [ ! -f public/build/manifest.json ]; then
    printf '%s' 'http://127.0.0.1:5174' > public/hot
fi
exec "$@"
