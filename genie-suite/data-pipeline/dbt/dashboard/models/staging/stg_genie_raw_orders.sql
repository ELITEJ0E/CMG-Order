{{ config(materialized='ephemeral') }}

{#
  Every genie Tenant's raw orders (raw_%_genie.orders, macros/genie_raw.sql),
  as data-pipeline/genie/source.py lands them: the document key, the promoted
  business_date (its raw index serves the speed layer's date filter), the
  lineage and the order document. Ephemeral, so each run finds the schemas again.
#}
{{ genie_raw_union('orders', [
    ('tenant_id', 'bigint'),
    ('data_source_id', 'bigint'),
    ('ingested_at', 'timestamp with time zone'),
    ('pos_order_id', 'text'),
    ('business_date', 'date'),
    ('payload', 'jsonb'),
]) }}
