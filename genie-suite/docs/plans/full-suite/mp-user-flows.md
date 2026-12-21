# Mini Program user flows against the CDP contract

**Status:** working map, 2026-12-01. Checked against genie-backoffice `feature/mp-cdp-integration` at `fdc5cf7` (slices A, B, D and F done) and the [consumer contract](../customer-data-platform/contracts/genie-mini-program-cdp.md) v0.23. The rollout of what is built is [`mp-cdp-deployment.md`](./mp-cdp-deployment.md).

## What the contract lets the Mini Program Backend call

| § | Call | Mini Program? |
|---|---|---|
| 3.1 | `POST /members/otp`, `/members/verify`; `GET /members/{id}/standing` | Yes |
| 3.2 | `POST`/`DELETE /points/reservations` (points-to-cash) | Yes, if the Tenant lets points be spent on mini program orders |
| 3.4 | `POST /events`: `OrderCompleted`, `OrderRefunded`, `OrderVoided` | Yes, only this backend |
| 3.8 | The opt-out page (post the Member Token in a form) | Yes |
| 3.11 | `GET /content` (the popup; banners always empty) | Yes |
| 3.5, 3.6, 3.7, 3.9, 3.10 | Wallet and Vouchers, the account (profile, consent, points history, visits, addresses), the reward shop, push, referrals | **No**: `403 …_app_only` |

## Flow by flow

| # | Flow | Today on the branch | CDP touchpoint | Gap |
|---|---|---|---|---|
| 1 | QR entry, store | Store from QR, else first store | `outlet_id` = `store_id` | HITL 2 still open |
| 2 | Open the mini program | The first menu page of a session shows the Tenant's pop-up (API `GET …/popup`, 60 s per-Tenant cache, 2 s timeout; none if the CDP fails) | §3.11 popup | Done (F1). `membership` and `app_download` buttons show only "Not now": no mini page for them |
| 3 | Menu, item, cart | sessionStorage; each line carries its menu item's `id` | `lines[].item_id` on `OrderCompleted` | Done (A, B): the server prices each line from the menu |
| 4 | Sign in (page and checkout's Rewards box) | Real CDP OTP sign-in; "Change" signs out | §3.1 | A new Member joins with every channel yes, under the Terms of Service the line under the phone field accepts (ADR-023, `8a24538`) |
| 5 | Session | 12 h cap, 2 h idle; revalidates the local cache only | §3.1 token | Sign-out never calls the CDP (fine: tokens can't be revoked) |
| 6 | Points shown (checkout, profile, rewards) | Checkout and profile read `standing` on each visit, under the CDP's `points_name` | §3.1 `standing` | Done (A). The Rewards page still shows nothing (16); `tier.perk` is read but not shown |
| 7 | Points to earn, before paying | On the CDP: "You'll earn … once it's paid", no figure; else the portal's rule | `GET /loyalty/programme` (v0.23) has the earning rate | The read exists since D0; showing a figure is still a decision (backlog) |
| 8 | Points as money off | `customers.redeem` on when the Tenant's terms allow; checkout shows the API's quote (`orders/quote`); the order sends `points`, the CDP holds them as it is placed, `MarkOrderPaid` spends them and lists them on `OrderCompleted`; unpaid holds are released by `cdp:release-points` | §3.2 (terms v0.23, reservations) | Done (D). Until C: online only; in production only when points pay the whole order |
| 9 | Pay | Dummy gateway (`setTimeout`); `MarkOrderPaid` is the one transition to paid | §3.2 "Paying through a gateway": hold until paid, report only once paid | Slice C (skipped for now) |
| 10 | Place order | API stores the order (`placed`, or `paid`: nothing to pay, or online with `ORDERS_DUMMY_PAYMENT`) at the server's prices; a paid order's `OrderCompleted` goes through the `cdp_events` queue, retried by `cdp:deliver` | §3.4 | Done (B). Not checked yet: required option groups and `min_select`, item time windows, the store's `receive_order`. No alert on a stuck event |
| 11 | Order status, confirmed page | Simulated from sessionStorage; shows its own random number, not the stored order's `number`. A cancel, void or refund in the portal doesn't show there | None (the CDP keeps no order before completion) | Read the stored order (C) |
| 12 | Order complete (staff, pay at counter) | Doesn't exist | §3.4 `OrderCompleted` belongs here | Needs a staff action (C) |
| 13 | Cancel, void, refund | The portal's Orders list and order page. The business owner cancels a placed order (its points holds are released by `cdp:release-points`), voids a paid one with nothing refunded, or records a refund by items or by an amount, each with a reason. A reported order's void or refund goes through `cdp_events`, after its `OrderCompleted` | §3.4 `OrderVoided`, `OrderRefunded`; release §3.2 holds | Done (E). Refunds are recorded as given back by hand: Genie moves no money until C. No staff roles: the owner only |
| 14 | Order complete screen, signed in | "Stop marketing messages" on the order-confirmed page opens the CDP's opt-out page in a new tab; the token stays server-side until that post | §3.8 "Stop marketing messages" | Done (F2) |
| 15 | Order history, receipt | Demo data only; no entry point | None: orders are the backend's (ADR-029) | Hidden (backlog); orders are stored now |
| 16 | Rewards page: vouchers, shop, points history | Demo data only | §3.5, §3.6, §3.7 are **app-only** | Hide it, or ask the CDP to open these to the Mini Program (contract change; R1, D1) |
| 17 | Profile, account, consent toggles, complete-profile points, invite friends | Read-only or placeholders | §3.6, §3.10 are **app-only** | Same decision as 16; the opt-out page (§3.8) is the mini program's consent route |
| 18 | Portal: Business ↔ Tenant | `businesses.tenant_id`, set by `php artisan business:link-tenant` | Tenant ID on every call | Done (B). No portal screen |

## Order of work

| Slice | What | Waits on |
|---|---|---|
| **A** ✓ | Make the branch safe: report only paid orders, take no browser discount, send item ids, read `standing` and `points_name`, "Change" signs out | — |
| **B** ✓ | Store orders: an orders table, prices worked out on the server, order states (placed, paid; cancelled, voided, refunded came with E; completed comes with C), a retry queue for the CDP's events, `tenant_id` on `businesses` | — |
| **C** | A payment gateway reports the order once paid; staff complete pay-at-counter orders in the portal | B |
| **D** ✓ | Points as money off (§3.2): hold before paying, release on failure or abandonment, `discount_exceeds_share`, `points_to_cash_not_here`. Built before C: online only, and in production only when points pay all | B |
| **E** ✓ | Voids and refunds from a portal order screen (`OrderVoided`, `OrderRefunded`); cancelling an unpaid order releases its points | B, D |
| **F** ✓ | The pop-up on open (§3.11), "Stop marketing messages" on the order-complete screen (§3.8) | — |

## Deferred

The Rewards, Profile and order history pages stay hidden (16, 17, 15); the points to earn before paying (7) is open; consent at sign-up (4) was decided on 2026-12-03. All three are in the backlog: [`mini-program-cdp-decisions.md`](../../backlog/backoffice/mini-program-cdp-decisions.md).
