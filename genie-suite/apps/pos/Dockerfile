# Build context: the repo root: docker build -f apps/pos/Dockerfile .
# Builds the POS backend and only the workspace packages it depends on.

FROM dunglas/frankenphp AS base

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN install-php-extensions pcntl zip pdo_pgsql

ENV OCTANE_SERVER=frankenphp

# --- build: PHP + Composer ---
FROM base AS build

# Copy the path-repository package (genie/auth) into vendor instead of symlinking, so the runtime stage has it.
ENV COMPOSER_MIRROR_PATH_REPOS=1

WORKDIR /repo

COPY packages/genie-auth packages/genie-auth
COPY apps/pos/composer.json apps/pos/composer.lock apps/pos/
RUN cd apps/pos \
    && composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY apps/pos apps/pos

RUN cd apps/pos \
    && composer install --no-dev --optimize-autoloader --no-interaction

# --- runtime: PHP only; the last stage, so a build with no target is the live image ---
FROM base AS runtime

WORKDIR /app

COPY --from=build /repo/apps/pos /app

RUN mkdir -p storage/app/catalog-images \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache
