#!/bin/sh

set -e

# Migrations run before this, as their own step (`composer run migrate`; cdp-migrate in
# infra/docker/docker-compose.yml), so the queue workers and the scheduler never start against an old schema.
exec php artisan octane:frankenphp --host=0.0.0.0 --workers=auto --max-requests=500
