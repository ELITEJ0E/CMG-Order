# Slice 7 — Vouchers (created in the CDP, redeemed in the mobile app)

**Outcome:**
- Staff with `vouchers_rewards.manage` create a Voucher: a bill-level discount with its conditions. They then issue it to a Segment, and each of the Segment's Members gets one in their wallet.
- **Only mobile app users redeem Vouchers** (the user, 2026-10-28: "cdp user can create voucher, but only app user can redeem them"). They can't be redeemed at the POS or in the mini program.
- The consumer API gains what the app's backend needs:
  - list a Member's wallet;
  - hold a Voucher on an order, which gives the discount;
  - release it.

  The order's `OrderCompleted` then uses the Voucher up, as it spends held points. The app doesn't exist yet, so this is built and tested against a fake app client, and the contract is ready when the app team starts.

*Status: approved and built 2026-10-28 (the user: "build it"). See [Result](#result-2026-10-28).*

## Decisions (with the user, 2026-10-28)

| # | Question | Decision |
|---|---|---|
| D1 | Who redeems | **Mobile app users only.** The POS and the mini program cannot. POS contract §3.3–3.5 (wallet, validate, reserve at the POS) and the lookup's `available_vouchers` leave the POS contract. |
| D2 | How a Member gets one | **Staff issue a Voucher to a Segment**: its Members as of the last Closed Day, by the Segment's latest version, as a Broadcast does (slice 9, D4). Issuing to one Member, a code typed in the app, and claiming in the app are not in this slice. Campaigns (slice 10) will issue a Voucher and send a Broadcast together. |
| D3 | Discount | **Bill-level only:** a fixed amount off (e.g. RM5), or a percentage off with an optional cap (e.g. 10%, up to RM20). There are no item or category rules until POS publishes its menu (POS contract §5). |
| D4 | Redemption API | **Built now, in the consumer API,** for the app's backend. |

## Decisions on the design (proposed)

| # | Question | Proposal |
|---|---|---|
| D5 | Telling the app from the mini program | **By the calling service client.** The app's backend gets its own Keycloak client, `genie-mobile-app`, with the same set-up as `genie-mini-program` (client credentials, audience `cdp-api`). The consumer API takes both clients. Its Voucher endpoints take only `genie-mobile-app`, and give the mini program `403 vouchers_app_only`. Its Member Tokens carry `aud: genie-mobile-app` (ADR-030). |
| D6 | Conditions | Each Voucher has: <ul><li>a **minimum spend** on the amount due;</li><li>**valid from and until** (dates in the Tenant's time zone, inclusive);</li><li>optionally, **outlets** (POS outlet IDs, typed in, since there are no outlet names yet);</li><li>optionally, **order types** (`dine_in`, `pickup`, `delivery`);</li><li>optionally, **days of the week and a time window** (e.g. Mon–Thu, 14:00–17:00).</li></ul> A Voucher's discount and conditions are its **terms**. |
| D7 | Uses | **One issued Voucher is used once.** On an order there is **one Voucher at most**, and holding another replaces it, as for points. A Voucher can be used together with points-to-cash on the same order: the app's backend works out the amount due after each discount, and the CDP checks each against the amount due it is given. |
| D8 | Issuing again | **A Member holds at most one unused copy of a Voucher.** Issuing the same Voucher again skips the Members who still hold one, and counts them. Deleted Members are never issued one (slice 14). Issuing sends no SMS: that is slice 10's Campaign. *Superseded by [slice 13e](./13e-reward-copies-and-tiers.md) (D2): a Member may hold several unused copies, and an issue gives one to each Member whatever they hold.* |
| D9 | Changing a Voucher | **A Voucher's terms are fixed once it has been issued.** Its name and description can still be edited. To change the terms, staff copy the Voucher and issue the copy. **Ending** a Voucher stops it being issued, and its unused copies can no longer be held. Copies already held for an order can still be used, so a bill the customer has already seen doesn't change. |
| D10 | Holding and using it | Like points-to-cash (slice 13b): <ul><li>held on the order's UUID for 2 hours, or until `hold_until` (at most 72 hours);</li><li>released with `DELETE`;</li><li>used up by the `OrderCompleted` that lists the reservation, even after the hold lapsed or was released (P3);</li><li>a refund does not give it back (Q5).</li></ul> *Assumed for now (the user, 2026-10-28):* the app's orders reach POS through the Mini Program Backend, which queues each order to the POS backend. POS then reports it, and its `OrderCompleted` lists the reservation. |
| D11 | Wallet | `GET /consumer/members/{member_id}/vouchers` lists the Member's unused copies of Vouchers that have not ended or expired. With `outlet_id`, `order_type` and `amount_due`, each copy says whether it applies now, and why not (`not_yet_valid`, `outside_hours`, `outlet_not_eligible`, `order_type_not_eligible`, `min_spend_not_met`). The app shows the reason. |
| D12 | Who manages | `vouchers_rewards.manage` (CDP Admin and Marketer), which already exists. Each issue is recorded with the staff user, the Segment version, and the counts issued and skipped. |

## Pieces

| Piece | What |
|---|---|
| Tables (`customer`; Vouchers hold Members' wallets, so they are the Customer API's, ADR-025) | <ul><li>`vouchers`: `tenant_id`, `name`, `description` (shown in the app), `discount_type` (`amount`, `percent`), `amount` (sen) or `percent` with `max_discount` (sen, nullable), `min_spend` (sen), `valid_from`, `valid_until` (dates), `outlet_ids`, `order_types`, `days`, `starts_at` and `ends_at` (times; all nullable for "any"), `ended_at`, `first_issued_at`.</li><li>`voucher_issues`: who issued it, when, the Segment and its version (IDs from `genie_cdp`), and the counts issued and skipped.</li><li>`member_vouchers` (a copy in a wallet): `voucher_id`, `member_id`, `voucher_issue_id`, `status` (`unused`, `used`), `used_at`, `reservation_id`, with a partial unique index of one unused copy per Member and Voucher.</li><li>`reservations` gains a nullable `member_voucher_id`, kind `voucher`, and a partial unique index of one voucher hold per order.</li></ul> |
| `App\Customer\Vouchers` | <ul><li>`Voucher` with `Terms`, which works out the discount and whether the copy applies to an order: outlet, order type, day and time in the Tenant's zone, minimum spend, dates and ended. It returns the reason when it doesn't.</li><li>`IssueVoucher`, which takes Member IDs, like `SmsDeliveries::broadcast`.</li><li>`HoldVoucher` and `ReleaseVoucher`.</li><li>`ApplyPosEvent::confirm` marks a voucher reservation's copy used. Only a points reservation goes to the ledger.</li></ul> |
| Staff UI (`App\Vouchers`, in the CDP) | <ul><li>Vouchers list, with counts: issued, used, held and the discount given.</li><li>Create and edit, with a preview of the terms in words ("RM5 off a bill of RM30 or more, Mon–Thu 14:00–17:00, until 31 Dec").</li><li>Copy and End.</li><li>*Issue to a Segment*, which shows the Segment's Member count before confirming.</li></ul> All in English, Malay and Chinese. |
| Consumer API (contract v0.7) | <ul><li>`GET /members/{member_id}/vouchers`;</li><li>`POST /vouchers/reservations` `{ member_id, member_voucher_id, order_id, outlet_id, order_type, amount_due, hold_until? }` returns `201 { reservation_id, discount, held_until, … }`;</li><li>`DELETE /vouchers/reservations/{id}`.</li></ul> Only for `genie-mobile-app` (D5). Problem codes: `voucher_not_found`, `voucher_used`, `voucher_ended`, `voucher_expired`, `voucher_not_applicable` (with the reason), `order_completed`, `vouchers_app_only`. The OpenAPI export and ContractTest are updated with it. |
| Keycloak | The `genie-mobile-app` client in the dev and staging realms and in `ensure_clients.py`, with the dev secret `dev-genie-mobile-app-secret`. The consumer API's group allows it. |
| POS contract (v0.5) | §3.3–3.5 and `available_vouchers` leave: Vouchers are app-only (D1). §4.2 still confirms any reservation the order lists. |
| Fake app | `infra/fake-pos/fake_mobile_app.py`: <ol><li>sign in;</li><li>list the wallet;</li><li>hold a Voucher;</li><li>POS reports the completed order with channel `app`, which uses the Voucher (D10's assumption).</li></ol> |
| Tests | Covered: <ul><li>Terms and the discount, including each condition and the percentage cap;</li><li>issuing, with skips and deleted Members;</li><li>the wallet, with the reasons;</li><li>hold, replace, release, a lapsed hold and a late confirmation;</li><li>the mini program refused;</li><li>Ending a Voucher;</li><li>terms locked after the first issue;</li><li>permissions;</li><li>the staff pages.</li></ul> |
| Docs | <ul><li>`CONTEXT.md`'s Voucher entry, changed from "redeemed at POS checkout" to the app, with new terms *Voucher Issue* and *Wallet*;</li><li>`01-product.md` C2–C5;</li><li>`04-slices.md` row 7;</li><li>the two contracts;</li><li>`handoff.md`.</li></ul> |

## Not in this slice

- Issuing to one Member, codes typed in the app, claiming in the app, item and category rules, and Rewards bought with points (L4).
- Telling the Member by SMS (slice 10's Campaigns).
- Loading Vouchers into the warehouse for attribution (slice 11).

## Result (2026-10-28)

Built as designed, with these differences:

- **Where the code lives.** The Voucher model, its terms, Wallets, holds and the staff pages that create, edit, copy and end Vouchers are in `App\Customer\Vouchers` (with `Http/`), as Loyalty settings are, since Vouchers are the Customer API's (ADR-025). Only issuing to a Segment is in `App\Vouchers` (`IssueVoucher`), which reads the Segment and hands the Member IDs to the seam `App\Customer\Vouchers\VoucherWallets`, as Broadcasting does with `SmsDeliveries`. An architecture test keeps `VoucherWallets` and `CannotIssueVoucher` to those callers.
- **One `VoucherHolds`** holds and releases, in place of `HoldVoucher` and `ReleaseVoucher`. `Reservation::ensureOrderOpen` (`409 order_completed`) is shared with points-to-cash.
- **`voucher_issues.segment_name`** keeps the Segment's name as it was, as the Customer API does not read the CDP's Segments.
- **The unique indexes cover holds only:** one Voucher held per order, and one hold per copy. A confirmation always wins (P3), even of a hold another took the place of, so confirmed reservations are not in them.
- **Holding a copy on another order moves it there:** its hold on the first order is released. A completion that lists the first hold later still uses the copy, and releases any other hold of it.
- **Two more problem codes:** `409 voucher_already_held` (two holds at the same moment), and `403 events_mini_program_only`: `POST /consumer/events` takes only the Mini Program Backend, as POS reports the app's orders (D10's assumption).
- **`available_vouchers` left both APIs,** as the Member is the same in each. The Wallet replaces it for the app.
- **A Member Token's `aud`** is the client that signed the Member in, so the app's tokens carry `genie-mobile-app` (ADR-030 already said so).
- **The POS spec is 0.5.0** and the consumer spec 0.7.0. The consumer API's docs are titled *Mini program and mobile app ↔ CDP*.
- **`VoucherSeeder`** (`php artisan db:seed --class=VoucherSeeder`) puts an RM5-off Voucher in every Hungry House Member's Wallet through `VoucherWallets`, recorded under Segment 0. `fake_mobile_app.py` runs it after signing a new Member in, as a new Member is in no Segment until the night's build.
- **Staging** needs the `genie-mobile-app` client made in its Keycloak console (the realm was imported before it), and `GENIE_MOBILE_APP_CLIENT_SECRET` in `infra/staging/.env.staging`, without which the compose file refuses to deploy (`infra/staging/README.md`).

Checked: the CDP's suite, Pint, `types:check` and `lint:check`; `fake_mobile_app.py`, `fake_mini_program.py` and `fake_pos.py` against the local stack.
