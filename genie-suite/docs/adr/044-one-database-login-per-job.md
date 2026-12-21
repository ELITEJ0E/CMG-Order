# ADR-044: One database login per job, split by product

**Status:** Accepted. The user decided the rule on 2026-11-27 (`docs/plans/data-pipeline/README.md`, "Decided"); built in that plan's steps 2 to 7; point 5 revised in step 9 (no pipeline logins).

**Date:** 2026-11-27

**Supersedes:** [`docs/plans/staging/db-roles-handoff.md`](../plans/staging/db-roles-handoff.md), the handoff that proposed one non-superuser role per app on the CDP's Postgres.

## Context

Until this decision every app, Keycloak, dlt and dbt signed in to each Postgres as its superuser, a copy of the dev setup. A SQL injection in the CDP, or a bad migration, could reach Keycloak's users and client secrets. dlt, dbt, the Dashboard and the AI gateway shared one warehouse account, so any of them could rewrite what the others built.

The handoff proposed one role per app on the CDP's Postgres. The data pipeline's plan went further at the same time: a dbt project per product, the CDP's own warehouse, a runner with its own database, and pooled warehouses holding many Tenants (ADR-002). Each of those needs to know who may do what.

## Decision

1. **One login per job, split by product, never per Tenant.** A login is what one process needs to do one job: migrate, serve, load, build, read. The Dashboard and the CDP never share one, so a CDP-only install has no Dashboard login, and neither product's job can reach the other's data. No login is a Tenant's: a pool keeps many Tenants in the same tables, keyed by `tenant_id`, so a Tenant's login would grant nothing a pool can enforce short of row-level security on every table, and the logins would grow with the Tenants. A Tenant that needs its data apart gets a silo (ADR-002), not a login.
2. **Each app's own database has an owner and a runtime login.** The owner (`dashboard_owner`, `cdp_owner`, `portal_owner`) owns the app's schema and everything in it, and only the one-shot migration container signs in as it (`dashboard-migrate`, `cdp-migrate`). The runtime login (`dashboard_app`, `cdp_app`, `portal_app`) reads and writes rows, by the owner's default privileges, and can't create, alter or drop anything, so the code that serves requests can't change the schema. Only these two, and a superuser, may connect.
3. **Each product's warehouse has a loader, a transform and readers.**

   | Warehouse | Loader (dlt) | Transform (dbt) | Readers |
   |---|---|---|---|
   | The Dashboard's (`pool_1`) | `dashboard_raw_loader`: owns every `raw_*` schema and dlt's state in it | `dashboard_transform`: owns `staging`, `core`, `marts` and the run queue `pipeline`; reads raw | `dashboard_reader` (the Dashboard): read-only, but for queueing a Sync (point 5); `ai_gateway_reader` (until ADR-042 retires the gateway): read-only |
   | The CDP's (`cdp_warehouse`) | `cdp_raw_loader`: owns `raw_cdp` | `cdp_transform`: owns `staging`, `cdp` and the run queue `pipeline`; reads `raw_cdp` | `cdp_reader` (the CDP): schema `cdp`, read-only but for queueing its build (point 5), 5-second statement timeout |

   The loader can't write what dbt builds, and the transform can't write raw. Readers are read-only on the login itself (`default_transaction_read_only`). A login of one product can't connect to the other product's warehouse. Every Dashboard warehouse (a pool or a silo) has the same logins: a new one runs the same script.
4. **Keycloak has its own login,** `keycloak`, which owns its database and migrates it itself. Neither CDP login can connect to it.
5. **No pipeline logins.** Each warehouse holds its own run queue, schema `pipeline`, which its transform owns; the runner signs in to each warehouse as that transform, with its dbt target, and is the only one that changes a run. The Dashboard queues a Sync as `dashboard_reader`, over its warehouse connection: it may read `pipeline.runs` and insert a request naming only the product, kind, Tenant and who asked, in a read-write transaction it opens for that one insert, whose statements stop after 5 seconds. The CDP queues its build the same way in its warehouse, as `cdp_reader` (the top bar's Sync Now, 2026-12-07). No other reader sees `pipeline`. Why no login of its own (step 9 dropped `pipeline_runner` and `pipeline_requester`, with `genie_pipeline`): the runner's container already holds the transforms' passwords and the Dashboard's holds the reader's, so a separate login guards nothing a breach doesn't bypass; the reader's write is five columns of one table; only the runner, as the transform, changes a run. `cdp_source_reader` (it was `cdp_loader`) reads the CDP's tables for the CDP's load, column by column.
6. **The superusers stay,** for these scripts, backups and Adminer. No app signs in as one.
7. **The scripts are organised by server and by kind of database** (`infra/postgres/`). A login belongs to its server, with one password there whatever databases it uses, so the logins are a script per server (`roles/genie-postgres.sql`, `roles/cdp-postgres.sql`). What a login may do depends on the kind of database, so the grants are a script per kind (`grants/app.sql`, `grants/warehouse.sql -v product=…`, and `grants/cdp.sql` and `grants/cdp-customer.sql` for `cdp_source_reader`). Each is idempotent, and staging re-runs every one on every deploy, each in one transaction (`psql -1`), so one that fails changes nothing (`dashboard-db-init` and `cdp-db-init` before the migrations; the deploy job runs the column grants after them).
8. **Re-run, not run once,** because grants drift:
   - Column grants don't cover a column a migration adds. `cdp_source_reader`'s are revoked and granted again from the list after every migration, so a column added to the list is readable as soon as it exists, and one taken off loses its grant.
   - A table made by another login (a superuser before this decision, or a dev checkout that still signs in as one) moves to its schema's owner at the next run.
   - Passwords come from the host's env file, so a changed one takes effect at the next deploy.
9. **A reader's grant on a built table lives in dbt's `grants:` config, not in a script.** dbt grants it at each build and revokes any grant its config lacks, so a grant made by hand lasts only until the next build. The scripts grant only what dbt can't: a reader's `usage` on its schemas, once (models granting it in parallel collide), and the transform's reads of raw, by the loader's default privileges, since dlt makes a raw table at any load and nothing else would grant on it.
10. **The raw indexes are made by the loader,** right after each load, as the owner of the tables (`ingestion/raw_indexes.py`). The speed models read raw by indexes dlt doesn't make, and only a table's owner may index it.

## Considered options

| Option | Why not |
|---|---|
| A login per Tenant | Pools share tables across Tenants, so it would need row-level security on every table to mean anything, and a login per Tenant per job. Silos are the isolation a Tenant can buy (ADR-002). |
| One login per app across all its databases | The pipeline's loads, its builds and the Dashboard's reads would share rights, so a bug in one could rewrite another's tables. |
| One role per app on the CDP's Postgres only (the handoff) | It left the warehouse, Keycloak's separation from the Dashboard's server, and the pipeline's jobs on a superuser. |
| A login of its own for the runner and for the Dashboard's requests (`pipeline_runner`, `pipeline_requester`; built in step 5, dropped in step 9) | Each container already holds the passwords of the logins it would stand beside, so the split guarded nothing a breach doesn't bypass, and it cost a database, two secrets and a script. |
| Grant once by hand, or in a migration | Column grants miss new columns, a superuser's tables keep the wrong owner, and nothing notices a grant gone missing. |
| Readers' grants in the scripts | dbt revokes any grant its `grants:` config lacks at the next build. |
| The transform indexes raw through a `SECURITY DEFINER` function the loader owns (built in step 4, removed in step 6) | The function hands the transform the loader's rights for whatever it is passed, so it had to parse and limit an SQL expression: a hole in the split that needed its own guard. The loader making its own indexes needs neither, and they exist before the first transform after a load. |

## Consequences

- **ADR-022 is enforced twice.** The `cdp` dlt source lists every column it reads, and a test fails if a personal column is listed. Separately, `cdp_source_reader` can select those columns only, and a column the CDP adds later is unreadable until it is listed and granted. A mistake in the list alone still loads nothing personal. The CDP's warehouse is also its own database, which no Dashboard login can open.
- Staging's deploy can't skip the grants: `dashboard-db-init` and `cdp-db-init` run before the migrations on every `up`, and `cdp-source-grants` after the CDP's migrations, before the runner starts (`infra/staging/README.md`, "Deploy").
- A new warehouse is a database, `warehouse.sql` on it, and its name in each tool's settings (`data-pipeline/README.md`, "Warehouses and placement"). It needs no new login.
- Every password is a key in `infra/docker/.env`. A missing one stops the deploy at `docker compose config --quiet`.
- Staging's old warehouse login (`ADB_USERNAME`) still exists, owning nothing; dropping it is a follow-up.
- The tests and the dev stack's tests still sign in as the dev superuser.
