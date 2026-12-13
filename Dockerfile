# Stage 1: Install PHP production dependencies using PHP 8.4 + Composer 2
FROM dunglas/frankenphp:1-php8.4-bookworm AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-scripts \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader

# Stage 2: Build Vite + Tailwind v4 frontend bundle
FROM node:22-bookworm-slim AS assets

WORKDIR /app
COPY package.json package-lock.json vite.config.js ./
COPY resources ./resources
COPY public ./public
COPY --from=vendor /app/vendor/laravel/framework/src/Illuminate/Pagination/resources/views ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views

RUN npm ci --ignore-scripts && npm run build

# Stage 3: Final Hugging Face Spaces runtime (PHP 8.4 FrankenPHP + Python SymPy)
FROM dunglas/frankenphp:1-php8.4-bookworm

RUN install-php-extensions pdo_sqlite pdo_mysql

RUN apt-get update && apt-get install -y --no-install-recommends \
        python3 \
        python3-venv \
        supervisor \
        ca-certificates \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

COPY sympy-service/requirements.txt /tmp/sympy-requirements.txt
RUN python3 -m venv /opt/sympy-venv \
    && /opt/sympy-venv/bin/pip install --no-cache-dir -r /tmp/sympy-requirements.txt \
    && rm -f /tmp/sympy-requirements.txt

# Hugging Face Spaces runs Docker containers as non-root UID 1000
RUN groupadd -g 1000 user \
    && useradd -u 1000 -g 1000 -m -s /bin/bash user

COPY --chown=user:user . .
COPY --from=vendor --chown=user:user /app/vendor ./vendor
COPY --from=assets --chown=user:user /app/public/build ./public/build

RUN sed -i 's/\r$//' /app/docker/entrypoint.sh \
    && chmod +x /app/docker/entrypoint.sh \
    && mkdir -p /tmp/caddy-data /tmp/caddy-config \
        /app/storage/framework/cache/data \
        /app/storage/framework/sessions \
        /app/storage/framework/views \
        /app/storage/logs \
        /app/bootstrap/cache \
        /app/database \
    && php artisan package:discover --ansi \
    && chown -R user:user /app /tmp/caddy-data /tmp/caddy-config /opt/sympy-venv

USER user

ENV HOME=/home/user \
    XDG_DATA_HOME=/tmp/caddy-data \
    XDG_CONFIG_HOME=/tmp/caddy-config \
    APP_NAME=Clarvo \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/app/database/database.sqlite \
    SESSION_DRIVER=database \
    CACHE_STORE=database \
    QUEUE_CONNECTION=database \
    SYMPY_API_URL=http://127.0.0.1:8001 \
    TRUST_PROXIES=* \
    FORCE_HTTPS=true \
    SESSION_SECURE_COOKIE=true \
    SESSION_SAME_SITE=lax \
    SESSION_PARTITIONED_COOKIE=false \
    CLARVO_SEED_DEMO=false

EXPOSE 7860

ENTRYPOINT ["/app/docker/entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-n", "-c", "/app/docker/supervisord.conf"]
