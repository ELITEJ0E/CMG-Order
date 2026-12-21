# Slices 13c and 13d — The Member's own account, and the reward shop

**Status: designed 2026-10-29 without the user, under their instruction to finish the build on their own ("Any decision that is mine to make goes into a review log, and you keep going").** Each decision below that is the user's is listed in [`decisions-for-review.md`](../decisions-for-review.md), with the alternative.

These are the last pieces of [slice 13](../04-slices.md), the Consumer API. Already built: Sign-in with a code and a Member Token (v0.5, ADR-030), points-to-cash (13b, v0.6, ADR-031), completed mini program orders as POS Events (ADR-029), and Vouchers in the app's Wallet (slice 7, v0.7).

- **13c (contract v0.8):** the signed-in Member's own account through either backend: their profile, consent and loyalty standing (K2, K3), their points history and their Visits (K2). The mobile app's sign-ups are recorded as the app's (M9).
- **13d (contract v0.9):** the reward shop (K4, L4): staff offer Vouchers for points, and the Member exchanges points for one in the app, which puts a copy in their Wallet.

**Not built: K6, push notifications** (decision R10).

## What K1–K6 and M9 still needed

| Requirement | State before 13c | In 13c / 13d |
|---|---|---|
| K1 phone + OTP sign-in | Built (v0.5) | — |
| K2 points balance, tier, rewards, voucher wallet, visit history | Standing only at Sign-in; Wallet (app) | 13c: the account, points history, Visits. 13d: the rewards |
| K3 own profile and consent per channel, source "app" | — | 13c |
| K4 points for rewards, as Vouchers in the Wallet | Points-to-cash only | 13d |
| K5 orders to POS | Built (ADR-029; slice 7, D10) | — |
| K6 push | — | Deferred (R10) |
| M9 joining: POS, QR to the mini program, app sign-up | POS and Sign-in; every Sign-in recorded as `mini_program` | 13c: the app's Sign-in is recorded as `app` (R2). The QR code is the mini program's: it opens Sign-in with the outlet, which the API takes already |

## Decisions (made 2026-10-29; each R is in the review log)

| # | Question | Decision |
|---|---|---|
| R1 | Which client gets the account | **Both backends.** K2 and K3 name the mini program and the app alike, and the contract's §5 listed "a Member's profile or points history in the mini program" as *not yet*. Vouchers and the reward shop stay the app's (slice 7, D1). |
| R2 | The source a backend records | **Its own channel.** The mobile app's backend records `app`, the mini program's `mini_program`: on a Sign-in that signs a phone up (the join source and the consent's source) and on every self-service change (K3, M5). Until now the app's sign-ups were recorded as the mini program's. |
| R3 | What the Member edits | **First and last name, email, birthday and gender.** Not the phone (K3: only staff change it), and not the staff's notes, which the Member never sees. A field left out is unchanged; `null` clears it. |
| R4 | Email consent with no email | **Refused** (`422 email_required`), as the mini program ticks email only once one is entered (ADR-023). Clearing the email leaves the consent as it is: a send needs an address anyway. |
| R5 | Audit of self-service edits | **On the Member's audit trail, as `self_edited`, with the channel and the fields changed**, and no staff user. `member_audits.user_id` becomes nullable for it. Consent changes are audited by their own history (M5), as at the POS. |
| R6 | Points history | **Every Points Ledger entry, newest first, 20 a page with a cursor:** its kind, points, the balance after it, the order it came from, and when. Staff's adjustment notes are not shown: they are written for staff. |
| R7 | Visits | **The Member's orders that were not voided, newest first, 20 a page with a cursor:** the order ID, outlet, channel, order type, business date, what was paid and refunded, and the points it earned net of changes. No order lines: the CDP keeps none (slice 5, D7). |
| R8 | What a Reward is (slice 6, D4's open question) | **A Voucher offered for points.** Staff pick one of the Tenant's Vouchers and set its price in points. Exchanging spends the points at once and puts a copy of the Voucher in the Member's Wallet, which the app then uses like any other (slice 7). The Voucher's own terms (valid dates, minimum spend, outlets) apply to the copy. See [ADR-032](../../../../../adr/032-a-reward-is-a-voucher-sold-for-points.md). |
| R9 | Who sells Rewards | **Only the mobile app**, since only it uses Vouchers (slice 7, D1): the shop's endpoints are refused to the mini program (`403 rewards_app_only`). The loyalty programme must be on. **No mobile-app entitlement exists yet** (slice 6, D4 assumed one): a Tenant's shop is open once staff activate a Reward. |
| R10 | Push notifications (K6) | **Deferred**, not in v1. It needs device tokens, a provider (FCM/APNs) and consent for a new channel, none of which the app or the CDP have; SMS covers Campaigns and Automations. |
| R11 | Points spent on a Reward that is never used | **Not given back.** The copy expires with its Voucher, like any other. Staff can adjust points by hand. |
| R12 | A Reward the Member still holds | **Refused while an unused copy of its Voucher is in their Wallet** (`409 reward_already_held`): a Wallet holds one unused copy of each Voucher (slice 7, D8). *Superseded by [slice 13e](./13e-reward-copies-and-tiers.md): each exchange adds a copy.* |
| R13 | Stock and limits | **None in v1:** no stock count, no limit per Member beyond R12. |

## Decisions on the design

| # | Question | Decision |
|---|---|---|
| D1 | Where the code lives | `App\Customer\Members\SelfService` (profile and consent), `App\Customer\Loyalty` (history), `App\Customer\Rewards` (the shop, its staff pages and the exchange). The consumer controllers stay in `App\Customer\Consumer\Http`. |
| D2 | The account's shape | `GET /members/{member_id}` answers `{ member_id, phone, first_name, last_name, email, birthday, gender, joined_at, consent: { sms, email, whatsapp }, standing }`. `standing` is the same object Sign-in answers (`MemberResource`), so the two never drift. The phone is the Member's own, proven at Sign-in; it is in E.164. |
| D3 | Writes | `PATCH /members/{member_id}` (the profile, R3) and `PUT /members/{member_id}/consent` (some or all of `sms`, `email`, `whatsapp`; a channel whose value does not change adds no row). Both answer the account. They are idempotent by nature, so they take no `Idempotency-Key`, as `DELETE`s do not. |
| D4 | The ledger link for an exchange | The exchange is a `redeem` entry, linked to the copy by a new `point_entries.member_voucher_id`. Every mart that counts points spent (`cdp_member_points_daily`, `cdp_points_daily`) then counts it with no change. The CDP's dlt source does not load the new column (not needed yet). |
| D5 | The Voucher Issue for a Reward | One `voucher_issues` row per Reward, keyed `reward:{reward_id}`, created on the first exchange; each exchange adds a copy to it and counts it. Campaign ROI parses only `campaign:` and `automation-run:` keys, so Rewards are never credited to a Campaign. |
| D6 | Staff pages | *Loyalty › Rewards* at `/loyalty/rewards`, for `vouchers_rewards.manage`: list, add (a Voucher that can still be issued, a points price, optional name and description shown in the app, defaulting to the Voucher's), edit the price and text, and turn it on or off. Each lists how many were exchanged. Readable with `cdp.view`. |
| D7 | The exchange | `POST /rewards/{reward_id}/exchanges { member_id }`, app only, idempotent. In one transaction: lock the Member's points; check the programme is on, the Reward is active, its Voucher can be issued, no unused copy is held (R12) and the points are available; post the `redeem` entry; insert the copy under the Reward's issue. `201` answers the exchange: `exchange_id` (the entry), `reward_id`, `points`, the `member_voucher_id` and the Member's new standing. |
| D8 | The shop | `GET /rewards?member_id=` lists the active Rewards whose Voucher can still be issued, cheapest first, each with its Voucher's terms (as the Wallet gives them), `points`, and, for the Member, `affordable` and `held` (R12). |

## Pieces

| Piece | What |
|---|---|
| 13c migrations (`customer`) | `member_audits.user_id` nullable. No new table. |
| 13c enums | `JoinSource::App` and `ConsentSource::App`; `SignUpOrigin::forClient()`; `AuditAction::SelfEdited`. |
| 13c `SelfService` | `updateProfile(Member, array, Channel source)` and `setConsent(Member, array, source)`, each in a `CustomerDatabase` transaction. |
| 13c HTTP | `AccountController` (show, update, consent), `PointsHistoryController`, `VisitsController`; requests and resources; Scramble groups. |
| 13c staff UI | The Member profile's labels for `app` (join and consent) and the `self_edited` audit. |
| 13d migration (`customer`) | `rewards` (tenant, voucher, name, description, points, active, timestamps); `point_entries.member_voucher_id`. |
| 13d `Rewards` | `Reward` model, `RewardShop` (list for a Member), `ExchangeReward`; staff `RewardsController` and a Vue page. |
| Contract | v0.8, then v0.9: §3.6 the account, §3.7 the reward shop, the errors, §5. The OpenAPI file re-exported. |
| Fake scripts | `fake_mini_program.py`: the account, a profile edit, consent off and on, the points history and Visits. `fake_mobile_app.py`: its sign-up recorded as `app`, and the reward shop (an exchange, the copy in the Wallet, `reward_already_held`). |
| Docs | `01-product.md` K2–K4, K6, M9; `04-slices.md` row 13; `00-status.md`; `apps/cdp/CONTEXT.md` (*Reward*, *Self-service*); `handoff.md`; ADR-032. |

## Verification

- Pest: each endpoint, both clients, deleted Members (`member_not_found`), the audit, R4, R12, the exchange's races (two exchanges, an exchange during a points-to-cash hold), the staff pages' permissions.
- `ContractTest` with the re-exported spec. The baseline table in `handoff.md`.
- The fake mini program, the fake mobile app, the fake POS and `sso_smoke.py`.

## Not in this slice

- K6, push (R10). A "delete my account" call (slice 14, D1). Stock and per-Member limits on Rewards (R13). Changing the phone in the app (K3). A Reward that is not a Voucher (a free item, merchandise).

## Result — 13c (2026-10-29)

Built as designed (R1–R7, D1–D3). Consumer contract **v0.8** (§3.6), spec re-exported at `0.8.0`.

- **Endpoints** (`AccountController`, *Account* in the spec, both clients): `GET` and `PATCH /members/{member_id}`, `PUT /members/{member_id}/consent`, `GET /members/{member_id}/points` and `/visits` (cursor pages of 20, `meta.next_cursor`). Validation errors are `400 invalid_request`, as everywhere in the API.
- **`ConsumerClient`** (`App\Customer\Consumer`) names the two backends and maps each to its channel; Sign-in takes it, so a phone the app signs up joins as `app` (`JoinSource::App`, `ConsentSource::App`).
- **`SelfService`** (`App\Customer\Members`) saves the edit and its `self_edited` audit (`member_audits.user_id` is nullable now), and the consent per channel, locking the Member so two changes at once cannot both add a row.
- **Visits** carry `points_earned` (earn and order changes, net) and `points_spent`, selected with the page in one query.
- **Staff UI:** the profile labels the `app` join and consent sources, and the audit trail shows "The Member edited … in the app / mini program".

**Found and fixed on the way:**
- **The Wallet answered `500` for a `member_id` that is not a UUID** (a Postgres cast error). `SignedInMember::find()` now resolves the path's Member for the account and the Wallet alike: `404 member_not_found`.
- **`VoucherSeeder` had been broken since slice 10**, which changed `VoucherWallets::issue()` to take an `IssueSource`; so `fake_mobile_app.py` failed at its seeding step. It now issues with `IssueSource::seeded()`, a fresh key per run.
- **`fake_mini_program.py`'s release step needed 100 points left** after points-to-cash spent 100, which depended on Hungry House's earning rate. Its first order is now RM216.10.
- The contract's §5 still listed "a real SMS sender for the codes", built in slice 9.

**Checks:** `apps/cdp` 600 pass and 1 skipped (was 581; 19 new), run serially; Pint, `types:check` and `lint:check` clean. `fake_mini_program.py` (now with the account), `fake_mobile_app.py` and `fake_pos.py` pass.

## Result — 13d (2026-10-29)

Built as designed (R8, R9, R11–R13, D4, D5, D7, D8), with the deviations below. Consumer contract **v0.9** (§3.7), spec re-exported at `0.9.0`. ADR-032 stays *Proposed* until the user confirms it.

- **`App\Customer\Rewards`:** `Reward` (one per Voucher: `rewards` is unique on `(tenant_id, voucher_id)`, since a Wallet holds one unused copy of a Voucher however it got there, so two Rewards of one Voucher would sell the same thing), `RewardShop` (the Rewards on sale, cheapest first, with `affordable` and `held`; empty while the programme is off) and `ExchangeReward`.
- **The exchange, in one transaction:** lock the Member's points (as points-to-cash and Voucher holds do, so a deletion waits and two spends cannot take the same points), re-check the Member is live, check the programme is on, lock the Reward and its Voucher (so it is not ended mid-exchange, as a Campaign issue locks it), refuse an unused copy (`reward_already_held`) or too few points (`insufficient_points`, net of points-to-cash holds), then `VoucherWallets::addCopy()` puts the copy under the Reward's running issue (`reward:{id}`, created with the first exchange, `members` and `issued` counting exchanges) and `PointsLedger::exchange()` posts the `redeem` entry with the new `point_entries.member_voucher_id`. A Campaign's copy inserted at the same moment fails the one-unused-copy index and answers `reward_already_held`.
- **Consumer API** (`RewardsController`, *Rewards* in the spec, app only, `403 rewards_app_only`): `GET /rewards?member_id=` and `POST /rewards/{reward_id}/exchanges`, which answers `201` with `exchange_id`, `points`, `member_voucher_id`, `exchanged_at` and the Member's standing. A Reward taken off sale, or whose Voucher ended or expired, is `409 reward_unavailable`. The points history gives each entry its `member_voucher_id`.
- **Staff:** *Rewards* in the nav, at `/rewards`: the list (state, Voucher and its terms, price, exchanged, used) and a page to add one (an issuable Voucher not yet a Reward; name and description default to the Voucher's) or change its price, text and whether it is offered. The Voucher's page lists the Reward's issue as *Reward*.
- **Dev data:** `RewardSeeder` offers an RM3-off Voucher for 20 points to Hungry House; `fake_mobile_app.py` runs it, earns on an RM100 app order, exchanges, finds the copy in the Wallet and the `redeem` entry in the history, and is refused a second exchange.
- **Warehouse:** no change. `stg_cdp__voucher_issues` parses only `campaign:` and `automation-run:` keys, so a `reward:` issue has neither and `int_cdp_outreach` leaves it out; the marts count the `redeem` entry as points spent. The CDP's dlt source does not load `member_voucher_id` (D4). Not unit-tested in dbt: the staging model reads through `cdp_optional_source`, which checks for the real raw table.

**Deviations from the design:**
- **D6: the staff page is `/rewards`, not `/loyalty/rewards`, and every route needs `vouchers_rewards.manage`,** not `cdp.view` to read. Rewards are Vouchers, whose pages need that permission throughout; `/loyalty` is the programme's settings, under `loyalty.configure`. In the review log.
- **One Reward per Voucher** (above), not in the design. *Superseded by [slice 13e](./13e-reward-copies-and-tiers.md): several Rewards may sell one Voucher, each limited to Tiers.*
- **`reward_unavailable`**, a code the design did not name, for a Reward off sale or a Voucher ended or expired.

**Checks:** `apps/cdp` 627 pass and 1 skipped (was 600; 27 new: 14 consumer, 13 staff), run serially; Pint, `types:check` and `lint:check` clean. `fake_mobile_app.py` (now with the reward shop) passes against the dev stack.

**Follow-ups:** none blocking. Stock, per-Member limits and Rewards that are not Vouchers stay out (R13).
