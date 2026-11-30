#!/bin/sh
set -e

# Listen on the port Render assigns.
sed -ri "s/Listen [0-9]+/Listen ${PORT:-10000}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT:-10000}>/" /etc/apache2/sites-available/000-default.conf

# This API keeps no sessions or encrypted data, so a generated key is safe if none is set.
# Set APP_KEY in Render's environment to keep it stable across deploys.
if [ -z "$APP_KEY" ]; then
    export APP_KEY="$(php artisan key:generate --show --no-interaction)"
    echo "APP_KEY not set; generated a temporary one for this container."
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache

# Create/update tables in the Supabase database. If the database is unreachable the API still
# starts and serves weather; searches just aren't saved until the connection works.
php artisan migrate --force --no-interaction || echo "WARNING: migrations failed; check DB_URL / Supabase settings."

exec apache2-foreground
