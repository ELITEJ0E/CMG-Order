# ADR-034: The CDP picks what an order uses, and the credit follows

**Status:** Accepted. The user decided the approach on 2026-10-30. It is built in slices [13f](../plans/customer-data-platform/archive/midfi-build/slices/13f-cdp-picks-the-copy.md) and [13g](../plans/customer-data-platform/archive/midfi-build/slices/13g-points-offers.md).

**Date:** 2026-10-30

**Refines:** ADR-020 (Direct Attribution first) and slice 11's D4.

## Context

Campaign ROI credits an order to the Campaign Broadcast or Automation run that issued the Voucher copy the order used (slice 11, D4). Until slice 13e a Member held at most one unused copy of a Voucher, so the order's copy left nothing to choose. Since 13e a Wallet can hold several identical copies: some bought in the reward shop, some given by different Campaigns. The mobile app chose which copy to hold, so the app, not anything the customer did, decided which Campaign got the order. Slice 13g adds a points offer: points for completing the profile. It leaves no choice to make: the points belong to the edit that completed the profile. A boost on what orders earn was designed and removed before release (13g, D24): nothing in an order shows the Member chose it.

Copies of one Voucher share its terms and its last day.

## Decision

1. **The CDP decides which copy an order uses, by a fixed rule, and records it.** The credit follows that record. The app names a Voucher, not a copy.
2. **The rule for copies:** copies from a Campaign or an Automation first, the newest issued first; then the rest (the reward shop's), the oldest first. Copies of one Voucher are identical to the Member, so the rule serves attribution only.
3. **A profile offer is credited with completions, not orders** (slice 13g, revised): it buys the Member's details, not a sale. A grant credited by the order that spends its points was considered first and dropped: most Members save their points, so such a Campaign would show almost nothing.
4. **One order is credited to one outreach.** When it used copies from different outreach, the one that went out last gets it.

## Considered options

| Option | Why rejected |
|---|---|
| The app's pick, as before | The same order could be credited to different Campaigns depending on how the app lists the Wallet. |
| The order carries the message it came from (a reference sent with the hold) | No channel gives the app a message to open from yet: SMS carry no link, and push is not built (group H). It can be layered on top later, as an override of this rule. |
| A Voucher of its own for each Campaign | The largest change: one concept split into an Offer and its Vouchers. The Member's tap still decides, and an Automation's runs share a Voucher again. |
| The warehouse decides after the fact (the latest outreach before the order) | The result would disagree with the record: the Wallet would say the bought copy was used, while ROI credits a Campaign. |

## Consequences

- The credit is a convention, not proof that the message caused the order. Holdouts (group G) measure what a Campaign actually added.
- The consumer API holds by `voucher_id` (contract v0.14) and lists a Voucher once, with a count.
