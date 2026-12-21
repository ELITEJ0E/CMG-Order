{{ config(materialized='ephemeral') }}

{# Every genie Tenant's raw refunds (raw_%_genie.refunds, macros/genie_raw.sql): the refund document of a sale's lines. #}
{{ genie_raw_union('refunds', [
    ('tenant_id', 'bigint'),
    ('data_source_id', 'bigint'),
    ('ingested_at', 'timestamp with time zone'),
    ('pos_order_id', 'text'),
    ('refund_id', 'text'),
    ('business_date', 'date'),
    ('payload', 'jsonb'),
]) }}
