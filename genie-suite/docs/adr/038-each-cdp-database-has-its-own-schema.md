# ADR-038: Each of the CDP's databases keeps its tables in a schema of its own

**Status:** Accepted. The user asked for the CDP's databases to stop using schema `public` and chose to do only this, ahead of one role per app, on 2026-11-03.

**Date:** 2026-11-03

## Context

Both of the CDP's databases (ADR-025) kept every table, sequence and trigger function in `public`, the schema every Postgres database starts with. Nothing named the schema: the connections' `search_path` was `public`, and the data pipeline read `public` by default. The staging handoff on database roles (`docs/plans/staging/db-roles-handoff.md`) proposes one non-superuser role per app; a schema of the app's own is the place such a role would own.

## Decision

1. **`genie_cdp` keeps its tables in schema `cdp_app`, and `genie_cdp_customer` in `cdp_customer`.** Neither database has a `public` schema. Each connection's `search_path` in `apps/cdp/config/database.php` names its schema, and each database's own default `search_path` names it too, so psql and the data pipeline's role find the tables without qualifying them.
2. **Not `cdp`.** The warehouse already has schema `cdp` for the CDP's marts, read by `cdp_reader` (slice 8a). Two schemas named `cdp` on two servers, one connection each in the same config file, would mean two different things.
3. **The app prepares its own schemas:** `php artisan schemas:prepare [--database=…]` runs before each connection's migrations in `composer run migrate`, so dev (`bin/setup`), the test databases and staging (`cdp-migrate`) all go through it. Laravel needs the schema before it can create its `migrations` table.
4. **A database migrated into `public` moves by renaming the schema** (`alter schema public rename to …`), in one transaction. Postgres refers to tables, sequences, functions, triggers, the `pg_trgm` extension and grants by id, so all of them move at once, and `cdp_loader`'s column grants keep working. *(Revised 2026-11-27: the role is `cdp_source_reader` now, [ADR-044](044-one-database-login-per-job.md).)* A database with objects in both `public` and its schema is refused rather than merged.

## Considered options

| Option | Why not |
|---|---|
| Keep `public` | The ask; and the per-app roles need a schema the app owns |
| `cdp` and `customer` | `cdp` already names the warehouse's schema of the CDP's marts; `customer` says less on its own than `cdp_customer` |
| A SQL file run by `bin/setup` and staging's `cdp-db-init` | Misses the test databases each parallel worker creates, and keeps the schema names in a third place |
| Move each table with `alter table … set schema` | Many statements where one rename does it, and functions, types and the extension need their own |

## Consequences

- The schema names are in two places that must agree: `apps/cdp/config/database.php` and `SCHEMAS` in `data-pipeline/cdp/source.py`. The loader-role scripts (`data-pipeline/cdp/sql/`) set the same `search_path`, and `tests/test_cdp_source.py` checks them against `SCHEMAS`. *(Revised 2026-11-27: those scripts are now `infra/postgres/grants/cdp.sql` and `cdp-customer.sql`, for `cdp_source_reader`; the test checks them.)*
- The first deploy after this moves the tables while the CDP's old containers still look in `public`: stop them first (`infra/staging/README.md`).
- The superuser still signs in everywhere. One role per app, owning these schemas, is the next step, not part of this one.
- Keycloak's database and the Dashboard's are unchanged.
