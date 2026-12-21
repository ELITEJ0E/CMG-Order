# CDP: product decisions

Business rules for the CDP that product owns. Each entry says what the rule is today, why, the other way, and where it stands. A rule product settles here becomes a decision; an ADR or a HITL answer links back to it. Screen differences from the prototype are in [deviations.md](./deviations.md); this file holds the business logic behind them.

## PD-1. What a Voucher's Total Cap counts

- **Status:** raised 2026-12-10; waiting for product. The build keeps today's rule.
- **Today** (ADR-041 §4): the Total Cap counts copies given out, across every Campaign, Automation and Reward.
  - A Campaign that would go past it doesn't start.
  - An Automation gives copies while any are left, skips the rest of its Members, and emails the Tenant's alert addresses.
  - A Reward past it shows as sold out.
- **Prototype v1.1** (`voucher-builder.html:292`): "Most uses across all members. The voucher pauses when it is reached."
- **Why today's rule:** a Member is never given a copy that can't be used. Under v1.1's rule, Members who already hold copies would be refused at checkout once the cap is reached, and the Wallet would show Vouchers that no longer work.
- **The other way:** count uses (completed orders that used a copy); at the cap, refuse new holds and pause the Voucher. Campaigns and Automations then give copies with no limit.
- **Affects:** `App\Customer\Vouchers\Voucher::copiesLeft`, the Campaign and Automation issue paths, `VoucherHolds`, and deviations.md "Voucher Limits: Total Cap".

## PD-2. Where a Voucher can be used ("Usable at")

- **Status:** raised 2026-12-10; the build draws the middle way (below) until product decides.
- **Today:** Vouchers are used only in the mobile app (POS contract v0.5; consumer contract §3.5). The POS and the mini program take none, and the suite has no Kiosk.
- **Prototype v1.1** (`voucher-builder.html:276`): a "Usable at" choice of POS, Kiosk and Mobile App, and Review's "Order Types and Usable at".
- **Middle way (built):** v1.1's Usable at section, reading "Mobile App", fixed, as Who Can Use It read "All members" before it had a choice.
- **The other way:** Vouchers at the POS counter or in the mini program. This brings back the POS checkout calls withdrawn in POS contract v0.5 (validate, reserve, release), or adds Vouchers to the mini program's contract. Then "Usable at" becomes a real choice that the CDP checks when a copy is held.
- **Affects:** the POS and mini program contracts, `VoucherHolds`, and deviations.md "Voucher builder: Eligibility".

## PD-3. Whether a Cash Voucher is also a payment type

- **Status:** raised 2026-12-10, after the user asked about it. The build keeps today's rule.
- **Today** (ADR-041 §2 and §7, POS contract v0.9): a Cash Voucher is a voucher type, and on the order it is also a payment. It pays the amount due after tax, beside cash, card and e-wallet, and the POS reports it as a `cash_voucher` payment naming its reservation. It doesn't lower Net Sales: the bill is paid in full, and Campaign ROI counts what it paid as a cost.
- **Why:** it sits after tax, where payments sit. A discount sits before tax and lowers the price.
- **The other way:** record it as an after-tax deduction, not a payment. The order's payments would then add up to less than the bill, Net Sales would need a rule for it, and the POS contract's `cash_voucher` payment would go.
- **Affects:** the POS contract §4.2, `cash_voucher_paid` on Orders, Campaign ROI, and points on what a Cash Voucher paid (the Tenant setting, ADR-041 §8).

## PD-4. Whether a Campaign's message reaches Members its Voucher left out

- **Status:** raised 2026-12-10; the build keeps today's rule (send it) until product decides.
- **Today:** `SendBroadcast` sends a Campaign's message to its whole audience. Members the issue left out (outside the Voucher's Who Can Use It, or at their Copies per Member) get the message but no copy. An Automation sends them nothing: they are in `skipped`.
- **Prototype v1.1:** doesn't say.
- **The other way:** leave them out of the message too, since it usually promotes a Voucher they can't use, and a "View voucher" button leads nowhere. The Campaign's sent count would then be lower than its audience.
- **Affects:** `SendBroadcast`, `Outreach`, the Campaign page's sent and skipped counts, ADR-041 §4.
