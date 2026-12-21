-- The logins on the Dashboard's Postgres (`postgres` on staging, `genie-postgres` in dev): the warehouses
-- (genie_analytics, the Dashboard's; genie_cdp_warehouse, the CDP's), the Dashboard's own database and the POS's
-- (genie_pos). A login belongs to the server; what it may do in each database is in ../grants/. Safe to re-run, in one
-- transaction, as a superuser:
--
--     psql -1 -v ON_ERROR_STOP=1 -d postgres -v dashboard_owner_password=... -f infra/postgres/roles/genie-postgres.sql
--
-- A login is created, or its password set, only when its password is passed (-v <login>_password=...). Without one, the
-- login is left as it is, apart from the attributes and settings below, so the script can run with no secret at all.
-- On staging, dashboard-db-init runs it on every `up`, with the passwords in infra/docker/.env.
--
-- | Login                  | Used by                                                                                |
-- |------------------------|----------------------------------------------------------------------------------------|
-- | `dashboard_owner`      | `dashboard-migrate`: owns the Dashboard's schema and everything in it                  |
-- | `dashboard_app`        | the Dashboard's web and workers, for its own database: reads and writes rows only      |
-- | `dashboard_raw_loader` | dlt, the Dashboard's loads: owns genie_analytics' `raw_*` schemas                      |
-- | `dashboard_transform`  | dbt and the runner, for genie_analytics: owns `staging`, `core`, `marts`, `pipeline`   |
-- | `dashboard_reader`     | the Dashboard, in each warehouse (`warehouse_<name>`): reads `core` and `marts`, and   |
-- |                        | queues a Sync in `pipeline.runs`, its one write                                        |
-- | `cdp_raw_loader`       | dlt, the CDP's load: owns genie_cdp_warehouse's `raw_cdp`                              |
-- | `cdp_transform`        | dbt and the runner, for genie_cdp_warehouse: owns `staging`, `cdp` and `pipeline`      |
-- | `cdp_reader`           | the CDP, for its warehouse (genie_cdp_warehouse): reads schema `cdp`, and queues its   |
-- |                        | build in `pipeline.runs` (Sync Now), its one write                                     |
-- | `pos_owner`            | the POS's migrations: owns genie_pos's schema `pos` and everything in it               |
-- | `pos_app`              | the POS backend's web and workers, for genie_pos: reads and writes rows only           |
--
-- What each warehouse login may do is in ../grants/warehouse.sql. The data pipeline's runner has no login of its own:
-- it signs in to each warehouse as that warehouse's transform, whose run queue (schema `pipeline`) it keeps.

\if :{?dashboard_owner_password}
select 'create role dashboard_owner login' where not exists (select from pg_roles where rolname = 'dashboard_owner')
\gexec
select format('alter role dashboard_owner password %L', :'dashboard_owner_password')
\gexec
\endif

\if :{?dashboard_app_password}
select 'create role dashboard_app login' where not exists (select from pg_roles where rolname = 'dashboard_app')
\gexec
select format('alter role dashboard_app password %L', :'dashboard_app_password')
\gexec
\endif

\if :{?dashboard_raw_loader_password}
select 'create role dashboard_raw_loader login' where not exists (select from pg_roles where rolname = 'dashboard_raw_loader')
\gexec
select format('alter role dashboard_raw_loader password %L', :'dashboard_raw_loader_password')
\gexec
\endif

\if :{?dashboard_transform_password}
select 'create role dashboard_transform login' where not exists (select from pg_roles where rolname = 'dashboard_transform')
\gexec
select format('alter role dashboard_transform password %L', :'dashboard_transform_password')
\gexec
\endif

\if :{?dashboard_reader_password}
select 'create role dashboard_reader login' where not exists (select from pg_roles where rolname = 'dashboard_reader')
\gexec
select format('alter role dashboard_reader password %L', :'dashboard_reader_password')
\gexec
\endif

\if :{?cdp_raw_loader_password}
select 'create role cdp_raw_loader login' where not exists (select from pg_roles where rolname = 'cdp_raw_loader')
\gexec
select format('alter role cdp_raw_loader password %L', :'cdp_raw_loader_password')
\gexec
\endif

\if :{?cdp_transform_password}
select 'create role cdp_transform login' where not exists (select from pg_roles where rolname = 'cdp_transform')
\gexec
select format('alter role cdp_transform password %L', :'cdp_transform_password')
\gexec
\endif

\if :{?cdp_reader_password}
select 'create role cdp_reader login' where not exists (select from pg_roles where rolname = 'cdp_reader')
\gexec
select format('alter role cdp_reader password %L', :'cdp_reader_password')
\gexec
\endif

\if :{?pos_owner_password}
select 'create role pos_owner login' where not exists (select from pg_roles where rolname = 'pos_owner')
\gexec
select format('alter role pos_owner password %L', :'pos_owner_password')
\gexec
\endif

\if :{?pos_app_password}
select 'create role pos_app login' where not exists (select from pg_roles where rolname = 'pos_app')
\gexec
select format('alter role pos_app password %L', :'pos_app_password')
\gexec
\endif

-- The pipeline's own logins, from when its runs were in a database of their own (genie_pipeline), go. Whatever either
-- holds in this database goes with it; anything it holds in another database stops the drop, naming that database:
-- drop genie_pipeline first (bin/setup does).
select format('reassign owned by %I to %I', rolname, current_user)
from pg_roles
where rolname in ('pipeline_runner', 'pipeline_requester')
order by rolname
\gexec
select format('drop owned by %I', rolname)
from pg_roles
where rolname in ('pipeline_runner', 'pipeline_requester')
order by rolname
\gexec
select format('drop role %I', rolname)
from pg_roles
where rolname in ('pipeline_runner', 'pipeline_requester')
order by rolname
\gexec

-- None of them is anything more than a login.
select format('alter role %I login nosuperuser nocreatedb nocreaterole noreplication nobypassrls', rolname)
from pg_roles
where rolname in (
    'dashboard_owner', 'dashboard_app', 'dashboard_raw_loader', 'dashboard_transform', 'dashboard_reader',
    'cdp_raw_loader', 'cdp_transform', 'cdp_reader', 'pos_owner', 'pos_app'
)
\gexec

-- Every transaction a reader starts on a warehouse is read-only, whatever it is granted: the Dashboard and the CDP
-- open a read-write one only for their reader's one write, queueing a run (TenantSync, WarehouseSync).
select format('alter role %I set default_transaction_read_only = on', rolname)
from pg_roles
where rolname in ('dashboard_reader', 'cdp_reader')
\gexec

-- Every statement the CDP runs on its warehouse stops after 5 seconds. The CDP sets this and read-only on its
-- connection too (WarehouseDatabase), whatever the login.
select 'alter role cdp_reader set statement_timeout = ''5s'''
where exists (select from pg_roles where rolname = 'cdp_reader')
\gexec
