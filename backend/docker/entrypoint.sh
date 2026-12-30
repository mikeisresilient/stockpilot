#!/bin/sh
set -eu

cd /var/www/html

if [ -z "${APP_KEY:-}" ]; then
    echo "ERROR: APP_KEY must be configured in the Render environment."
    exit 1
fi

if [ -z "${DB_URL:-}" ] || [ -z "${MIGRATOR_DB_URL:-}" ]; then
    echo "ERROR: DB_URL and MIGRATOR_DB_URL must be configured."
    exit 1
fi

mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    echo "Running pending database migrations with the migration connection..."
    attempt=1
    until php artisan migrate --database=pgsql_migrator --force --no-interaction; do
        if [ "$attempt" -ge 6 ]; then
            echo "ERROR: Database migrations failed after $attempt attempts."
            exit 1
        fi
        echo "Migration attempt $attempt failed; retrying in 5 seconds..."
        attempt=$((attempt + 1))
        sleep 5
    done
fi

echo "Seeding required permission data..."
php artisan db:seed --database=pgsql --force --no-interaction

php artisan config:cache

exec "$@"