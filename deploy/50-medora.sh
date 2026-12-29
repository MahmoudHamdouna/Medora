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

if [ "${APP_ENV:-}" = staging ] && [ "${RENDER:-}" = true ] && [ "${MEDORA_UPLOADS_DISK:-}" != s3 ]; then
    echo "Staging requires persistent private uploads" >&2
    exit 1
fi
if [ "${MEDORA_UPLOADS_DISK:-}" = s3 ]; then
    : "${MEDORA_S3_ENDPOINT:?Missing upload endpoint}"
    : "${MEDORA_S3_REGION:?Missing upload region}"
    : "${MEDORA_S3_BUCKET:?Missing private bucket}"
    : "${MEDORA_S3_KEY:?Missing upload key}"
    : "${MEDORA_S3_SECRET:?Missing upload secret}"
    case "$MEDORA_S3_ENDPOINT" in
        https://*) ;;
        *) echo "Upload endpoint requires HTTPS" >&2; exit 1 ;;
    esac
fi

php artisan migrate --force --no-interaction
if [ "${MEDORA_PORTFOLIO:-false}" = true ]; then
    php artisan db:seed --class=PortfolioSeeder --force --no-interaction
fi
php artisan config:cache
php artisan view:cache
