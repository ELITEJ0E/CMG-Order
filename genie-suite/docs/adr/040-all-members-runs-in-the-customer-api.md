# ADR-040: All Members runs in the Customer API, on its own live state

**Status:** Accepted. The user chose option C on 2026-11-03 ("Go with C"); built as [slice 15](../plans/customer-data-platform/archive/midfi-build/slices/15-members-catch-up.md).

**Date:** 2026-11-04

**Narrows:** [ADR-025](025-cdp-customer-api.md) §3 for one screen. All Members and the Member profile are staff pages, but they run in the Customer API's classes, on its connection. They read `genie_cdp` only through the Segments' `SegmentMembers`.

## Context

Slice 15 gives All Members the midfi's columns: the Lifecycle Stage, Visits, Total Spent, tier, points, consent and Segments, each with a filter and sort, over the whole base. The personal data and the live state (consent, points, the rhythm of Visits) sit in `genie_cdp_customer`. The Segments sit in `genie_cdp`. The as-of facts (the Lifecycle page's stages, Favourite Outlet) sit in the warehouse.

The options are compared in [member-data-design.md](../plans/customer-data-platform/archive/midfi-build/member-data-design.md) §7 and §11:
- **D:** copy the facts into `genie_cdp` nightly.
- **D+:** D with live search.
- **E:** a read model of Members in `genie_cdp`, fed by an outbox.
- **C:** run the list where the data already is, as All Transactions does (slice 12d).

## Decision

1. **All Members runs in the Customer API** (`App\Customer\Members\MemberList`), in one query over `members`, `member_consents`, `member_points` and `member_rhythms`, with a deferred join for paging. Nothing is copied: one copy of personal data, every default column live and sortable, names included. A Member who joined a minute ago is listed and found.
2. **`member_rhythms` keeps each Member's Total Spent and first day visited.** `Rhythms::follow` updates them in the order's transaction, refunds and voids included, and `Rhythms::rebuild` recomputes them from `pos_orders`.
3. **The Lifecycle Stage has a second implementation,** `StageRule`, beside dbt's `cdp_lifecycle_stage` macro. It works in PHP for one Member and as the SQL that All Members filters and sorts on. A parity test runs it and the macro on the same rhythms at each boundary, and `rhythms:check` compares them each night on the warehouse's as-of date. A row on All Members is live; the Lifecycle page is as of the last refresh. They differ only by that day.
4. **Segments cross the databases only through `SegmentMembers`.** The page's chips are read for its rows. The Segment filter passes the Segment's Member IDs as one `uuid[]`, up to 50,000; a larger Segment is reached from its own page. A Pest architecture test keeps `App\Customer` off the Segment models.
5. **The warehouse-only columns** (Favourite Outlet, Main Channel, Main Order Type) are read for the page's rows, and they don't sort or filter.
6. **Scaling:** a read replica takes All Members and All Transactions, since neither writes. If the Customer API becomes its own app, the list becomes one of its endpoints.

## Considered options

| Option | Why not |
|---|---|
| D: facts copied nightly into `genie_cdp`, personal data per page | A Member who joined since the refresh is not found, which is the one most likely to call Support. Search over a copy needs a cap. No sort by name. |
| D+: D with live search and a 50,000 cap | Fixes search, but keeps a second copy of the facts, an ADR for it and the nightly gap for everything but search |
| E: a read model in `genie_cdp`, fed by the Customer API's outbox | A second copy of personal data, with an event contract, a worker, a rebuild and a reconciliation to keep in step |
| A: Segment memberships copied into `genie_cdp_customer` | Writes from outside into the Customer API's database, nightly, which a read replica cannot take |
| `postgres_fdw` from `genie_cdp` | A query across the two databases, which ADR-025 rules out |

## Consequences

- Staff load lands on the checkout database. It was already accepted for All Transactions (slice 12d). Measured on 500,000 Members (Tenant 9000, `MemberBenchmarkSeeder`, local Postgres, warm): the cards take 0.2–0.3 s, and each page, sort and filter takes 0.12–0.23 s. Every figure is under the half second the slice set.
- The Lifecycle Stage rule lives in two places. A change to it changes both, and the parity test fails until they agree.
- All Members cannot filter by a Segment of more than 50,000 Members.
- The Lifecycle page and the Segment chips are as of the last refresh, while the row beside them is live.
