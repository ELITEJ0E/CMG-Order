# Decisions for review

From 2026-10-29, the user asked for the CDP build to be finished without stopping for questions: "Any decision that is mine to make goes into a review log, and you keep going." This is that log. Each entry says what was decided, why, the alternative, and where it lives, so it can be confirmed or reversed. The user went through it on 2026-10-29: see *The user's answers*.

**How to answer:** mark each entry *Confirmed* or *Change: …*. A change usually means a small follow-up slice; where reversing is costly, the entry says so.

## The user's answers (2026-10-29)

Gone through with the user, entry by entry. *Change* entries are follow-up work; each says *Built* once it is, with its commit.

| # | Answer | Follow-up |
|---|---|---|
| R1 | **Change:** the Member's account is the mobile app's only. | *Built* (group A): `403 account_app_only`; consumer contract v0.10. |
| R2 | Confirmed. | — |
| R3 | Confirmed. | — |
| R4 | **Change:** keep the three per-channel consents, but drop the check. The user sees consent as consent to use the personal details given (email and phone), so ticking email with no address is accepted. | *Built* (group A): no `422 email_required`, and the POS's sign-up and offline capture keep email consent without an address. ADR-023, consumer contract v0.10, POS contract v0.6. Email sends will skip Members with no address (no email sender exists yet). |
| R5 | **Change, read as:** no self-service edits in the mini program for now; the Member edits only in the mobile app. Self-edits stay audited as `self_edited` (always channel `app`). | *Built* with R1. |
| R6 | Confirmed. | — |
| R7 | **Change:** drop the Visits endpoint from the consumer API. | *Built* (group A). |
| R8 | Confirmed, **and extended:** a Reward can also be a free menu item that costs points, modelled as a Voucher for a free item (ADR-032 holds). Reward config stays in the CDP. | A third `DiscountType`, a free item, beside amount and percent. Staff pick the item from the **backoffice's (Mini Program Backend's) menu API**, which does not exist yet: a question for that team. POS adds the item and reports its discount (POS contract). **Deferred** (2026-10-30, [slice 13e](./slices/13e-reward-copies-and-tiers.md) D1): a slice of its own once the menu API exists. |
| R9 | **Change:** add a `mobile_app` entitlement. Without it, the CDP refuses `genie-mobile-app` calls, and staff see no Vouchers, Rewards or Campaign Voucher step. SMS Campaigns are unaffected. | *Built* (group B): the `Entitlement` catalogue in genie-auth, the portal's Tenant form, `403 mobile_app_not_entitled` (consumer contract v0.11), and the staff Voucher and Reward pages and the Voucher step gated on it. |
| R11 | Confirmed. | — |
| R12 | **Change:** a Member may hold several unused copies of a Voucher, e.g. three free coffees bought at once. | Drop slice 7's one-unused-copy unique index and `409 reward_already_held`; decide which copy a hold takes (the soonest to expire). Issuing to a Segment keeps one copy per Member per issue. *Built* (group C, [slice 13e](./slices/13e-reward-copies-and-tiers.md)): the index and the code are gone, and the shop gives `unused_copies` (consumer contract v0.13). The hold takes the copy the app names (D4). The user also chose, on 2026-10-30, that a Campaign or Automation gives a copy whatever the Member holds (D2), so no issue skips anyone now. |
| R13 | Confirmed. | — |
| R14 | **Change:** several Rewards may sell one Voucher, at different prices, and a Reward can be limited to some Tiers (e.g. Gold pays 300, everyone else 500). | Drop the unique index; add Tier eligibility to a Reward; the shop lists, and the exchange allows, only the Rewards the Member's Tier qualifies for. *Built* (group C, [slice 13e](./slices/13e-reward-copies-and-tiers.md)): `rewards.tiers`, `409 reward_not_for_tier`, the staff form's *Who can exchange it*. |
| D6′ | Confirmed. | — |
| R15 | **Change:** an order reported after its Member was deleted is linked to the deleted Member, as their earlier orders are (the soft delete keeps the ID), and earns no points. An unknown `member_id` still fails. | *Built* (group D): the ledger never starts earning for a deleted Member; what they earned before still follows its order's refunds and voids. POS contract v0.6. |
| R16 | Confirmed. | — |
| Staging warehouse | **As recommended:** add `uv` and `data-pipeline` to the Dashboard's image, and a Dashboard scheduler to the staging compose. | *Built* (group D): the Dashboard's image carries `uv`, Python 3.12 and `data-pipeline`; staging gains a `sync` worker (the data-sync queue) and a `scheduler`; `infra/staging/README.md`, *The warehouse load*. Checked by building the image and running `sync.cdp` from it against dev (PASS=126). Tell the Dashboard's team. SQL Server sources would also need Microsoft's ODBC driver in the image. |
| Slice 7, D10 | **Not known yet:** how the app's orders reach the CDP stays open, for the app and POS teams. | — |
| Refunds (slice 6, Q5) | **Change:** a refunded order reverses its loyalty: the points it earned are taken back, and points and a Voucher spent on it are given back. Supersedes the 2026-10-28 note that spent points stay spent. | Handle `OrderRefunded` in the ledger and the Wallet; a balance may go negative when the earned points were already spent (say how it shows); the POS contract; a refund step in `fake_pos.py`. *Built* (group E, [slice 06b](./slices/06b-refunds-give-back.md)): points spent on the order come back in the refund's share, all of them on a void, to the lots they came from with their dates (the user's D1 and D2, 2026-10-30); the Voucher copy comes back on a void or a full refund, and its Campaign loses the credit. POS contract v0.7, consumer contract v0.16, and refund steps in the three fakes. |
| PDPA erasure | Soft delete for now (slice 14 as built); erasure, `MemberErased` and a retention period stay open. | — |
| R10, K6 push | **Change:** push is in v1, as a marketing channel. | A fourth consent Channel; device tokens from the Mobile App Backend; FCM/APNs; Campaigns and Automations can send by push. *Built* (group H, `6968857`, [slice 9c](./slices/09c-push.md)): `Channel::Push`, `push_devices` and the devices PUT and DELETE, FCM and APNs gateways, the channel on Broadcasts and Automations with SMS fallback, one cap over both channels, Test Accounts. ADR-035, consumer contract v0.17. |
| Email provider | Not decided. | — |
| Opt-out (ADR-023) | **Change:** an opt-out link in every SMS instead of "Reply STOP", so the first real Broadcast doesn't wait on iSMS's two-way number. | *Changed again by the user and built* (group F, [slice 9b](./slices/09b-opt-out-page.md), ADR-033): no opt-out line in SMS and no STOP; an opt-out page in the CDP, which the mini program opens by posting the Member Token, withdraws every channel. An SMS link to the same page is not built yet. Consumer contract v0.12. |
| Holdouts | **Build into v1.** A holdout share per Campaign, recorded at send; ROI compares the reached group with the held-out one. | *Skipped by the user (2026-11-02):* no holdouts in v1, as ADR-020's 2026-10-29 refinement had it. Campaigns report direct attribution only. |

## Slice 13c — the Member's own account (consumer contract v0.8)

Design: [`slices/13c-member-account-and-reward-shop.md`](./slices/13c-member-account-and-reward-shop.md).

| # | Decision | Why | Alternative | Cost to reverse |
|---|---|---|---|---|
| R1 | Both backends (mini program and app) get the Member's account, points history and Visits. | K2 and K3 name both; the contract listed the mini program's as *not yet*. | App only. | Low: a route middleware. |
| R2 | Each backend records its own channel: the app `app`, the mini program `mini_program`, at sign-up and on self-service changes. | Until now the app's sign-ups were recorded as the mini program's, which M9 and the Segments' join-source split get wrong. | One source, `app`, for both (the goal's wording: "recorded with source app"). | Low. |
| R3 | The Member edits first and last name, email, birthday and gender. Not the phone (K3) or staff notes. | K3; notes are staff's. | Also let them change the phone with a code. | Medium. |
| R4 | Granting email consent with no email on the profile is refused (`422 email_required`). | ADR-023: email is ticked only once one is entered. | Accept it, and skip at send. | Low. |
| R5 | Self-service edits go on the Member's audit trail as `self_edited`, with the channel and fields, and no staff user. | One trail for staff to read (M6). | No audit for self-service edits. | Low. |
| R6 | The points history shows every ledger entry, but not staff's adjustment notes. | Notes are written for staff. | Show the note on adjustments. | Low. |
| R7 | Visits are non-voided orders with what was paid and the points earned; no order lines (the CDP keeps none). | Slice 5, D7. | — | — |

## Slice 13d — the reward shop (consumer contract v0.9)

| # | Decision | Why | Alternative | Cost to reverse |
|---|---|---|---|---|
| R8 | **A Reward is a Voucher sold for points** ([ADR-032](../../../../adr/032-a-reward-is-a-voucher-sold-for-points.md)). Exchanging spends the points at once and puts a copy in the Wallet. | Reuses slice 7's hold-and-use path and keeps rewards out of Campaign ROI. Settles slice 6, D4's open question. | A separate Reward redeemed on its own path; or a free item (needs POS's menu). | High once Tenants use it. |
| R9 | Only the mobile app sells Rewards (`403 rewards_app_only` for the mini program). No mobile-app entitlement exists, so the shop is open once a Reward is active. | Only the app uses Vouchers (slice 7, D1). Slice 6, D4 assumed an entitlement that was never built. | Add a `mobile_app` entitlement in genie-auth and the portal, and gate the shop on it. | Medium: a product in the catalogue, the portal, Keycloak. |
| R11 | Points spent on a Reward whose copy expires unused are not given back. | A spend is final and simple; staff can adjust by hand. | Refund on expiry. | Medium. |
| R12 | A Member cannot buy a Reward while they hold an unused copy of its Voucher (`409 reward_already_held`). | A Wallet holds one unused copy of each Voucher (slice 7, D8). | Allow several copies. | High: slice 7's index. |
| R13 | No stock or per-Member limit on Rewards in v1. | Not asked for. | Stock counts, limits per Member per period. | Low: additive. |
| D6′ | Staff manage Rewards at `/rewards`, beside Vouchers, and only with `vouchers_rewards.manage` (the design said `/loyalty/rewards`, readable with `cdp.view`). | A Reward is a Voucher, and Vouchers' pages need that permission throughout; `/loyalty` is the programme's settings, under `loyalty.configure`. | A read-only list for `cdp.view`. | Low. |
| R14 | One Reward per Voucher. | A Wallet holds one unused copy of a Voucher (R12), so two Rewards of one Voucher would sell the same thing at two prices. | Several Rewards per Voucher (e.g. a member price). | Low: drop a unique index. |

## Follow-ups and the end-to-end walk (2026-10-29)

| # | Decision | Why | Alternative | Cost to reverse |
|---|---|---|---|---|
| R15 | An order POS (or the Mini Program Backend) reports for a Member deleted since is **kept as a Walk-in's**: no Member, no points. An unknown `member_id` still fails as `member_not_found`. | Slice 5's D7 stores every completed order, so sales and outlet figures stay whole; the soft delete (slice 14) means the CDP no longer knows the customer, so nothing is linked or earned. It was `member_not_found`, and the order was lost. | Link it to the deleted Member (kept rows, but earning would need a special case), or keep failing it. | Low. |
| R16 | An SMS left *sending* for over an hour by a worker that died is **failed, not sent again** (`sms:fail-stuck`), with a failure saying the gateway may or may not have sent it. | The gateway may have sent it, and a second marketing SMS is worse than a missing one. Failing it frees the Member's frequency cap and lets the Broadcast finish. | Re-queue it (risks a duplicate), or ask the gateway (iSMS has no lookup the CDP uses). | Low. |

## Open product questions carried from earlier slices

Not decided by this build; each still needs the user, or another team through the user. `pr-readiness.md` lists them as known gaps.

| From | Question | Where it stands |
|---|---|---|
| Slice 7, D10 | The app's orders reach POS through the Mini Program Backend, and POS reports them. Is that the integration? | Assumed. The app cannot report orders itself (`403 events_mini_program_only`); the end-to-end walk used the fake POS. |
| Slice 5 | The POS contract goes to the POS team: Q1, Q3, Q7 and loyalty item 9 are open, Q2 partly answered. | *Draft for review, not frozen* (`contracts/genie-pos-cdp.md`). |
| Slice 8, D11 | Outlet, channel and order-type values are POS IDs (`OUT-12`), shown to staff as codes. | Waits on POS exposing names (contract Q3). |
| Slice 14 | Erasure or anonymisation, `MemberErased` to POS, and a retention period. | Soft delete only. The PDPA policy is the user's to set. |
| Slices 10, 11 | Holdout groups. | Not built. ADR-020 recommends recording holdouts from v1, since a sent Campaign cannot gain one later. |
| Slice 6, Q5 | Refunds: points spent on a refunded order stay spent; a Voucher used on one stays used. | *Answered* on 2026-10-29 (a refund reverses loyalty) and *built* in [slice 06b](./slices/06b-refunds-give-back.md). |
| Slice 9 | A second SMS gateway. | Only iSMS (and the fake) exist. |
| Slice 9b | How a Member who uses neither the mini program nor the app (a POS sign-up) opts out: the SMS link to the opt-out page, or staff recording a withdrawal on request (a change to ADR-023 §4). And whether a mini program Member can opt back in outside the app. | Open, before the first real Broadcast (ADR-033). |
| Handoff | Consumer channels and K1–K6/M9 in v1; the email provider; the deployment model (pool or silo, data residency). | Open. |
| Staging | **How the warehouse load runs on staging.** Segments, Campaigns to a Segment, ROI and the analytics need `raw_cdp` and the `cdp` marts. The design has the Dashboard's scheduled Sync run them (`sync.batch` runs the CDP step), but the Dashboard's staging image has no `uv` or `data-pipeline`, and staging runs no Dashboard scheduler. | *Built* in `ac8da1f`, as recommended: the Dashboard's image bakes in `uv` and `data-pipeline`, and the staging compose runs its `sync` worker and `scheduler` (`sync:tenants` each night at 03:00), with dlt's credentials from `data-pipeline/.dlt/secrets.staging.toml` ([`infra/staging/README.md`](../../../../../infra/staging/README.md), *The warehouse load*). |

## Deferred

| # | What | Why | What it needs |
|---|---|---|---|
| R10 | **K6, push notifications**, is not in v1. | Needs device tokens, a provider (FCM/APNs) and consent for a new channel; none exist in the app or the CDP. SMS covers Campaigns and Automations. | A product call on whether push is a marketing channel (consent) or service-only; the app's push setup. |
