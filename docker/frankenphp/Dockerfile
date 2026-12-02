# syntax=docker/dockerfile:1
# Build context: корінь репозиторію.

# ---------- base: PHP-рантайм, спільний для dev і prod ----------
FROM dunglas/frankenphp:1-php8.4 AS base

ARG UID=1000
ARG GID=1000

# pcntl — щоб worker і socket коректно завершувались за SIGTERM
RUN install-php-extensions pdo_pgsql intl opcache zip pcntl

# Слухаємо 8080, тому бінарнику не потрібна cap_net_bind_service
# (з cap_drop/no-new-privileges файлова capability не дала б йому запуститись).
RUN setcap -r /usr/local/bin/frankenphp \
    && groupadd --gid "${GID}" app \
    && useradd --uid "${UID}" --gid "${GID}" --create-home app \
    && mkdir -p /app/back/var /app/back/config/jwt /data /config \
    && chown -R app:app /app /data /config

COPY docker/frankenphp/php/app.ini "${PHP_INI_DIR}/conf.d/zz-app.ini"

WORKDIR /app/back
EXPOSE 8080

# ---------- dev: код монтується з хоста ----------
FROM base AS dev

RUN cp "${PHP_INI_DIR}/php.ini-development" "${PHP_INI_DIR}/php.ini"
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/frankenphp/Caddyfile.dev /etc/frankenphp/Caddyfile

ENV APP_ENV=dev
USER app
HEALTHCHECK --interval=10s --timeout=5s --start-period=10s --retries=5 \
    CMD curl -fsS http://localhost:8080/healthz || exit 1

# ---------- back-build: залежності та прогрітий кеш Symfony ----------
FROM base AS back-build

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
USER app
ENV APP_ENV=prod APP_DEBUG=0

COPY --chown=app:app back/composer.json back/composer.lock back/symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress --prefer-dist

COPY --chown=app:app back/ ./
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && composer dump-env prod \
    && php bin/console assets:install public \
    && php bin/console cache:clear \
    && mkdir -p var/share

# ---------- front-build: статика Vue ----------
FROM node:24-slim AS front-build

WORKDIR /app/front
COPY front/package.json front/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY front/ ./
RUN npm run build

# ---------- prod: самодостатній образ ----------
FROM base AS prod

RUN cp "${PHP_INI_DIR}/php.ini-production" "${PHP_INI_DIR}/php.ini"
COPY docker/frankenphp/php/prod.ini "${PHP_INI_DIR}/conf.d/zz-prod.ini"
COPY docker/frankenphp/Caddyfile.prod /etc/frankenphp/Caddyfile
COPY --from=back-build --chown=app:app /app/back /app/back
COPY --from=front-build /app/front/dist /app/front/dist

ENV APP_ENV=prod APP_DEBUG=0
USER app
HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
    CMD curl -fsS -o /dev/null http://localhost:8080/api || exit 1
