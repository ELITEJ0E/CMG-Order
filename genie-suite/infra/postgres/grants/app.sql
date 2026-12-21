-- An app's own database. Its owner login owns the app's schema and everything in it, and runs the migrations. Its
-- runtime login, when it has one, reads and writes rows and nothing else: it can't create, alter or drop. Nothing else
-- can connect, bar a superuser and what another script grants. Safe to re-run, in one transaction, as a superuser; on
-- staging, dashboard-db-init and cdp-db-init run it on every `up`, before the migrations:
--
--     psql -1 -v ON_ERROR_STOP=1 -d <database> -v owner=<login> -v schema=<schema> [-v runtime=<login>] \
--       -f infra/postgres/grants/app.sql
--
-- | Database                          | owner             | runtime         | schema         | Then             |
-- |-----------------------------------|-------------------|-----------------|----------------|------------------|
-- | The Dashboard's (genie_dashboard) | `dashboard_owner` | `dashboard_app` | `genie`        |                  |
-- | genie_cdp                         | `cdp_owner`       | `cdp_app`       | `cdp_app`      | cdp.sql          |
-- | genie_cdp_customer                | `cdp_owner`       | `cdp_app`       | `cdp_customer` | cdp-customer.sql |
-- | genie_pos                         | `pos_owner`       | `pos_app`       | `pos`          |                  |
-- | keycloak                          | `keycloak`        | (none)          | `public`       |                  |
--
-- Keycloak has one login: it migrates its own tables when it starts. The logins come from ../roles/.

\if :{?owner}
\else
do $$ begin raise exception 'app.sql needs -v owner=<login> and -v schema=<schema>'; end $$;
\endif
\if :{?schema}
\else
do $$ begin raise exception 'app.sql needs -v owner=<login> and -v schema=<schema>'; end $$;
\endif

-- Names below are written out in full (regclass and the like print the schema only when it is off the search path).
set search_path = pg_catalog;
set client_min_messages = warning;

-- The database is the owner's, and closed to every other login, when it holds only this app's schema. A database that
-- holds other schemas too (on staging, the Dashboard's may also be the warehouse) keeps its owner and who can connect:
-- the owner gets its schema only.
select not exists (
    select from pg_namespace
    where nspname not in (:'schema', 'public', 'information_schema') and nspname !~ '^pg_'
) as app_only
\gset
\if :app_only
select format('alter database %I owner to %I', datname, :'owner')
from pg_database
where datname = current_database() and datdba <> :'owner'::regrole
\gexec
select format('revoke connect on database %I from public', current_database())
\gexec
\else
\warn 'This database holds other schemas than the app''s: its owner, and who can connect to it, are left as they are.'
\endif
select format('grant connect, temporary on database %I to %I', current_database(), :'owner')
\gexec

-- The schema.
select format('create schema if not exists %I authorization %I', :'schema', :'owner')
\gexec
select format('alter schema %I owner to %I', nspname, :'owner')
from pg_namespace
where nspname = :'schema' and nspowner <> :'owner'::regrole
\gexec
select format('revoke all on schema %I from public', :'schema')
\gexec

-- Everything in the schema that another login created moves to the owner: a migration or Keycloak run as a superuser
-- created it all before these logins, and a dev checkout that still signs in as one keeps doing so. Not by `reassign
-- owned`, which the bootstrap superuser refuses. An extension's objects stay the extension's, and a sequence that a
-- column owns moves with its table.
select format(
    'alter %s %s owner to %I',
    case c.relkind when 'v' then 'view' when 'm' then 'materialized view' when 'f' then 'foreign table'
        when 'S' then 'sequence' else 'table' end,
    c.oid::regclass,
    :'owner'
)
from pg_class c
where c.relnamespace = :'schema'::regnamespace
    and c.relkind in ('r', 'p', 'v', 'm', 'f', 'S')
    and c.relowner <> :'owner'::regrole
    and not exists (
        select from pg_depend d
        where d.classid = 'pg_class'::regclass and d.objid = c.oid
            and (d.deptype = 'e' or (c.relkind = 'S' and d.deptype in ('a', 'i')))
    )
order by c.relkind = 'S', c.oid
\gexec
select format('alter routine %s owner to %I', p.oid::regprocedure, :'owner')
from pg_proc p
where p.pronamespace = :'schema'::regnamespace
    and p.proowner <> :'owner'::regrole
    and not exists (
        select from pg_depend d where d.classid = 'pg_proc'::regclass and d.objid = p.oid and d.deptype = 'e'
    )
order by p.oid
\gexec
select format('alter type %s owner to %I', t.oid::regtype, :'owner')
from pg_type t
where t.typnamespace = :'schema'::regnamespace
    and t.typowner <> :'owner'::regrole
    and (
        t.typtype in ('d', 'e', 'r')
        or (t.typtype = 'c' and (select relkind from pg_class where oid = t.typrelid) = 'c')
    )
    and not exists (
        select from pg_depend d where d.classid = 'pg_type'::regclass and d.objid = t.oid and d.deptype = 'e'
    )
order by t.oid
\gexec

-- The runtime login: rows only, in the tables there are and, by the owner's default privileges, in every table and
-- sequence the owner creates from now on, so a migration needs no grant of its own. Sequences give `usage` and
-- `select` only: no app calls setval, which needs `update`. Only what it must not have is revoked, so a re-run changes
-- nothing.
\if :{?runtime}
select format('grant connect, temporary on database %I to %I', current_database(), :'runtime')
\gexec
select format('revoke create on database %I from %I', current_database(), :'runtime')
\gexec
select format('grant usage on schema %I to %I', :'schema', :'runtime')
\gexec
select format('revoke create on schema %I from %I', :'schema', :'runtime')
\gexec
select format('grant select, insert, update, delete on all tables in schema %I to %I', :'schema', :'runtime')
\gexec
select format(
    'revoke truncate, references, trigger, maintain on all tables in schema %I from %I', :'schema', :'runtime'
)
\gexec
select format('grant usage, select on all sequences in schema %I to %I', :'schema', :'runtime')
\gexec
select format('revoke update on all sequences in schema %I from %I', :'schema', :'runtime')
\gexec
select format(
    'alter default privileges for role %I in schema %I grant select, insert, update, delete on tables to %I',
    :'owner', :'schema', :'runtime'
)
\gexec
select format(
    'alter default privileges for role %I in schema %I grant usage, select on sequences to %I',
    :'owner', :'schema', :'runtime'
)
\gexec
select format(
    'alter default privileges for role %I in schema %I revoke update on sequences from %I',
    :'owner', :'schema', :'runtime'
)
\gexec
\endif
