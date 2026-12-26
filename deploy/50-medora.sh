#!/bin/sh
set -eu

cd /var/www/html
# Render generates a stable, base64-encoded 256-bit value for this service.
if [ -z "${APP_KEY:-}" ] && [ -n "${MEDORA_KEY_BASE64:-}" ]; then
    export APP_KEY="base64:${MEDORA_KEY_BASE64}"
fi
export APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:-}}"
: "${APP_KEY:?Set a unique persistent Laravel application key}"
: "${APP_URL:?Set the public URL of this service}"
: "${DATABASE_URL:?Set a PostgreSQL connection URL for this environment}"

php artisan migrate --force --no-interaction
php artisan config:cache
php artisan view:cache
