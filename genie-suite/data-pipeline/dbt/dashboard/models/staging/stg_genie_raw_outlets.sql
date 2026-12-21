{{ config(materialized='ephemeral') }}

{# Every genie Tenant's raw outlets (raw_%_genie.outlets, macros/genie_raw.sql). #}
{{ genie_raw_union('outlets', [
    ('tenant_id', 'bigint'),
    ('data_source_id', 'bigint'),
    ('ingested_at', 'timestamp with time zone'),
    ('outlet_id', 'text'),
    ('payload', 'jsonb'),
]) }}
