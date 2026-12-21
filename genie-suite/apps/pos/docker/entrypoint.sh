#!/bin/sh

set -e

# Migrations run before this, as their own step (`composer run migrate`; pos-migrate in
# infra/docker/docker-compose.yml), so the web process and the worker never start against an old schema.
exec php artisan octane:frankenphp --host=0.0.0.0 --workers=2 --max-requests=500
