#!/bin/sh -x

set -ex # -e exits on error, -x prints commands

# Generate a key if we do not have one
# if ! grep -q "^APP_KEY=" ".env" || [ -z "$(grep "^APP_KEY=" ".env" | cut -d '=' -f2)" ]; then
#     php artisan key:generate
# fi

# Migrations run before this, as the schema's owner, in the dashboard-migrate service (infra/docker/docker-compose.yml):
# this process signs in as dashboard_app, which can't change the schema.

# Start Octane
php artisan octane:frankenphp --host=0.0.0.0 --workers=auto --max-requests=500
