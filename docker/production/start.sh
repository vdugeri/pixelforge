#!/usr/bin/env bash

set -euo pipefail

export PORT="${PORT:-8080}"

# Derive the public URL from the platform when APP_URL is not provided.
if [ -z "${APP_URL:-}" ]; then
    if [ -n "${RAILWAY_PUBLIC_DOMAIN:-}" ]; then
        APP_URL="https://${RAILWAY_PUBLIC_DOMAIN}"
    elif [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
        APP_URL="${RENDER_EXTERNAL_URL}"
    else
        APP_URL="http://localhost:${PORT}"
    fi
fi
export APP_URL

# Platform variable generators (e.g. Railway's secret()) may produce base64
# of 32 bytes without Laravel's prefix.
if [ -n "${APP_KEY:-}" ] && [ "${APP_KEY#base64:}" = "${APP_KEY}" ] && [ "${#APP_KEY}" -eq 44 ]; then
    export APP_KEY="base64:${APP_KEY}"
fi

sed "s/__PORT__/${PORT}/g" /etc/nginx/nginx.conf.template > /etc/nginx/nginx.conf

# Boot-time migrations with a bounded wait for the database to accept
# connections. The seeder is idempotent, so this is safe on every restart.
attempt=1
until php artisan migrate --force --seed --no-interaction; do
    if [ "${attempt}" -ge 30 ]; then
        echo "Database migrations failed after ${attempt} attempts; exiting." >&2
        exit 1
    fi

    echo "Waiting for the database (attempt ${attempt})..." >&2
    attempt=$((attempt + 1))
    sleep 2
done

exec supervisord -c /etc/supervisord.conf
