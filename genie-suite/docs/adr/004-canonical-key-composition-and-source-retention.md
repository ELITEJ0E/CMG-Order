# ADR-004: Canonical Key Composition and Data-Source Retention

## Status

Accepted (2026-07-02)

**Update 2026-11-27:** the Dashboard's dbt project moved to `data-pipeline/dbt/dashboard/` (the CDP's is `dbt/cdp/`); the paths below are updated.

## Context

Canonical models mint surrogate keys (`order_key`, `order_item_key`, `outlet_key`,
`product_key`) with `dbt_utils.generate_surrogate_key(...)`. Core facts and dims
are `incremental_strategy: merge` on these keys, and **shared tenants co-exist in
one physical `core` table** (ADR-002), separated only by columns.

Source identifiers from EIOS are not globally unique. The order natural key in the
POS is `(ORT_DATE, ORT_STORE_ID, ORT_ORDER_ID)` = `business_date + outlet + order`,
and every EIOS install numbers stores and orders independently, resetting per day.
So `source_order_id` (and `source_outlet_id`) are only unique **within a single
data source**.

This raised the question: does `data_source_id` need to be part of the surrogate
key, or could a coarser column (e.g. `tenant_id`) do?

## Decision

**Every canonical surrogate key includes `data_source_id` as its leading
discriminator.** `tenant_id` is deliberately **excluded** from keys.

`order_key = surrogate(data_source_id, business_date, source_outlet_id, source_order_id)`

Rationale:

- **`data_source_id` guarantees cross-source uniqueness.** It is the primary key of
  `genie.data_sources` (globally unique) and maps to exactly one tenant, so it also
  transitively separates tenants. It is the finest correct grain.
- **`tenant_id` is unsafe as a key part.** A tenant owns one *or more* data sources
  (multi-outlet chains, multiple EIOS installs). Two of a tenant's sources can emit
  the same `(business_date, outlet, order)` tuple for two genuinely different orders;
  a `tenant_id`-based key would hash them identically and the merge would silently
  overwrite one. It is redundant besides — `data_source_id` already implies the tenant.
  `tenant_id` remains as a filter/isolation column (including for isolated `core_t42`
  schemas), never as a key component.

**Correctness of the above depends on `data_source_id` being stable, so data sources
are soft-deactivated, never hard-deleted.** Retiring a source flips
`data_sources.status` (the row and its auto-increment `id` are retained forever).
Re-onboarding the same POS reuses the same `data_source_id`, so historical
`order_key`s stay stable and re-ingested rows upsert cleanly. A hard delete + re-add
would allocate a new `id`, re-key all history, and duplicate rows in `core` (merge
never retires old keys). There is intentionally no `deleted_at` on `data_sources`.

## Considered Options

- **Key on `tenant_id` instead of `data_source_id`** — rejected: collides across a
  tenant's multiple sources (see above). Its only advantage (surviving source churn)
  is already provided by the soft-deactivation policy.
- **Key on a business-natural source identifier** (e.g. `connection_name`) so hard
  re-adds reconcile — rejected as unnecessary complexity once soft-deactivation makes
  the surrogate `id` stable.

## Consequences

- Grain is guarded by `dbt_utils.unique_combination_of_columns` tests on `fct_orders`
  and `fct_order_items` (plus the existing `unique` test on the surrogate keys), so a
  collision or a bad re-onboard **fails the build** instead of dropping a row silently.
- The soft-deactivation invariant is a policy the control plane must uphold; the
  warehouse cannot enforce it. Any future "delete data source" feature must retire
  via `status`, not row deletion.

## Related

- ADR-002: Multi-tenant warehouse topology
- ADR-003: dbt refresh orchestration
- `data-pipeline/dbt/dashboard/models/intermediate/int_orders_canonical.sql`
- `data-pipeline/dbt/dashboard/models/core/fct_orders.sql`
- `data-pipeline/dbt/dashboard/models/core/schema.yml`
- Glossary: **Source grain** and **Surrogate key** (`docs/glossary-data-pipeline.md`)
