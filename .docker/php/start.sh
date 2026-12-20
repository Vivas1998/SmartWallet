#!/bin/sh
set -eu

if [ ! -f .env ]; then
    cp .env.example .env
fi

composer install --no-interaction --prefer-dist

if grep -Eq '^APP_KEY=[[:space:]]*$' .env; then
    php artisan key:generate --force
fi
if ! grep -Eq '^APP_KEY=.+$' .env; then
    echo 'Falta APP_KEY en web/.env. Recupera la clave de la instalación antes de arrancar.' >&2
    exit 1
fi

# Keep the Compose APP_URL and avoid logging recovery links.
exec setpriv --reuid=www-data --regid=www-data --init-groups --no-new-privs sh -ec '
php artisan migrate --force
php artisan smartwallet:generate-recurrences --recovery
php artisan smartwallet:generate-loans --recovery
php artisan smartwallet:generate-funds --recovery || echo "Hay fondos pendientes. El planificador volverá a intentarlo." >&2
exec php artisan serve --no-reload --quiet --host=0.0.0.0 --port=8000
'
