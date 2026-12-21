# Build context: the repo root: docker build -f apps/cdp/Dockerfile .
# Builds the Customer Data Platform and only the workspace packages it depends on.

FROM dunglas/frankenphp AS base

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN install-php-extensions pcntl zip pdo_pgsql

# Uploads: Import Members takes files up to 20 MB, banner images up to 5 MB; PHP's defaults (2M, 8M) would refuse them.
RUN printf 'upload_max_filesize = 25M\npost_max_size = 30M\n' > "$PHP_INI_DIR/conf.d/uploads.ini"

ENV OCTANE_SERVER=frankenphp

# --- build: PHP + Node + pnpm ---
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
COPY apps/cdp/composer.json apps/cdp/composer.lock apps/cdp/
RUN cd apps/cdp \
    && composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY packages packages
COPY apps/cdp apps/cdp

RUN pnpm install --offline --frozen-lockfile --filter "@genie/cdp..." \
    && cd apps/cdp \
    && composer install --no-dev --optimize-autoloader --no-interaction \
    && pnpm run build \
    && rm -rf node_modules

# --- runtime: PHP only ---
FROM base AS runtime

WORKDIR /app

COPY --from=build /repo/apps/cdp /app

# The last line is what `php artisan storage:link` makes: the public disk served at /storage, for banner and pop-up
# images (kept in a volume on staging).
RUN mkdir -p storage/app/public \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache \
    && ln -sfn ../storage/app/public public/storage

# --- demo-build: the CDP's Composer packages again, with its dev ones (the Tenant generator's core, Faker,
# symfony/yaml: DemoTenantSeeder needs them), and the generator's CLI with its own vendor/. Composer only: the build
# stage's frontend build is kept. Its post-autoload-dump (package:discover) rewrites bootstrap/cache for the dev set.
FROM build AS demo-build

COPY tools/tenant-generator tools/tenant-generator
COPY demo-tenants.yaml ./

RUN cd apps/cdp \
    && composer install --optimize-autoloader --no-interaction \
    && cd ../../tools/tenant-generator \
    && composer install --no-dev --optimize-autoloader --no-interaction

# --- demo: the Demo container (infra/docker/docker-compose.yml, profile `demo`;
# docs/plans/tenant-generator/staging.md). The live CDP's runtime stage with the dev vendor/, the generator's CLI and
# demo-tenants.yaml laid out as in the repo, so Registry::find(base_path()) finds /app/demo-tenants.yaml and each
# Demo's files are /app/.demo-tenants/<name> (a volume). The application code is the runtime stage's, so the seeder is
# the one the live CDP runs. Never the live image: the `cdp` service builds `target: runtime`.
FROM runtime AS demo

COPY --from=demo-build /repo/apps/cdp/vendor /app/vendor
COPY --from=demo-build --chown=www-data:www-data \
    /repo/apps/cdp/bootstrap/cache/packages.php /repo/apps/cdp/bootstrap/cache/services.php /app/bootstrap/cache/
COPY --from=demo-build /repo/tools/tenant-generator /app/tools/tenant-generator
COPY --from=demo-build /repo/demo-tenants.yaml /app/demo-tenants.yaml

RUN mkdir -p /app/.demo-tenants

# --- live: the default target, the live CDP (the runtime stage, unchanged). Last in the file, so a build with no
# --target never produces the Demo image.
FROM runtime AS live
