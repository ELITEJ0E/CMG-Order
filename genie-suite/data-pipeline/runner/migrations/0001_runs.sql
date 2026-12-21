-- A warehouse's run queue (docs: data-pipeline/README.md, "The runner"): the loads and builds that work in this
-- database, requested, claimed, run and settled here. Every warehouse the runner serves has its own (the Dashboard's
-- pools for its loads and batch builds, genie_cdp_warehouse for the CDP's builds), so a run's warehouse is the database
-- it is in, and its record lives beside the data it built.
--
-- The runner signs in as this warehouse's transform login, which owns the schema: it queues its own runs (the nightly,
-- a deploy's rebuild, the CLI), claims queued rows one at a time, and is the only login that changes them. The
-- Dashboard queues a Tenant's Sync here as dashboard_reader, which may set only what to run and who asked (the grants
-- at the end). No credentials live here.

create table pipeline.runs (
    id bigint generated always as identity primary key,
    -- What to run: a product, and a kind of work in it (runner/work.py).
    product text not null,
    kind text not null,
    -- The Tenant, for the kinds that load one Tenant's sources. Its file names this warehouse (tenants/<slug>.toml);
    -- the runner refuses a Tenant's run queued in another.
    tenant_id bigint,
    -- Who asked: the app or service (`dashboard`, `nightly`, `deploy`, `cli`), and its own ID for the person, if any.
    requested_by text not null,
    requested_by_user text,
    status text not null default 'queued',
    -- Progress: each step in order, as {"step", "status", "started_at", "finished_at", "error"}, with status pending,
    -- running, succeeded or failed. `step` is the step running, or the one the run failed at.
    steps jsonb not null default '[]',
    step text,
    error text,
    -- Set when the runner claims the run: which runner process runs it, and how long it may take.
    runner text,
    timeout_seconds integer,
    -- The product's fingerprint the run ran with (runner/fingerprint.py): a hash of its dbt project, the shared dbt
    -- package, its load code and the lockfiles. The run's own process records it when it starts (runner/child.py); a
    -- runner's start compares a product's with its last successful build's (runner/deploy.py).
    fingerprint text,
    requested_at timestamptz not null default now(),
    started_at timestamptz,
    -- The runner touches it while the run's process is alive; a run whose heartbeat stopped is failed (a crash).
    heartbeat_at timestamptz,
    finished_at timestamptz,

    constraint runs_product check (product in ('dashboard', 'cdp')),
    constraint runs_kind check (
        (product = 'dashboard' and kind in ('sync', 'full_sync', 'batch_build'))
        or (product = 'cdp' and kind = 'build')
    ),
    constraint runs_tenant check ((kind in ('sync', 'full_sync')) = (tenant_id is not null)),
    constraint runs_status check (status in ('queued', 'running', 'succeeded', 'failed')),
    constraint runs_claimed check (status = 'queued' or status = 'failed' or runner is not null),
    constraint runs_finished check ((status in ('succeeded', 'failed')) = (finished_at is not null)),
    constraint runs_steps check (jsonb_typeof(steps) = 'array')
);

comment on table pipeline.runs is
    'Run requests for the data pipeline in this warehouse. The Dashboard inserts a Sync as dashboard_reader; the '
    'runner claims, runs and settles it.';
comment on column pipeline.runs.fingerprint is
    'The product''s fingerprint the run ran with (runner/fingerprint.py); null until its process starts.';

-- The same work is queued or running at most once: a second request for it is merged into the first (runner/runs.py
-- request_run; the Dashboard's TenantSync). Work with no Tenant is the same work too.
create unique index runs_one_active_request on pipeline.runs (product, kind, tenant_id) nulls not distinct
    where status in ('queued', 'running');

-- One run at a time in a warehouse: its runs share its dbt target and its raw datasets. Runners racing for the next
-- run are kept apart by this index as well as by `for update skip locked`.
create unique index runs_one_running on pipeline.runs (product) where status = 'running';

-- The queue, oldest first.
create index runs_queued on pipeline.runs (id) where status = 'queued';

-- A Tenant's last successful load ("Updated" on the Dashboard).
create index runs_succeeded_by_tenant on pipeline.runs (product, tenant_id, finished_at desc) where status = 'succeeded';

-- The nightly trigger's own record in this warehouse: one row per night it queued here, so each night is queued once.
create table pipeline.nightlies (
    night date primary key,
    queued_at timestamptz not null default now()
);

-- What the Dashboard may do, in a warehouse it reads (the Dashboard's, infra/postgres/grants/warehouse.sql): read every
-- run, and insert a request naming only what to run and who asked. Everything else is the runner's. warehouse.sql
-- grants the same when it runs after the table is made.
do $$
begin
    if exists (select from pg_roles where rolname = 'dashboard_reader')
        and has_database_privilege('dashboard_reader', current_database(), 'connect') then
        grant usage on schema pipeline to dashboard_reader;
        grant select on pipeline.runs to dashboard_reader;
        grant insert (product, kind, tenant_id, requested_by, requested_by_user) on pipeline.runs to dashboard_reader;
    end if;
end
$$;
