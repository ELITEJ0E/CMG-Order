{{ config(materialized='ephemeral') }}

{# Every genie Tenant's raw categories (raw_%_genie.categories, macros/genie_raw.sql). #}
{{ genie_raw_union('categories', [
    ('tenant_id', 'bigint'),
    ('data_source_id', 'bigint'),
    ('ingested_at', 'timestamp with time zone'),
    ('category_id', 'text'),
    ('payload', 'jsonb'),
]) }}
