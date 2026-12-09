#!/usr/bin/env bash
set -euo pipefail

cd /app

mkdir -p /tmp/caddy-data /tmp/caddy-config \
    /app/storage/framework/cache/data \
    /app/storage/framework/sessions \
    /app/storage/framework/views \
    /app/storage/logs \
    /app/bootstrap/cache \
    /app/database

if [ -z "${APP_URL:-}" ]; then
    if [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
        export APP_URL="${RENDER_EXTERNAL_URL}"
    elif [ -n "${SPACE_HOST:-}" ]; then
        export APP_URL="https://${SPACE_HOST}"
    fi
fi

if [ -n "${SPACE_HOST:-}" ] && [ "${SESSION_SAME_SITE:-lax}" = "lax" ]; then
    export SESSION_SAME_SITE=none
    export SESSION_PARTITIONED_COOKIE=true
fi

if [ -z "${APP_KEY:-}" ]; then
    export APP_KEY
    APP_KEY="$(php -r 'echo "base64:" . base64_encode(random_bytes(32));')"
    echo "[clarvo] Generated runtime APP_KEY."
fi

if [ -z "${SYMPY_API_SECRET:-}" ]; then
    export SYMPY_API_SECRET
    SYMPY_API_SECRET="$(php -r 'echo bin2hex(random_bytes(24));')"
    echo "[clarvo] Generated runtime SYMPY_API_SECRET."
fi

if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    DB_FILE="${DB_DATABASE:-/app/database/database.sqlite}"
    mkdir -p "$(dirname "$DB_FILE")"
    touch "$DB_FILE"
fi

php artisan config:clear --ansi || true
php artisan view:clear --ansi || true

# Retry database migrations briefly on cold container start
attempt=1
until php artisan migrate --force --ansi; do
    if [ "$attempt" -ge 5 ]; then
        echo "[clarvo] Database migration failed after 5 attempts." >&2
        exit 1
    fi
    attempt=$((attempt + 1))
    sleep 2
done

php artisan db:seed --class=QuadraticCurriculumSeeder --force --ansi

if [ "${CLARVO_SEED_DEMO:-false}" = "true" ]; then
    php artisan db:seed --class=ClassDemoSeeder --force --ansi
fi

php artisan view:cache --ansi

exec "$@"
