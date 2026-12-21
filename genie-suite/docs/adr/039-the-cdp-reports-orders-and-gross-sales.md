# ADR-039: The CDP reports Orders and Gross Sales; a Member's figure stays Total Spent

**Status:** Accepted. The user defined the four metrics and chose where they apply on 2026-11-04.

**Date:** 2026-11-04

**Supersedes:** [slice 12d](../plans/customer-data-platform/archive/midfi-build/slices/12d-all-transactions.md)'s *Sales* KPI (collected less refunded) and its average over the orders that brought money in, both set earlier on 2026-11-04.

## Context

All Transactions summed what each order collected less what was refunded and called it *Sales*, while the midfi calls the card *Gross Sales*. The CDP's *gross* is the items before discounts, so the two words disagreed. The user set out four metrics, so every screen counts an order the same way:

| Metric | What it counts |
|---|---|
| **Orders** | Orders not voided; refunded ones, in part or in full, count |
| **Net Orders** | Every order, voided ones included |
| **Gross Sales** | The items' prices, before discounts, service charge and tax, of the orders not voided; refunds not taken off |
| **Net Sales** | Gross Sales less discounts and refunds, never below nothing for one order |

The user also said the CDP should report **Orders and Gross Sales**.

## Decision

1. **All Transactions reports Orders and Gross Sales.** Its average order is Gross Sales ÷ Orders, refunded orders included (the user: "refund order still count").
2. **A Member's figure stays Total Spent:** what they paid, collected less refunds, as before. This covers All Members, the profile, the order page's Member card, a Segment's spend facts and the Lifecycle page. The user chose this after it was pointed out that the loyalty tiers count what was paid. A profile showing Gross Sales beside the progress to the next tier would put two figures side by side that do not add up. Segments and Lifecycle add up Members' facts, so they follow the Member: a rule like "spent over RM500" must agree with what each profile shows.
3. **Campaign Attributed Sales stays Net Sales,** which it already was. ROI weighs what a Campaign brought in against what its Voucher gave away, so the discounts have to come off.
4. **The loyalty programme is unchanged.** Tiers and points follow what was collected, under the rules agreed with POS.
5. **An order's own figures are not metrics.** The Net Total column, the order page's *Net* and a profile's *Paid* stay what that order collected less refunds.

## Considered options

| Option | Why not |
|---|---|
| Gross Sales everywhere, Members and Segments included | Built and rolled back the same day: a Member's Gross Sales would not match their tier progress, and staff would read it as a bug |
| Keep *Sales* (collected less refunded) on All Transactions | Not what the user defined; it mixes in service charge and tax, and differs from the midfi's Gross Sales |
| Gross Sales for Campaign Attributed Sales | It would credit a Campaign with the discount its own Voucher gave away, and ROI would rise with bigger Vouchers |

## Consequences

- All Transactions' Gross Sales and Members' Total Spent for the same orders differ by discounts, service charge, tax and refunds. The glossary's *Total Spent* says which figure a Member's screens show.
- *Net Orders* is defined, but no screen shows it yet.
