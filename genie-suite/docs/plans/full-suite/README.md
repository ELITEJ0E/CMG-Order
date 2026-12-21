# Full suite: genie-suite and genie-backoffice as one product

**Status:** Draft, 2026-11-27. The order of work is agreed with the user; the ownership map below is a proposal until the decisions in [`hitl.md`](./hitl.md) are answered. Steps 2 and 3 are built on both repos' `feature/mp-cdp-integration` branches (2026-11-30), on the recommended answers; see [`mp-cdp-deployment.md`](./mp-cdp-deployment.md).

genie-backoffice (GitLab `genie-group/backoffice`) holds the Mini Program, its backend, the old Back Office portal and the landing site. This folder plans how it and genie-suite work as one product while they stay two repos. Moving the repo into genie-suite is in the backlog (the user, 2026-11-27): [`merge-proposal.md`](../../backlog/backoffice/merge-proposal.md).

## What is here

| Path | What it is |
|---|---|
| This file | The order of work, and the ownership map: which system is the record for each thing both repos have |
| [`hitl.md`](./hitl.md) | The decisions waiting on the user, each at most 80 words |
| [`hitl-details.md`](./hitl-details.md) | What is behind each decision, what was checked, and what is deferred |
| [`mp-cdp-deployment.md`](./mp-cdp-deployment.md) | Steps 2 and 3 as built: the rollout order across both repos, rollback, and what is not built yet |
| [`mp-user-flows.md`](./mp-user-flows.md) | Every Mini Program user flow against the contract: what each calls, what is built, the slices left and the decisions they need |

## Order of work

| Step | What | Waits on |
|---|---|---|
| 1 | **Ownership map** (this file), settled as ADRs | `hitl.md` 1 to 4 |
| 2 | **Mini Program signs customers in through the CDP** (contract §3.1): the first thing built | Step 1 |
| 3 | **Completed orders reach the CDP** (§3.4), so they earn points; then points-to-cash (§3.2) | The Mini Program Backend storing orders, which it does not yet (see below) |
| 4 | The rest of the contract the Mini Program may call: the Member's account (§3.6), the opt-out page (§3.8), Banners and Pop-ups (§3.11) | Step 3 |

"Contract" is [`genie-mini-program-cdp.md`](../customer-data-platform/contracts/genie-mini-program-cdp.md), draft v0.21.

**None of this needs one repo.** The integration is HTTP between two services, and the CDP's side is built. No backend reads the contract yet: using it finds its gaps while it is a draft.

### Backlog

Not planned, and nothing above waits on it.

- **Moving genie-backoffice into genie-suite,** with its MySQL data copied to Postgres: the [merge proposal](../../backlog/backoffice/merge-proposal.md). If it is taken up, it freezes genie-backoffice, so it cannot overlap with steps 2 to 4.
- **One staff identity, then the hi-fi Back Office** (the merge proposal's steps 2 and 3). Both follow the move.

## What genie-backoffice has today

Checked at its commit `e6846b3` on 2026-11-27.

- **It makes no call to the CDP,** and names it nowhere.
- **Customer sign-in is a stub with the seam already cut.** `apps/mini/app/Services/CustomerAuth/` has a `CustomerAuthProvider` interface, a `StubCustomerAuthProvider` that accepts any 6-digit code, and an `ExternalCustomerAuthProvider` whose four methods are TODOs. There is no customers table.
- **Orders are not stored.** `apps/api`'s `OrderController::store` validates the items and answers `pending`; there is no orders table among its 31 migrations. ADR-029 makes the Mini Program Backend the owner of these orders, so this is that team's to build.
- **It has its own points rules:** `businesses.points_earn_rate` and `points_earn_when_redeeming` (`PointsEarnRule`: full, paid, none), set in the portal's Rewards settings and mirrored in the Mini Program's checkout. It keeps no points balance or ledger.
- **A Business is not a Tenant.** `businesses` has an `owner_id`, a `slug` and no Tenant ID. Its staff are its own `users`, signed in with Sanctum and a session.
- **A Store has a `store_id`,** a string unique within its Business.

## Ownership map

One owner per record, as ADR-018 has it. "Proposed" rows wait on `hitl.md`.

| Thing | genie-backoffice today | genie-suite today | Owner | Basis |
|---|---|---|---|---|
| Tenant | `businesses` | A Keycloak Organization (ADR-047) | **Keycloak** until the Back Office signs in through it, then the **Back Office** (ADR-047). A Business carries its Tenant's ID. | ADR-047; proposed, HITL 1 |
| Staff users, roles, entitlements | Its own `users` | Keycloak | **Back Office,** writing to Keycloak, once it signs in through it. Keycloak until then. | ADR-047 |
| Outlet | `stores` | An `outlet_id` on what POS and the backends send; the CDP keeps no outlet list | **Back Office** for the store's settings; the ID it sends the CDP is the outlet's | Proposed, HITL 2 |
| Customer | A stub | CDP Member | **CDP** | ADR-018, ADR-030 |
| Customer's session | A session in `apps/mini` | Member Token (a JWT, 12 hours for the mini program) | **CDP** issues the token; the **Mini Program Backend** keeps it as its session | ADR-030 |
| Consent | None | CDP | **CDP** | ADR-023 |
| Points: balance, ledger, tiers | None | CDP | **CDP** | ADR-018 |
| Points: earning rules | `points_earn_rate`, `PointsEarnRule` | The CDP's Loyalty Programme | **CDP**; the Back Office's are removed | Proposed, HITL 3 |
| Vouchers, Rewards | None | CDP; mobile app only | **CDP** | ADR-032, ADR-041 |
| Mini Program orders, bills, payments | Not stored yet | The CDP records each one once completed | **Mini Program Backend** | ADR-029 |
| Payment gateways and their credentials, payment channels per store | Yes | None | **Mini Program Backend** | ADR-029 |
| Mini Program's menu | `menus`, items, modifiers, tier prices | None | **Mini Program Backend** | ADR-029 |
| The Menu, across POS and the Mini Program | The same tables | POS, by the glossary | **Open, with the PM.** Not needed before step 4. | Merge proposal, question 6 |
| Mini Program's look, policies, service types and hours | Yes | None | **Back Office** | — |
| Campaigns, Segments, messages | None | CDP | **CDP** | ADR-018 |
| Figures and reports | None | Dashboard, from the warehouse | **Dashboard.** Mini Program orders reach it through the CDP's Source. | ADR-018, decision 5 |

## What step 2 builds

For the mini-program team to confirm, once the decisions are in.

- `ExternalCustomerAuthProvider` is filled in against §3.1: `POST /members/otp`, then `POST /members/verify`. The Member Token it gets back is what `CustomerSession` holds.
- Every call carries the Business's Tenant ID as `Genie-Tenant-Id`, a Keycloak client-credentials token as `genie-mini-program`, an `Idempotency-Key` and a `Genie-Device-Id`.
- Sign-up sends the store's outlet ID and the consent ticked under the privacy notice.
- The Mini Program shows the Member's points and tier as the CDP answers them, under the Tenant's name for points.
- Done when a customer signs in on a test phone on staging, and appears in the CDP as a Member who joined in the mini program at that outlet.

## The staff's experience

What staff see across the Back Office, the Dashboard and the CDP (one sign-in, one shell, one address per product, on staging first) is planned in [`seamless-suite.md`](./seamless-suite.md). There is no Tenant Portal: the Back Office is the staff's home ([ADR-047](../../adr/047-the-back-office-is-the-staffs-home.md)).
