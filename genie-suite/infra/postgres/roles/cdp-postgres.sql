-- The logins on the CDP's Postgres (`cdp-postgres` on staging; the one dev Postgres, `genie-postgres`, holds these
-- databases too): genie_cdp, genie_cdp_customer and keycloak. A login belongs to the server; what it may do in each
-- database is in ../grants/. Safe to re-run, in one transaction, as a superuser:
--
--     psql -1 -v ON_ERROR_STOP=1 -d postgres -v cdp_owner_password=... -f infra/postgres/roles/cdp-postgres.sql
--
-- A login is created, or its password set, only when its password is passed (-v <login>_password=...). Without one, the
-- login is left as it is, apart from the attributes and settings below, so the script can run with no secret at all.
-- On staging, cdp-db-init runs it on every `up`, with the passwords in infra/docker/.env.
--
-- | Login               | Used by                                                                        |
-- |---------------------|--------------------------------------------------------------------------------|
-- | `cdp_owner`         | `cdp-migrate`: owns genie_cdp and genie_cdp_customer and everything in them    |
-- | `cdp_app`           | the CDP's web, queue and scheduler: reads and writes rows only                 |
-- | `cdp_source_reader` | the data pipeline's `cdp` dlt source: reads the listed columns only (ADR-022)  |
-- | `keycloak`          | Keycloak: owns its database, and migrates it itself                            |

-- cdp_source_reader was cdp_loader. A rename keeps a SCRAM password (an MD5 one would be cleared), so the pipeline's
-- secret stays valid; only its username changes.
do $$
begin
    if exists (select from pg_roles where rolname = 'cdp_loader')
        and exists (select from pg_roles where rolname = 'cdp_source_reader') then
        raise exception 'Both cdp_loader and cdp_source_reader exist. Drop the one nothing signs in as, then re-run.';
    end if;
end
$$;
select 'alter role cdp_loader rename to cdp_source_reader'
where exists (select from pg_roles where rolname = 'cdp_loader')
\gexec

\if :{?cdp_owner_password}
select 'create role cdp_owner login' where not exists (select from pg_roles where rolname = 'cdp_owner')
\gexec
select format('alter role cdp_owner password %L', :'cdp_owner_password')
\gexec
\endif

\if :{?cdp_app_password}
select 'create role cdp_app login' where not exists (select from pg_roles where rolname = 'cdp_app')
\gexec
select format('alter role cdp_app password %L', :'cdp_app_password')
\gexec
\endif

\if :{?cdp_source_reader_password}
select 'create role cdp_source_reader login' where not exists (select from pg_roles where rolname = 'cdp_source_reader')
\gexec
select format('alter role cdp_source_reader password %L', :'cdp_source_reader_password')
\gexec
\endif

\if :{?keycloak_password}
select 'create role keycloak login' where not exists (select from pg_roles where rolname = 'keycloak')
\gexec
select format('alter role keycloak password %L', :'keycloak_password')
\gexec
\endif

-- None of them is anything more than a login.
select format('alter role %I login nosuperuser nocreatedb nocreaterole noreplication nobypassrls', rolname)
from pg_roles
where rolname in ('cdp_owner', 'cdp_app', 'cdp_source_reader', 'keycloak')
\gexec

-- Every transaction the pipeline starts is read-only.
select 'alter role cdp_source_reader set default_transaction_read_only = on'
where exists (select from pg_roles where rolname = 'cdp_source_reader')
\gexec
