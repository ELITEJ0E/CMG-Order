-- A warehouse: a database where a product's loads land (dlt) and its dbt project builds. Safe to re-run, in one
-- transaction, as a superuser; on staging, dashboard-db-init runs it on every `up`:
--
--     psql -1 -v ON_ERROR_STOP=1 -d <database> -v product=<product> -f infra/postgres/grants/warehouse.sql
--
-- | Database            | product     | Loader (dlt)           | Transform (dbt, runner) | Readers            |
-- |---------------------|-------------|------------------------|-------------------------|--------------------|
-- | genie_analytics     | `dashboard` | `dashboard_raw_loader` | `dashboard_transform`   | `dashboard_reader` |
-- | genie_cdp_warehouse | `cdp`       | `cdp_raw_loader`       | `cdp_transform`         | `cdp_reader`       |
--
-- The loader owns every `raw_*` schema (dlt's datasets, with the state dlt keeps in each) and everything in them. The
-- transform owns the schemas its product's dbt project builds, and everything in them, and reads the loader's tables.
-- It also owns schema `pipeline`, the warehouse's run queue, which the data pipeline's runner makes and migrates as the
-- transform (data-pipeline/runner/migrations/) and dbt never touches. One reader queues runs there, the requester:
-- dashboard_reader a Tenant's Sync, cdp_reader the CDP's build (its Sync Now). It reads `pipeline.runs` and inserts into
-- it only what to run and who asked, its one write; no other reader sees the schema.
-- Both may create schemas: dlt makes a dataset when it finds none, and then starts its state afresh rather than resume
-- one kept for another database. Neither can write the other's schemas. Only these logins may connect, bar a superuser
-- and an app whose own database this also is (app.sql grants its logins; on staging the Dashboard's database may be its
-- warehouse).
--
-- Every read grant lives where a rebuild keeps it:
-- - The transform reads the loader's tables by the loader's default privileges, set here: dlt makes those tables, and
--   nothing else would grant on a new one.
-- - A reader reads a relation by dbt's `grants:` config (data-pipeline/dbt/<product>/dbt_project.yml): dbt grants it at
--   each build and revokes any grant its config lacks, so a grant made by hand lasts only until the next build. Here a
--   reader gets `usage` on its schemas only, once: models granting it in parallel collide ("tuple concurrently
--   updated").
--
-- The logins are in ../roles/genie-postgres.sql.

\if :{?product}
\else
do $$ begin raise exception 'warehouse.sql needs -v product=dashboard or -v product=cdp'; end $$;
\endif

-- Names below are written out in full (regclass and the like print the schema only when it is off the search path).
set search_path = pg_catalog;
set client_min_messages = warning;

-- The product's logins, the schemas its dbt project builds, and those its readers read.
select
    :'product' || '_raw_loader' as loader,
    :'product' || '_transform' as transform,
    case :'product'
        when 'dashboard' then '{staging,core,marts,dbt_test__audit,pipeline}'
        when 'cdp' then '{staging,cdp,dbt_test__audit,pipeline}'
    end as built_schemas,
    case :'product' when 'dashboard' then '{core,marts}' when 'cdp' then '{cdp}' end as read_schemas,
    case :'product' when 'dashboard' then '{dashboard_reader}' when 'cdp' then '{cdp_reader}' end
        as readers,
    -- The reader that queues runs.
    case :'product' when 'dashboard' then 'dashboard_reader' when 'cdp' then 'cdp_reader' end as requester
\gset
\if :{?readers}
\else
do $$ begin raise exception 'warehouse.sql: product is dashboard or cdp'; end $$;
\endif

-- The database: closed to every login but these.
select format('revoke all on database %I from public', current_database())
\gexec
select format('grant connect, temporary, create on database %I to %I, %I', current_database(), :'loader', :'transform')
\gexec
select format('grant connect on database %I to %I', current_database(), reader)
from unnest(:'readers'::text[]) as reader
\gexec
select format('revoke create, temporary on database %I from %I', current_database(), reader)
from unnest(:'readers'::text[]) as reader
\gexec

-- The schemas readers read, made here so that their `usage` is granted before dbt first builds in them, and the run
-- queue's, so that the requester's is granted before the runner first migrates it.
select format('create schema if not exists %I authorization %I', name, :'transform')
from unnest(:'read_schemas'::text[] || '{pipeline}') as name
\gexec

-- Which login owns each schema: the loader each `raw_*`, the transform each its dbt project builds. Any other schema
-- (the app's, in a warehouse that is also an app's database) is left as it is.
create temporary table owners on commit drop as
select n.oid, n.nspname, case when n.nspname ~ '^raw_' then :'loader' else :'transform' end as owner
from pg_namespace n
where n.nspname ~ '^raw_' or n.nspname = any (:'built_schemas'::text[]);

select format('alter schema %I owner to %I', o.nspname, o.owner)
from owners o
join pg_namespace n on n.oid = o.oid
where n.nspowner <> o.owner::regrole
order by o.nspname
\gexec
select format('revoke all on schema %I from public', nspname)
from owners
order by nspname
\gexec

-- Everything in those schemas that another login made moves to its schema's owner: a superuser loaded and built it all
-- before these logins, and a dev checkout that still signs in as one keeps doing so. Not by `reassign owned`, which the
-- bootstrap superuser refuses. An extension's objects stay the extension's, and a sequence that a column owns moves with
-- its table.
select format(
    'alter %s %s owner to %I',
    case c.relkind when 'v' then 'view' when 'm' then 'materialized view' when 'f' then 'foreign table'
        when 'S' then 'sequence' else 'table' end,
    c.oid::regclass,
    o.owner
)
from pg_class c
join owners o on o.oid = c.relnamespace
where c.relkind in ('r', 'p', 'v', 'm', 'f', 'S')
    and c.relowner <> o.owner::regrole
    and not exists (
        select from pg_depend d
        where d.classid = 'pg_class'::regclass and d.objid = c.oid
            and (d.deptype = 'e' or (c.relkind = 'S' and d.deptype in ('a', 'i')))
    )
order by c.relkind = 'S', c.oid
\gexec
select format('alter routine %s owner to %I', p.oid::regprocedure, o.owner)
from pg_proc p
join owners o on o.oid = p.pronamespace
where p.proowner <> o.owner::regrole
    and not exists (
        select from pg_depend d where d.classid = 'pg_proc'::regclass and d.objid = p.oid and d.deptype = 'e'
    )
order by p.oid
\gexec

-- The transform reads the loader's tables: those there are, and by the loader's default privileges, every schema and
-- table dlt makes from now on. It writes none of them.
select format('alter default privileges for role %I grant usage on schemas to %I', :'loader', :'transform')
\gexec
select format('alter default privileges for role %I grant select on tables to %I', :'loader', :'transform')
\gexec
select format('grant usage on schema %I to %I', nspname, :'transform')
from owners
where owner = :'loader'
order by nspname
\gexec
select format('grant select on all tables in schema %I to %I', nspname, :'transform')
from owners
where owner = :'loader'
order by nspname
\gexec

-- The AI gateway's login, retired with the gateway (ADR-042, 2026-12-14): what it holds in this warehouse goes (its
-- `connect`, its schemas' `usage` and the `select` dbt granted it), then the login itself, once it holds nothing in any
-- other database either. Until then a re-run of this file in each warehouse it reads finishes it; nothing else waits.
select exists (select from pg_roles where rolname = 'ai_gateway_reader') as has_ai_gateway_reader
\gset
\if :has_ai_gateway_reader
drop owned by ai_gateway_reader;
select 'drop role ai_gateway_reader'
where not exists (
    select from pg_shdepend
    where refclassid = 'pg_authid'::regclass
        and refobjid = (select oid from pg_roles where rolname = 'ai_gateway_reader')
)
\gexec
\endif

-- Readers: `usage` on their schemas. `select` on each relation is dbt's (above).
select format('grant usage on schema %I to %I', name, reader)
from unnest(:'read_schemas'::text[]) as name, unnest(:'readers'::text[]) as reader
\gexec

-- The run queue: no reader holds anything there but the requester, and the requester only `usage` on the schema,
-- `select` on the runs and `insert` on the five columns of a request (what to run and who asked). Anything else a reader
-- holds there, granted by hand, goes; a reader holding only those is left alone, so a re-run changes nothing. The
-- runner's migrations grant the same when they come after this (0001_runs, 0002_cdp_reader_queues_builds).
select format('revoke all on %s from %I', c.oid::regclass, r.rolname)
from pg_class c
cross join pg_roles r
where c.relnamespace = 'pipeline'::regnamespace
    and c.relkind in ('r', 'p', 'v', 'm', 'f', 'S')
    and r.rolname = any (:'readers'::text[])
    and (
        exists (
            select from aclexplode(c.relacl) a
            where a.grantee = r.oid
                and not (
                    r.rolname = :'requester' and c.relname = 'runs' and a.privilege_type = 'SELECT'
                    and not a.is_grantable
                )
        )
        or exists (
            select from pg_attribute t, aclexplode(t.attacl) a
            where t.attrelid = c.oid and a.grantee = r.oid
                and not (
                    r.rolname = :'requester' and c.relname = 'runs' and a.privilege_type = 'INSERT'
                    and not a.is_grantable
                    and t.attname = any ('{product,kind,tenant_id,requested_by,requested_by_user}')
                )
        )
    )
order by c.oid, r.rolname
\gexec
select format('revoke all on schema pipeline from %I', reader)
from unnest(:'readers'::text[]) as reader
where has_schema_privilege(reader, 'pipeline', 'create')
    or (reader <> :'requester' and has_schema_privilege(reader, 'pipeline', 'usage'))
\gexec
select format('grant usage on schema pipeline to %I', :'requester')
\gexec
select to_regclass('pipeline.runs') is not null as has_runs
\gset
\if :has_runs
select format('grant select on pipeline.runs to %I', :'requester')
\gexec
select format(
    'grant insert (product, kind, tenant_id, requested_by, requested_by_user) on pipeline.runs to %I', :'requester'
)
\gexec
\endif

-- The loader makes the raw indexes the Dashboard's speed models read by, as the tables' owner, after each load
-- (data-pipeline/ingestion/raw_indexes.py). The function through which the transform had the loader make them, which
-- an earlier version of this script made, goes.
drop function if exists public.create_raw_index(regclass, text, text);
