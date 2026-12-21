# ADR-020: Campaign attribution — direct first, holdout later

**Status:** Accepted

**Date:** 2026-10-20

## Context

Campaign ROI is the core of the CDP pitch. There are two ways to attribute results:

- **Direct:** a Voucher redemption ties a POS order to the Campaign.
- **Exposure:** compare visits within N days of delivery against a random holdout group that got nothing. This measures what the Campaign *caused*.

## Decision

v1 reports **direct attribution only**, on gross profit (ADR-016) minus discount cost and messaging cost, with revenue alongside. Holdout groups and exposure attribution come later. Their window and default holdout % are decided then.

## Consequences

- v1 ROI shows what redeemers spent, not what the Campaign caused. It overstates impact when redeemers would have visited anyway. Product copy must not claim incrementality.
- Campaigns and Automations without a Voucher (e.g. a birthday greeting) show no attributed revenue in v1.
- **This cannot be fixed after the fact.** A holdout must be chosen when the Campaign is sent, so Campaigns sent before holdouts ship will never have incremental results. Recording holdout assignment at send time, before reporting on it, is the cheapest way to keep that option open.

## Refinement (2026-10-29, slice 10 D7)

**Holdout groups are dropped,** not deferred: the user chose not to record holdout assignment at send. Campaigns and Automations report direct attribution only, and those sent from slice 10 on will never have incremental results. If holdouts return, they apply only to Campaigns sent after that.

## Refinement (2026-10-29, slice 11)

- **What is credited:** an order whose Voucher reservation was confirmed with a copy the Campaign or Automation run issued, unless the order is voided. No window: the Voucher's dates bound it. A Member who used an older copy credits the older Campaign.
- **Food cost is estimated** from a food cost % each Tenant sets, of the order's sales before discounts, because no item-level cost exists for POS orders yet. The marts keep it per order, so item costs replace the estimate when POS reports them.
- **ROI** = (gross profit − messaging cost) ÷ (Voucher discount + messaging cost), where gross profit is sales (after discounts, before service charge and tax) less food cost. The discount is subtracted once, through the sales.

## Refinement (2026-11-02)

The review log had put holdouts back into v1 (group G). **The user skipped them again:** v1 reports direct attribution only, as the 2026-10-29 refinement says.

## Related

- [ADR-016](016-outlet-gross-profit-from-ideal-food-cost.md), [ADR-018](018-cdp-data-ownership-and-flow.md)
