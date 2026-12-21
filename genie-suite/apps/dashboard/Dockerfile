# Build context: the repo root (see infra/docker/docker-compose.yml).
# The Dashboard (the web server, its workers and its scheduler), built with only the workspace packages it depends on.
# Its Syncs run in the data pipeline's runner, an image of its own (data-pipeline/Dockerfile). It carries the Tenants'
# files (data-pipeline/tenants/), which place each Tenant in its warehouse, so a change of placement is a deploy.

FROM dunglas/frankenphp AS base

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN install-php-extensions pcntl zip pdo_pgsql

ENV OCTANE_SERVER=frankenphp

# --- build: PHP + Node + pnpm (the Wayfinder Vite plugin runs php artisan) ---
FROM base AS build

RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates curl unzip \
    && curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* \
    && corepack enable

# Copy path-repository packages (genie/auth, genie/export, genie/period) into vendor instead of symlinking, so the runtime stage has them.
ENV COREPACK_ENABLE_DOWNLOAD_PROMPT=0 \
    COMPOSER_MIRROR_PATH_REPOS=1

WORKDIR /repo

COPY package.json pnpm-lock.yaml pnpm-workspace.yaml ./
RUN pnpm fetch

COPY packages/genie-auth packages/genie-auth
COPY packages/genie-export packages/genie-export
COPY packages/genie-period packages/genie-period
COPY apps/dashboard/composer.json apps/dashboard/composer.lock apps/dashboard/
RUN cd apps/dashboard \
    && composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY packages packages
COPY apps/dashboard apps/dashboard

RUN pnpm install --offline --frozen-lockfile --filter "@genie/dashboard..." \
    && cd apps/dashboard \
    && composer install --no-dev --optimize-autoloader --no-interaction \
    && pnpm run build \
    && rm -rf node_modules

# --- runtime: PHP alone, for every Dashboard container. The last stage, so the default target. ---
FROM base AS runtime

WORKDIR /app

COPY --from=build /repo/apps/dashboard /app
COPY data-pipeline/tenants /data-pipeline/tenants
ENV TENANT_FILES_PATH=/data-pipeline/tenants

RUN chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache
