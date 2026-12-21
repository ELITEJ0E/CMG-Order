# Draft: POS ↔ CDP loyalty APIs

**Status: folded into [the contract](./genie-pos-cdp.md) as v0.3 on 2026-10-27** ([slice 6](../archive/midfi-build/slices/06-loyalty.md)), with the changes in slice 6's refinements (R1–R13). The contract is what the CDP does; this draft is kept for its reasoning and for §L7, which is not built. Since contract v0.4 (slice 13b), points are not spent at the POS, so its spending sections are moot. Since v0.9's change of 2026-11-26 (CDP HITL 35), tiers count qualifying points: `collected_12m_from` (sen) is `qualifying_points_from` and `collected_to_go` is `points_to_go`, both in points; the examples below keep the old names.

**Was:** Draft, 2026-10-23. The user answered L-Q1 to L-Q5 on 2026-10-23. Not reviewed by the POS team.
**Basis:**
- Contract v0.2, §2 (conventions), §3.1, §3.6, §3.7, §4 and §7 to §9;
- slice 6's D1–D5 (earning rate, tiers, expiry, spending at the POS);
- [ADR-018](../../../adr/018-cdp-data-ownership-and-flow.md), including its 2026-10-23 refinement (POS owns orders from every channel).

Everything here follows the contract's conventions:
- service auth, `Genie-Tenant-Id`, `Idempotency-Key` on every `POST`;
- money in sen;
- `problem+json` errors.

Rules the CDP owns (earning, tiers, expiry, what a point is worth) are never reimplemented in POS. This is principle 4, as for Vouchers.

## When POS uses these

- **The Tenant has the `cdp` entitlement** (read from the Tenant's Keycloak Organization at config sync, §7), **and its loyalty programme is active** (§L1). Loyalty comes with the CDP and is never sold apart from it (the user, 2026-10-23), so there is no separate loyalty entitlement.
- **A CDP Tenant without an active programme:**
  - POS shows Members but no points.
  - POS still sends `OrderCompleted`, and those orders earn nothing.
- **Points start when the programme starts.** Orders completed before that never earn. *Proposed:* no backfill, as with Members (ADR-018, decision 2).

## What exists and what is new

| POS needs to | API | State |
|---|---|---|
| Know the programme's rules for the POS | `GET /loyalty/programme` (§L1) | New |
| Show the Member's tier and balance | `GET /members/lookup` (§3.1) | Exists; gains fields (§L2) |
| Earn points | `OrderCompleted` (§4.2) | Exists; earning rules defined here (§L3) |
| Attach a Member to an order after payment | `OrderCompleted` with a newer `order_version` (§L4) | Rule only, no new endpoint |
| Take points back on a void or refund | `OrderVoided`, `OrderRefunded` (§4.3) | Exists; rules defined here (§L5) |
| Spend points as a discount | `POST /points/reservations` (§L6) | Replaces §3.6 |
| Cancel a spend | `POST /reservations/{id}/release` (§3.7) | Exists |
| Answer "where are my points?" | `GET /members/{member_id}/points` (§L7) | New, proposed |

```
POS  ─► POS backend ─┬─ GET  /loyalty/programme             (config sync, cached)
                     ├─ GET  /members/lookup                  tier, balance
                     ├─ POST /points/reservations             spend: hold points, get the discount
                     └─ outbox ─► POST /events
                                   OrderCompleted             confirms the hold, earns points
                                   OrderVoided / OrderRefunded  takes points back
```

## L1. The programme: `GET /loyalty/programme`

`200`:
```json
{
  "status": "active",
  "version": 4,
  "effective_from": "2026-11-01T00:00:00+08:00",
  "earn": { "points_per_ringgit": 1, "on": "collected", "rounding": "down_per_order" },
  "tiers": [
    { "code": "BRONZE",   "name": "Bronze",   "rank": 1, "multiplier_bp": 10000, "collected_12m_from": 0 },
    { "code": "SILVER",   "name": "Silver",   "rank": 2, "multiplier_bp": 12500, "collected_12m_from": 50000 },
    { "code": "GOLD",     "name": "Gold",     "rank": 3, "multiplier_bp": 15000, "collected_12m_from": 150000 },
    { "code": "PLATINUM", "name": "Platinum", "rank": 4, "multiplier_bp": 20000, "collected_12m_from": 350000 }
  ],
  "spend": { "points_per_unit": 100, "unit_value": 100, "min_units": 1, "currency": "MYR" },
  "expiry": { "months": 12 }
}
```

- The values are illustrative; the tiers follow the HH programme (`seed_eios_hh_loyalty_tiers.csv`). Each Tenant sets its own programme on a CDP screen (the user, 2026-10-23), built with slice 6.
- `multiplier_bp` is in basis points (12500 = 1.25×), and thresholds are in sen, so there are no floats (§2).
- `expiry` is `null` when points never expire (D3).
- **`status`** is `active` or `inactive`. While it is `inactive`, POS hides points.
- **Caching:** POS reads the programme at config sync and caches it with its `ETag`. It refreshes with `If-None-Match` (`304` when unchanged) at the next sync, or after any `409 programme_changed` (§L6).
- **What POS uses it for:**
  - the POS's labels ("1 pt per RM1", the tier names);
  - the spend picker's rules: whole units, the minimum, the value of a unit.

  It is never used to work out what is credited. POS does not print points on the receipt (the user, 2026-10-23).
- **The programme is versioned.** An order earns under the version in force at its `completed_at`, so a change during the day never alters an order already completed.

## L2. Member lookup (§3.1) gains loyalty fields

```json
{
  "member_id": "6f1c…",
  "first_name": "Aina",
  "tier": { "code": "GOLD", "name": "Gold", "multiplier_bp": 15000 },
  "points_balance": 1240,
  "points_held": 300,
  "points_expiring": { "points": 180, "on": "2026-11-30" },
  "next_tier": { "code": "PLATINUM", "name": "Platinum", "collected_to_go": 81000 },
  "available_vouchers": 2
}
```

- **`points_balance`** is what can be spent now. Points held by open reservations are already taken off and shown in `points_held`.
- **`points_expiring`** is the next batch to expire, or `null`.
- **`next_tier`** is `null` at the top tier.
- **No active programme:** `tier`, `points_expiring` and `next_tier` are `null`, and both point counts are `0`. Today's v0.2 placeholders keep their shape.

## L3. Earning from `OrderCompleted`

`OrderCompleted` v1 stays as it is. Earning adds only the optional `totals.points_discount` from §L6, which is not a breaking change (§9).

An order earns when all of these hold:
- it has a Member;
- it is not voided;
- the programme was active at its `completed_at`;
- the Tenant had the CDP.

- **Points** = round down (`collected` ÷ 100 × `points_per_ringgit` × `multiplier_bp` ÷ 10000).
  - Example: RM29.48 collected by a Gold Member at 1 pt per RM1 gives 29.48 × 1.5 = 44 points.
  - `collected` is after every discount, points included, so no points are earned on a points discount (D5).
- **Tier:** the Member's tier at `completed_at`, before this order counts.
  - The order's amount then counts toward the trailing 12 months.
  - If it crosses a threshold, the Member moves up straight after (D2), and the next order earns at the new tier.
- **Once per order:**
  - The credit is a ledger entry keyed by `(tenant_id, pos_order_id)`.
  - A newer `order_version` with a different `collected` is recomputed, and the difference posted as an `adjust` entry.
  - Re-sending an event earns nothing (§4.1).
- **Expiry:** each credit expires `expiry.months` after the order's `business_date` (D3). Spending uses the oldest points first.
- **Offline orders** (`captured_offline: true`) earn by the same rules and the same `completed_at`, so arriving late changes nothing.
- **Ledger reasons:**
  - `earn`, `adjust`, `void`, `refund`, `spend`, `expire`;
  - `manual`, for staff with `points.adjust` in the CDP.

  Entries are never edited: a correction is a new entry.

## L4. Attaching a Member after payment

A customer gives their phone after the receipt is printed. **POS updates its own order**, because it owns it (ADR-018):
1. POS sets the Member on the order.
2. It raises `order_version`.
3. It sends `OrderCompleted` again.

The CDP links the order and earns as in §L3. If the Member changes from one to another, the first loses the points and the second earns them.

No new endpoint is needed. **Allowed until the end of the order's business day** (the user, 2026-10-23). POS enforces the window and decides which staff may do it. The CDP earns for whatever POS sends.

## L5. Voids and refunds (§4.3)

- **`OrderVoided`** takes back everything the order earned (`void`). A newer `OrderCompleted` that un-voids it earns again.
- **`OrderRefunded`** recomputes the points for `collected − refund_total`, at the tier and programme version the order earned under. It posts the difference as `refund`, so an order never loses more than it earned.
- **Points spent on the order and then refunded** stay spent for v1 (contract Q5, deferred).
- **Points taken back after they were spent** take the balance below zero (L-Q2). Later earnings fill it first, and spending is blocked until it is above zero. `points_balance` in §L2 and §L7 can then be negative, and POS shows it as it is.

## L6. Spending points at the POS: `POST /points/reservations` (replaces §3.6)

```json
{ "member_id": "6f1c…", "pos_order_id": "ORD-20261020-0042", "outlet_id": "OUT-12", "points": 300, "amount_due": 3180, "currency": "MYR" }
```
`Idempotency-Key`: `{pos_order_id}:points`.

`201`:
```json
{ "reservation_id": "r-91…", "points": 300, "discount": { "amount": 300, "currency": "MYR" }, "expires_at": "2026-10-21T04:15:00Z" }
```

- **Rules (D4, D5):**
  - `points` is a whole number of `points_per_unit`, at least `min_units`;
  - the discount does not exceed `amount_due`;
  - the oldest points are held first.
- **One points reservation per order.** To change the amount, POS releases it (§3.7) and reserves again, using a new key: `{pos_order_id}:points:2`.
- **POS applies the discount** as an order discount before tax. On the event it is reported as `totals.points_discount` and, allocated per line, as `lines[].points_discount`. POS allocates it, because it works out the tax.
- **Confirmation:** `OrderCompleted` lists the `reservation_id` in `reservations`, and the CDP posts the `spend` entry. If the event's `points_discount` differs from the reservation, the order is flagged for reconciliation and the reservation's amount is spent.
- **Expiry and offline:** as for Vouchers (§3.5, §8). An unconfirmed hold is released at `expires_at`. Spending is blocked offline.
- **Errors:**

| HTTP | `code` | Meaning |
|---|---|---|
| 409 | `insufficient_points` | Not enough points |
| 422 | `points_invalid` | The amount isn't whole units, is below the minimum, or exceeds `amount_due`. `reason` says which; POS shows the message. |
| 409 | `programme_inactive` | The programme isn't active |
| 409 | `programme_changed` | POS's cached rules are stale; it refreshes the programme and asks again |

## L7. Points history: `GET /members/{member_id}/points` (proposed)

`?limit=20`

`200`:
```json
{
  "points_balance": 1240,
  "points_held": 300,
  "expiring": [ { "points": 180, "on": "2026-11-30" }, { "points": 420, "on": "2027-01-31" } ],
  "entries": [
    { "at": "2026-10-20T04:16:05Z", "reason": "earn", "points": 44, "pos_order_id": "ORD-20261020-0042", "outlet_id": "OUT-12" }
  ]
}
```

- **What it's for:** staff at the POS answering "where are my points?" for a customer in front of them. POS decides which of its staff may open it.
- **What it leaves out:** entries carry no message text and no other Member's data.

## Offline and the CDP unreachable (§8)

| Function | Offline / unreachable |
|---|---|
| Earn | Unchanged: the event earns when it arrives (§L3) |
| Balance and tier | Unavailable |
| Spend | Blocked: "Rewards unavailable offline" |

## Decided (the user, 2026-10-23)

- **L-Q1.** Loyalty and the CDP are one purchase. POS gates loyalty on the `cdp` entitlement and an active programme.
- **L-Q2.** A clawback may take the balance below zero (§L5). Spending is always checked against the balance, so only a void or refund can do it. Later earnings fill the gap, and spending is blocked until the balance is above zero. Stopping at zero would let a customer spend points, refund the order and keep them; blocking the refund would make POS depend on the CDP.
- **L-Q3.** A Member can be attached to an order until the end of its business day (§L4).
- **L-Q4.** POS does not print points on the receipt, so there is no quote endpoint.
- **L-Q5.** Each Tenant sets its programme (rate, tiers, spend rate, minimum, expiry) on a CDP screen, built with slice 6.
