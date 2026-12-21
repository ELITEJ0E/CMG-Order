# Slice 13e — Several copies of a Reward, and Rewards by Tier (review-log group C)

**Outcome:**
- **A Member can buy a Reward again while they still hold an unused copy of its Voucher,** for example three free coffees bought at once (R12). Each exchange spends the points and adds one more copy to the Wallet.
- **Several Rewards can sell one Voucher at different prices, and a Reward can be limited to some Tiers** (R14). For example, Gold pays 300 points and every other Tier pays 500. The shop lists only the Rewards open to the Member's Tier, and an exchange of any other Reward is refused.
- **A Campaign Broadcast or an Automation run gives every Member in its audience a copy, whatever they already hold** (D2). No one is skipped as *already held* any more. A later Broadcast of the same Campaign still skips the Members an earlier one gave its Voucher (slice 10b, D5), since that rule is about the Campaign, not the Wallet.

*Status: designed and built 2026-10-30; see* Result *below. The review log's answers (2026-10-29) decided R12 and R14. On 2026-10-30 the user chose to defer R8 (D1). They first chose to keep the skip, then changed it before the build began: "campaign adding voucher to members should not affected by how many voucher they already owned" (D2).*

## Decisions (with the user)

| # | Question | Decision |
|---|---|---|
| D1 | The free-item Voucher (R8) | **Deferred to a slice of its own.** Staff would pick the item from the backoffice's (Mini Program Backend's) menu API, which does not exist yet. POS would also have to add the item and report its discount, which the POS contract does not cover yet. ADR-032 holds: a free item will be a third `DiscountType`. |
| D2 | Issues to a Segment once several copies are allowed | **No one is skipped.** A Campaign Broadcast or an Automation run puts a copy in each of its Members' Wallets, however many unused copies they hold, and however they got them: a Member who just bought the Voucher with points still gets the Campaign's copy. A yearly birthday Automation gives a new copy each year, beside any left unused. Slice 10b's D5 is unchanged: a Campaign's later Broadcast skips Members an earlier Broadcast of it gave its Voucher. |

## Decisions on the design (proposed)

| # | Question | Proposal |
|---|---|---|
| D3 | `already_held` | **Kept for past issues, 0 from now on.** The index `member_vouchers_one_unused` goes, and `VoucherWallets::issue()` inserts a copy for every live Member. The column stays, because the issues made before 13e did skip Members, and their counts stay true. The Voucher page and a Broadcast's page show *Already held* only for an issue that skipped someone. Slice 7's D8 is superseded. |
| D4 | Which copy a hold takes | *Superseded by [slice 13f](./13f-cdp-picks-the-copy.md): the app holds a Voucher, and the CDP picks the copy.* **The one the app names, as now.** The app holds by `member_voucher_id`, and the Wallet lists every unused copy, soonest to expire first, then the oldest issued. Copies of one Voucher share its terms and its last day, so any one of them does the same. The app may show them grouped by `voucher_id`, with a count. The CDP does not pick a copy, because a hold must name the copy it holds. |
| D5 | The shop's `held` flag | **It becomes `unused_copies`, a count.** "Held" read as "use it first", which no longer applies, and the count lets the app say "you have 2". Consumer contract v0.13. The only callers are the fakes, so the rename breaks nothing deployed. |
| D6 | `409 reward_already_held` | **Gone.** An exchange adds a copy whatever the Wallet holds. |
| D7 | Several Rewards per Voucher | **The unique index on `rewards (tenant_id, voucher_id)` goes.** Each Reward keeps its own Voucher Issue (`reward:{id}`), so each still counts its own exchanges and uses. Staff can offer a Voucher that is already a Reward. Campaign ROI reads only `campaign:` and `automation-run:` issue keys, so it is unaffected. |
| D8 | How a Reward is limited to Tiers | **`rewards.tiers`: a list of Tier codes, or null for every Member.** The Member's Tier is the one their standing shows (`MemberStanding`), which the programme always gives while it is on. The shop lists only Rewards open to it. An exchange of any other Reward is refused with **`409 reward_not_for_tier`**, which happens only when the Member's Tier changed after the shop was listed. |
| D9 | A Tier the programme no longer has | **A Reward can still list it, and that code matches no one.** Staff edit a programme's Tiers on another page, and refusing that edit because a Reward names a Tier would couple the two pages. The staff list marks a Reward whose Tiers all left the programme as *No current Tier*. Its form shows a removed code as removed, and saving it requires current Tiers only. |
| D10 | The staff form | **"Who can exchange it": *Every Member*, or *Only these Tiers*,** with a checkbox for each of the programme's Tiers, and at least one ticked. The Voucher list includes Vouchers that are already a Reward. The Rewards list shows each Reward's Tiers. While the programme is off, the form offers *Every Member* only, and keeps any Tiers already saved. |
| D11 | Overlapping prices | **Staff's to arrange.** If a Gold Member qualifies for both a 300-point and a 500-point Reward of one Voucher, the shop lists both, cheapest first, and the Member picks. To show Gold only the 300 one, staff limit the 500 one to the other Tiers. The form's help text says so. |

## Pieces

| Piece | What |
|---|---|
| Migration (`customer`) | Drop `member_vouchers_one_unused` and the unique index on `rewards (tenant_id, voucher_id)`, and keep a plain index for the foreign key. Add `rewards.tiers` (jsonb, nullable). `down()` restores both indexes, and fails if the data now breaks them. |
| `VoucherWallets::issue()` | `insertOrIgnore` becomes `insert`: every live Member gets a copy, and `already_held` is 0. |
| `VoucherWallets::addCopy()`, `ExchangeReward` | No unused-copy check, and no catch of a unique violation. The exchange checks the Member's Tier (D8). |
| `Reward` | `tiers` cast to an array. `isFor(Tier $tier)`: true when `tiers` is null or lists the code. |
| `RewardShop`, `ShopReward` | Rewards filtered by the Member's Tier; `unusedCopies` per Voucher (a count grouped by `voucher_id`). |
| Consumer API | `ShopRewardResource` gains `unused_copies` and loses `held`. `RewardsController`'s docs: no `reward_already_held`, add `reward_not_for_tier`. Re-export `openapi.json`. |
| Staff | `SaveRewardRequest` (`tiers`: null, or distinct codes of the current programme's Tiers, at least one); `RewardsController` (`offerable()` keeps Vouchers that are Rewards; `row()` gives the Tiers and whether any is current; the form gets the programme's Tiers); `Rewards/Edit.vue`, `Rewards/Index.vue`, `types/cdp.ts`. |
| Staff pages | `Vouchers/Edit.vue` and `Campaigns/Broadcasts/Show.vue` show *Already held* only when it is above 0. |
| `RewardSeeder` | Adds a second Reward of the same Voucher, limited to the top Tier, so dev shows both. |
| Fake mobile app | Exchanging again succeeds, and `unused_copies` is 2. The new Member is on the first Tier, so the top-Tier Reward is not in their shop, and exchanging it gives `409 reward_not_for_tier`. |
| Warehouse | None. `rewards` is not loaded, and `member_vouchers` loads no status. |

## Docs

- Consumer contract **v0.13**: §3.7 (several copies, `unused_copies`, Rewards by Tier, `409 reward_not_for_tier`) and §4 (the codes).
- **ADR-032:** a *Refinement* section. A Wallet may hold several unused copies of a Voucher, bought with points or issued. Several Rewards may sell one Voucher, each limited to Tiers. The free item stays planned.
- `slices/07-vouchers.md` D8 and `13c-member-account-and-reward-shop.md` R12 and R14: notes that 13e supersedes them.
- `apps/cdp/CONTEXT.md`: *Voucher Issue*, *Reward*, *Wallet*.
- `decisions-for-review.md` (R8 deferred; R12 and R14 built as group C), `pr-readiness.md`, `handoff.md`.

## Verification

- **Pest:**
  - a Member can exchange a Reward twice, holds two unused copies, and can hold and use each one;
  - an issue to a Segment gives a copy to a Member who holds an unused copy, whether it came from a Reward or an earlier issue, and records `already_held` as 0;
  - a Campaign's second Broadcast still skips the Members its first gave the Voucher (slice 10b, D5);
  - two Rewards of one Voucher sell at their own prices, and each counts its own exchanges;
  - the shop lists a Tier-limited Reward only to Members on those Tiers, with `unused_copies`;
  - an exchange of a Reward not open to the Member's Tier gives `409 reward_not_for_tier`;
  - staff save a Reward for every Member or for some Tiers, and cannot save an empty list or a code the programme does not have;
  - a Reward whose Tiers all left the programme shows *No current Tier*, and no one can buy it;
  - `ContractTest` matches the re-exported spec.
- **Scripts:** `fake_mobile_app.py` with its new steps.
- **Browser (Tenant 3, 390 px and desktop):** create a top-Tier Reward of a Voucher that is already a Reward, and see both on the list with their Tiers.
- **Baseline:** the `apps/cdp` row (645 pass, 1 skipped), with Pint, `types:check` and `lint:check`.

## Not in this slice

- The free-item Voucher (R8; D1).
- Stock counts and per-Member limits on Rewards (R13: not in v1).

## Result (2026-10-30)

**Built as designed, except for the differences below.**

**Checked:**
- **Pest:** `apps/cdp` has 650 passing tests and 1 skipped (it was 645 and 1). Pint, `types:check` and `lint:check` are clean.
  - New tests: several copies held each on its own order, several Rewards of one Voucher, the shop and the exchange by Tier, a Tier left out of the programme, and the staff form's Tiers.
  - Changed tests: slice 10's Campaign test now gives the Member who holds a copy another one (`issued` 3, `already_held` 0).
- **`fake_mobile_app.py`** passes every step, its new ones included:
  - a second exchange adds a copy, and `unused_copies` is 2;
  - the top-Tier Reward is not in a new Member's shop, and exchanging it is `409 reward_not_for_tier`.
- **The dev database** was migrated forward.
- **Browser (Hungry House's owner, desktop and 390 px):**
  - The seeded Voucher, already a Reward twice, was offered again at 15 points for Gold, as *RM3 off, Gold price (browser check)*, Reward 3.
  - Ticking *Only these Tiers* with no Tier gave the error, and the list shows each Reward's *Who*.
  - Neither page scrolls sideways at 390 px.

**Differences from the design:**
- **D10:** the form offers the programme's Tiers even while the programme is off. Every programme has Tiers, the unsaved defaults included, so there was no reason to hide them. The shop is closed while the programme is off anyway.
- **`VoucherSeeder`** now issues only to Members without an unused copy of its Voucher. Since D2, each run of `fake_mobile_app.py` would otherwise have added a copy to every Hungry House Member's Wallet. This is a seeder's choice; issues themselves skip no one.
- **`RewardSeeder`** reuses the Voucher of the Reward on sale when only the top-Tier Reward is missing, so dev never has two Rewards of the same name on sale. Its last line names the top-Tier Reward's ID, which the fake mobile app reads.
- **The consumer spec's `info.version`** was still `0.9.0` from slice 13d. Groups A and B and slice 9b had not bumped it. It is `0.13.0` now (`config/scramble-consumer.php`), and its Rewards summary mentions Tiers and several copies.
- **`apps/cdp/CONTEXT.md`'s *Reward*** still said no mobile-app entitlement existed. That was out of date since group B, and it now names the `mobile_app` entitlement.

**Not done:** `fake_pos.py`, `fake_mini_program.py` and `sso_smoke.py` were not re-run. 13e touches none of their paths. The handoff's last step re-runs all four scripts before the PR.

