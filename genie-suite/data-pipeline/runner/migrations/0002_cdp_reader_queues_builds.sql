-- The CDP queues its build in its warehouse's run queue (the top bar's Sync Now, CDP prototype v1.1), as cdp_reader,
-- the login it reads its marts with: like dashboard_reader in the Dashboard's warehouses (0001_runs), it may read every
-- run and insert a request naming only what to run and who asked. The runner settles the request; the CDP follows it.
-- warehouse.sql grants the same when it runs after the table is made.
do $$
begin
    if exists (select from pg_roles where rolname = 'cdp_reader')
        and has_database_privilege('cdp_reader', current_database(), 'connect') then
        grant usage on schema pipeline to cdp_reader;
        grant select on pipeline.runs to cdp_reader;
        grant insert (product, kind, tenant_id, requested_by, requested_by_user) on pipeline.runs to cdp_reader;
    end if;
end
$$;
