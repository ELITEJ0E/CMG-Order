# ADR-032: A Reward is a Voucher sold for points

**Status:** Proposed — built on 2026-10-29 without the user, under their instruction to finish the build alone; listed in `docs/plans/customer-data-platform/archive/midfi-build/decisions-for-review.md` for their review.

**Date:** 2026-10-29

**Settles:** slice 6's D4 open question ("whether a shop item is issued as a Voucher"), for [slice 13d](../plans/customer-data-platform/archive/midfi-build/slices/13c-member-account-and-reward-shop.md)

## Context

The product asks for a reward shop (L4, K4): Members spend points on rewards in the app, and the rewards land in their wallet. Slice 6 left open what a reward is. Since then, slice 7 built Vouchers: a copy in a Member's Wallet, held on an app order through the consumer API and used when POS reports the order completed. Slice 11 credits Campaigns through the copy an order used.

## Decision

1. **A Reward is one of the Tenant's Vouchers, offered for a price in points.** Staff pick the Voucher, set the price, and turn the Reward on or off. The Reward may show its own name and description in the app.
2. **Exchanging spends the points at once and puts a copy of the Voucher in the Wallet.** The spend is a `redeem` entry in the Points Ledger, linked to the copy. The copy is then used like any other copy: its Voucher's terms, its hold on an app order, its use on `OrderCompleted`.
3. **Each Reward has one Voucher Issue,** keyed `reward:{reward_id}`. Campaign ROI credits only Campaign and Automation issues, so a Reward is never counted as a Campaign's result.
4. **Only the mobile app's backend may call the shop,** as only it uses Vouchers (slice 7, D1).

## Considered options

| Option | Why rejected |
|---|---|
| A Reward as its own thing, redeemed at the POS or in the app | A second way to hold, confirm and release a discount on an order, beside the Voucher's; and the POS no longer takes discounts from the CDP (slice 7, 13b). |
| A free item instead of a discount | Item rules wait for POS to publish its menu (slice 7, D3). A Voucher can only discount the bill for now. |
| Points held until the copy is used, and given back if it expires | Points and copy would be tied together for weeks, through holds, expiry and refunds. A spend at the exchange is final and easy to explain; staff can adjust points by hand. |

## Consequences

- A Reward inherits every Voucher limit: bill-level discounts only, one unused copy of a Voucher per Wallet, the Voucher's valid dates. *(Since slice 13e a Wallet may hold several; see* Refinement*.)*
- Ending a Voucher takes its Reward out of the shop; copies already exchanged stay usable until the Voucher's last day, as for any issue.
- Points spent on Rewards show as points spent in Loyalty analytics, with no change to the marts.
- One Reward per Voucher (built in slice 13d): a second Reward of the same Voucher would sell the same copy. *(Superseded by slice 13e.)*

## Refinement (2026-10-30, slice 13e, review-log group C)

- **A Wallet may hold several unused copies of a Voucher** (R12), for example three free coffees bought at once. Each exchange adds one, whatever the Member holds. A Campaign Broadcast or an Automation run also gives a copy whatever the Member holds (the user, 2026-10-30), so no issue skips anyone as *already held* any more.
- **Several Rewards may sell one Voucher at their own prices, and a Reward may be limited to some Tiers** (R14): `rewards.tiers`, Tier codes or null for every Member. The shop lists, and an exchange allows, only the Rewards open to the Member's Tier now (`409 reward_not_for_tier`). A code the programme no longer has matches no one.
- **A free item stays planned** (R8) as a third `DiscountType`, beside amount and percent. Staff will pick the item from the backoffice's menu API, which does not exist yet, and POS will add the item and report its discount. It is a slice of its own.

## Related

- [Slice 6](../plans/customer-data-platform/archive/midfi-build/slices/06-loyalty.md) D4, [slice 7](../plans/customer-data-platform/archive/midfi-build/slices/07-vouchers.md), [ADR-031](031-points-to-cash-needs-no-code-of-its-own.md)
- The [consumer API contract](../plans/customer-data-platform/contracts/genie-mini-program-cdp.md), v0.9 and v0.13
- [Slice 13e](../plans/customer-data-platform/archive/midfi-build/slices/13e-reward-copies-and-tiers.md)
