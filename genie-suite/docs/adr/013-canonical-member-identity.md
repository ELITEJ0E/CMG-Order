# ADR-013: Canonical Member identity in dim_members

**Status:** Accepted

**Date:** 2026-08-19

**Supersedes:** [ADR-012](012-member-visit-identity-by-tenant.md)

## Context

Member visit marts and dashboard KPIs need one `member_key` per identified diner. HH stores Member records in POS `mst_customer` (`dim_customers`); MK stores the same kind of record in MP API (`dim_loyalty_members`). A Tenant may have both. ADR-012 dropped the POS arm when loyalty data existed — that double-counts or drops diners when both sources are present.

**Customer** naming stays on the POS path (`mst_customer`, `dim_customers`, `customer_id`). **Member** is the identified diner in `dim_members`. **Walk-in** is an order with no Member (HH `customer_id = 0`). Performance **Customers** KPI = distinct Members plus one Customer per Walk-in order (`order_key`).

## Decision

1. **`int_members_canonical`** unions `dim_customers` and `dim_loyalty_members`. Same `tenant_id` + normalized Malaysian phone → one `member_key` (latest `ingested_at`, then lower `data_source_id`).

2. **`dim_members`** persists the resolved Member (`member_key`, `tenant_id`, `normalized_phone`, optional `customer_key` / `loyalty_member_key` lineage).

3. **`int_member_identity_links`** maps orders to Members: `source_fk` `(data_source_id, source_customer_id)` for HH (skip `0`); `phone` `(tenant_id, normalized_phone)` for MP API / phone-only joins.

4. **`int_member_visits`** joins `fct_orders` to identity links. Walk-ins excluded. Active Member formula unchanged (return within 30 days).

5. **Performance Customers** mart uses `member_key` when resolved, else `order_key` (one Customer per Walk-in or unidentified complete order).

## Consequences

- HH Member visits require real `customer_id` on the order, not `0`.
- `dim_customers` remains the POS snapshot dim; marts join `dim_members` for identity.
- New Member-shaped Source instances add inputs to the union, not a new person type.
