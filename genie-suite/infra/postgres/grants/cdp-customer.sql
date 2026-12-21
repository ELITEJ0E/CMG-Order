-- genie_cdp_customer, the Customer API's database: what the `cdp` dlt source, signed in as cdp_source_reader, can read
-- there (CDP slices 8a and 8a2). Only the columns cdp/source.py lists, granted column by column, so names, phone,
-- email, gender, notes and any column the CDP adds later stay unreadable to the pipeline (ADR-022). Whether a profile
-- is complete it reads from `members.profile_complete`, which the database computes from those fields (slice 13g).
--
-- Safe to re-run, in one transaction, after app.sql on the same database: it resets the login's grants here to exactly
-- these, so a column taken off a list loses its grant. Column grants don't cover a column a migration adds, so the
-- staging deploy runs it after every `up`. The login is in ../roles/cdp-postgres.sql; cdp.sql grants it the
-- CDP's other database.
--
--     psql -1 -v ON_ERROR_STOP=1 -d genie_cdp_customer -f infra/postgres/grants/cdp-customer.sql
--
-- data-pipeline/tests/test_cdp_source.py checks these grants match CDP_TABLES.

-- The CDP's tables are in schema cdp_customer, not the default one (ADR-038).
set search_path = cdp_customer;

select format('grant connect on database %I to cdp_source_reader', current_database())
\gexec
grant usage on schema cdp_customer to cdp_source_reader;

-- Start from nothing, so a column taken off the list loses its grant.
revoke all on all tables in schema cdp_customer from cdp_source_reader;
select format('revoke select (%I) on %I.%I from cdp_source_reader', column_name, table_schema, table_name)
from information_schema.column_privileges
where grantee = 'cdp_source_reader'
\gexec

grant select (id, tenant_id, join_source, joined_outlet_id, birthday, created_at, updated_at, deleted_at, profile_complete) on members to cdp_source_reader;
grant select (id, tenant_id, member_id, channel, granted, source, outlet_id, recorded_at) on member_consents to cdp_source_reader;
grant select (id, tenant_id, pos_order_id, member_id, order_version, outlet_id, business_date, completed_at, channel, order_type, gross, promotion_discount, voucher_discount, collected, cash_voucher_paid, refunded, currency, captured_offline, voided_at, created_at, updated_at) on pos_orders to cdp_source_reader;
grant select (id, tenant_id, pos_order_id, order_version, position, item_id, category_id, combo_id, qty) on pos_order_lines to cdp_source_reader;
grant select (id, tenant_id, pos_order_id, order_version, position, method, amount) on pos_order_payments to cdp_source_reader;
grant select (id, tenant_id, member_id, kind, points, balance_after, pos_order_id, offer_issue_id, member_voucher_id, recorded_at) on point_entries to cdp_source_reader;
grant select (id, tenant_id, member_id, from_tier, to_tier, reason, recorded_at) on member_tier_changes to cdp_source_reader;
grant select (id, tenant_id, member_id, client, used_on, recorded_at) on member_app_days to cdp_source_reader;
grant select (id, tenant_id, member_id, remaining, expires_on) on point_lots to cdp_source_reader;
grant select (id, tenant_id, offer, voucher_id, points, starts_on, ends_on, source, issue_key, already_complete, issued_at) on offer_issues to cdp_source_reader;
grant select (id, tenant_id, offer_issue_id, member_id, issued_at) on member_vouchers to cdp_source_reader;
grant select (tenant_id, offer_issue_id, member_id) on offer_members to cdp_source_reader;
grant select (id, tenant_id, kind, member_voucher_id, pos_order_id, discount, status, returned_at, updated_at) on reservations to cdp_source_reader;
grant select (id, tenant_id, broadcast_id, created_at) on sms_messages to cdp_source_reader;
grant select (id, tenant_id, sms_message_id, member_id, status, skip_reason, parts, rate, queued_at, sent_at, updated_at) on sms_deliveries to cdp_source_reader;
-- No token, and not the app's device_id (slice 9c).
grant select (id, tenant_id, member_id, platform, provider, last_active_at, inactive_at, inactive_reason, updated_at) on push_devices to cdp_source_reader;
grant select (id, tenant_id, broadcast_id, created_at) on push_messages to cdp_source_reader;
grant select (id, tenant_id, push_message_id, member_id, status, skip_reason, fallback_sms, queued_at, sent_at, updated_at) on push_deliveries to cdp_source_reader;
grant select (id, tenant_id, broadcast_id, created_at) on whatsapp_messages to cdp_source_reader;
grant select (id, tenant_id, whatsapp_message_id, member_id, status, skip_reason, failure_reason, rate, queued_at, sent_at, updated_at) on whatsapp_deliveries to cdp_source_reader;
