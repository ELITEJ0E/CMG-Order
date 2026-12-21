# ADR-036: The CDP keeps every order event for good

**Status:** Accepted. The user decided it on 2026-11-02 ("Do not throw away order data"). The prune was stopped in `dfb66cd`; the rest is built in slice [12d](../plans/customer-data-platform/archive/midfi-build/slices/12d-all-transactions.md).

**Date:** 2026-11-02

**Changes:** slice 5's inbox, whose processed events a daily job deleted after 30 days.

## Context

POS and the Mini Program Backend send each order as events (`OrderCompleted`, `OrderVoided`, `OrderRefunded`). The CDP stored each in its `pos_events` inbox, wrote a slim `pos_orders` row (IDs, dates, collected, voided), and deleted processed events after 30 days. So an order's lines, service charge, tax, refund lines, earlier versions and any field the contract did not name were kept for 30 days and then lost. All Transactions (slice 12d) needs the lines and the refunds, and nobody can say today which other fields a later report will want. The prune had not yet run on dev or staging, so nothing had been lost.

## Decision

1. **`pos_events` is the permanent, append-only record of every order event, as delivered:** each version, each refund, the envelope and any extra field. Nothing deletes it.
2. **What the CDP reads is also kept in tables:** `pos_order_lines`, `pos_order_refunds` and `pos_order_refund_lines`, and on `pos_orders` the service charge, tax, item count, points earned and spent, tier at the order, and when the points expire. A newer `order_version` replaces the order's lines; the earlier version stays in its event. A field reaches a column when the contract names it.
3. **Personal data is stripped from an event once it is processed:** an offline capture's `member.phone`, `first_name` and `email` are replaced by the `member_id` they reached. They belong to the Member, not the order. A failed event keeps them until it is retried, so a fix can still sign the customer up.
4. **A Deleted Member's orders and events stay,** with the Member ID only.

## Considered options

| Option | Why rejected |
|---|---|
| Keep the 30-day prune, copy only what a page needs into tables | Loses every field no page reads yet, and every earlier version, for good. |
| A second, archive copy of each event | The inbox already holds each event once, by `event_id`; a copy doubles the storage and can drift. |
| Keep the events whole, personal fields included | The CDP would hold a customer's phone and email on rows a Member's deletion never reaches. |
| Partition `pos_events` now | At about two events an order, a Tenant's 2,000,000 orders is 4,000,000 rows of about 1 kB; Postgres holds that without partitioning. Revisit when a Tenant reaches tens of millions. |

## Consequences

- `pos_events` grows with every order, about 1 kB an event.
- The migration filled the new tables from the stored events. Only the dev seeder's orders, made without events, have no lines, and their page says so.
- A new contract field can be backfilled from the events, not only recorded from its first delivery.
- Staging still runs the build with the prune until it is redeployed.
