-- The reset_tenant run kinds (runner/work.py): `dashboard reset_tenant` empties a Demo Tenant's rows in its warehouse,
-- `cdp reset_tenant` its raw_cdp rows in the CDP's (docs: data-pipeline/README.md, "The runner"). A reset names its
-- Tenant, and only a Demo Tenant: IDs 9001 and up (the Demo Tenant Registry's; runner/work.py FIRST_DEMO_TENANT_ID).
-- dashboard_reader and cdp_reader may insert any run (0001, 0002), so this table is the guard no requester can skip;
-- the CLI and the runner refuse the same.
alter table pipeline.runs
    drop constraint runs_kind,
    add constraint runs_kind check (
        (product = 'dashboard' and kind in ('sync', 'full_sync', 'batch_build', 'reset_tenant'))
        or (product = 'cdp' and kind in ('build', 'reset_tenant'))
    ),
    drop constraint runs_tenant,
    add constraint runs_tenant check ((kind in ('sync', 'full_sync', 'reset_tenant')) = (tenant_id is not null)),
    add constraint runs_reset_demo_tenant check (kind <> 'reset_tenant' or tenant_id >= 9001);
