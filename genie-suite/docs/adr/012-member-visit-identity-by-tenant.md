# ADR-012: Member visit identity resolved per tenant source

**Status:** Superseded by [ADR-013](013-canonical-member-identity.md)

**Date:** 2026-08-19

## Context

Member visit marts (`int_member_visits` → `mart_monthly_active_members`) power the Active Members dashboard KPI. MK has Loyalty Members from MP API joined to orders by normalized phone. HH (`eios_hh`) has POS Customers from `mst_customer` joined to orders by `customer_id` (`source_user_id` on `fct_orders`) but no MP API ingestion today.

The Active Member KPI counts Members who returned within 30 days of their prior visit (`returning_members`). Product copy (Customers midfi) describes this as the expected 16–30 day visit cycle — not `mst_customer.is_active` and not mart column `active_members` (monthly visitors).

## Decision

1. **`int_member_visits` unions two arms** with the same output grain (`tenant_id`, `member_key`, `visit_date`):
   - **Loyalty arm:** `fct_orders` ⨝ `dim_loyalty_members` on tenant + normalized Malaysian phone (unchanged).
   - **Customer arm:** `fct_orders` ⨝ `dim_customers` on `(tenant_id, data_source_id, source_user_id) = (tenant_id, data_source_id, source_customer_id)`. Emit `customer_key` as `member_key`. Require non-null `source_user_id`.

2. **Collision guard:** emit Customer visits only for tenants with **no** rows in `dim_loyalty_members`. If a tenant later has both sources, prefer Loyalty Member only for that `tenant_id` so the same diner is not double-counted.

3. **Active Member formula is shared** across tenants: return within 30 days of the immediately previous visit. Identity differs by tenant; the KPI rule does not.

## Consequences

- HH Active Members KPI can populate from `dim_customers` without ingesting MP API.
- Walk-in HH orders (null `customer_id`) are not Members.
- HH per-order loyalty points are a **synthetic demo overlay** (`int_hh_synthetic_order_loyalty_points`), not POS truth. HH `dim_customers.loyalty_points` is reconstructed from that ledger (flow wins); `mst_customer.loyalty_points` is not used for HH liability after overlay.
