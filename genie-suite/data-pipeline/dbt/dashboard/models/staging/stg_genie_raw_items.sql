{{ config(materialized='ephemeral') }}

{# Every genie Tenant's raw items (raw_%_genie.items, macros/genie_raw.sql). #}
{{ genie_raw_union('items', [
    ('tenant_id', 'bigint'),
    ('data_source_id', 'bigint'),
    ('ingested_at', 'timestamp with time zone'),
    ('item_id', 'text'),
    ('payload', 'jsonb'),
]) }}
