-- genie_cdp, the CDP's own database: what the `cdp` dlt source, signed in as cdp_source_reader, can read there. The
-- Segment membership history (CDP slice 8c), Broadcasts, Automation runs and food costs: Member IDs only, no personal
-- data.
--
-- Safe to re-run, in one transaction, after app.sql on the same database: it resets the login's grants here to exactly
-- these, so a column taken off a list loses its grant. Column grants don't cover a column a migration adds, so the
-- staging deploy runs it after every `up`. The login is in ../roles/cdp-postgres.sql; cdp-customer.sql grants it the
-- CDP's other database.
--
--     psql -1 -v ON_ERROR_STOP=1 -d genie_cdp -f infra/postgres/grants/cdp.sql
--
-- data-pipeline/tests/test_cdp_source.py checks these grants match CDP_TABLES.

-- The CDP's tables are in schema cdp_app, not the default one (ADR-038).
set search_path = cdp_app;

select format('grant connect on database %I to cdp_source_reader', current_database())
\gexec
grant usage on schema cdp_app to cdp_source_reader;

-- Start from nothing, so a column taken off the list loses its grant.
revoke all on all tables in schema cdp_app from cdp_source_reader;
select format('revoke select (%I) on %I.%I from cdp_source_reader', column_name, table_schema, table_name)
from information_schema.column_privileges
where grantee = 'cdp_source_reader'
\gexec

grant select (id, tenant_id, segment_id, segment_version_id, as_of_date, members, entered, exited, ran_at) on segment_runs to cdp_source_reader;
grant select (id, tenant_id, segment_id, member_id, entered_on, entered_version_id, exited_on, updated_at) on segment_memberships to cdp_source_reader;
grant select (id, tenant_id, campaign_id, automation_run_id, offer_issue_id, sent_at, updated_at) on broadcasts to cdp_source_reader;
grant select (id, tenant_id, automation_id, created_at) on automation_runs to cdp_source_reader;
grant select (id, tenant_id, food_cost_percent, updated_at) on cost_settings to cdp_source_reader;
