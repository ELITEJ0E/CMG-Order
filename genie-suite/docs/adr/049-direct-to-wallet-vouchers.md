# ADR-049: A Direct to Wallet Voucher is every eligible Member's until paused, its copy made at the hold

**Status:** Accepted. The user chose to build Direct to Wallet as CDP prototype v1.1 has it on 2026-12-10 (voucher builder plan, C6: "build both, as v1.1 has them"); built in slice V11 the same day.

**Date:** 2026-12-10

**Refines:** [ADR-041](041-discount-and-cash-vouchers.md) §3 (a paused Voucher's copies), §4 (caps) and §5 (validity), and [ADR-034](034-the-cdp-picks-what-an-order-uses.md) (the CDP picks the copy a hold takes).

## Context

Until now a Member has a Voucher only once something gives them a copy: a Campaign, an Automation, a Reward exchanged for points, a tier's or a referral's reward. Prototype v1.1's builder has a fourth way, **Direct to Wallet** (`voucher-builder.html` `distBody`: "Goes straight into eligible members' wallets"), its "Member offer": every Member it is for has it, and it applies by itself at the app's checkout, with nothing to claim (`voucher-data.js:40`). Its Valid For is Until Paused or Fixed Dates, not a count from issue, as nothing is issued to count from.

Giving every eligible Member a copy up front would write a row per Member, again for each Member who joins a tier or Segment later, and take rows away from those who leave. Who Can Use It (V3) already decides, at each hold and Wallet listing, who a Voucher is for now.

## Decision

1. **How Members get it is stored** on the Voucher: `distribution` is `catalogue` (given out by Campaigns, Automations, Rewards, tiers and referrals, as before) or `wallet`. Redeem with Points stays `catalogue`: its Reward is its own record. It is a term, fixed with the rest.
2. **A Direct to Wallet Voucher is in the Wallet of every Member it is for** (Who Can Use It, as they are now), while it is active, from its first day to its last, or with no last day (**Until Paused**, a validity of its own). A Member who has left Who Can Use It but holds a copy still sees it listed, as `member_not_eligible`, as for a catalogue Voucher; one who holds none does not. Nothing gives it out: it is never issuable, so no Campaign, Automation, Reward, tier or referral can name it, and a draft something names cannot become one. A banner or pop-up may open it.
3. **Its copy is made at the hold.** When the app holds it on an order, the CDP holds the Member's free copy; else, while the Voucher has copies left under its total cap, makes one, under the Voucher's one running Offer Issue (`wallet:{id}`), and holds it; else takes the copy held on the Member's other order, which that order lets go, as for any Voucher (ADR-034). A Member with no copy at all once the cap is used up is refused (`voucher_sold_out`). It is held once per order: holding it again on the order makes no second copy. From then on the copy is a copy like any other: the order's completion uses it, a void gives it back.
4. **"Issued" means copies made.** Vouchers Issued and the total cap count the copies made at holds, about the uses plus abandoned carts. A direct Voucher has no Use Rate and no Outstanding, as v1.1 shows none for a Member offer. It has no copies per Member: its uses per Member limit a Member. A Member who holds no copy once the total cap is used up is refused (`voucher_sold_out`), with no alert email; Home's near-cap notice covers it.
5. **Pausing takes it out of Wallets.** Paused, it is not listed and cannot be held, even a copy the Member holds (`voucher_paused`); a hold made before the pause still completes. Resuming brings it back. Ended is as for every Voucher.
6. **Its terms are fixed once it is in Wallets:** created, and its first day come, whether or not a copy was made, as a Member may have seen it. Before then, a Scheduled one still changes.
7. **Its stage** is Running from its first day, never Ready: nothing else needs to give it.

## Considered options

| Option | Why not |
|---|---|
| Issue a copy to every eligible Member when it starts | A row per Member up front, and again as Members join or leave its tiers and Segments; V3 already checks eligibility at each hold |
| Fixed Dates with no last day for Until Paused | A draft without its last day yet would read as Until Paused; a validity of its own says what was chosen |
| A paused direct Voucher's copies still usable, as for other Vouchers | v1.1 takes it out of Wallets until resumed; a copy made at a hold would otherwise behave unlike the Voucher the Member sees |
| Lock its terms only at the first copy made | Members see it in their Wallets from its first day, before any order holds it |

## Consequences

- The consumer contract v0.25: the Wallet lists a direct Voucher with `direct: true`, `copies` possibly 0 and `valid_until` possibly `null`; a hold makes the copy; `409 voucher_paused` and `409 voucher_sold_out`. The Mobile App Backend must offer such a Voucher at checkout with nothing to claim.
- `member_vouchers.expires_on` may be `null` for a copy of an Until Paused Voucher.
- The Voucher pages show Distribution "Direct to Wallet" / "Every eligible member has it", with Use Rate and Outstanding as a dash.
