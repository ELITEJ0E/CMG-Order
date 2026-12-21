# What done looks like: the CDP (Claude's version)

A second take on [`what-done-looks-like.md`](./what-done-looks-like.md). That one asks whether the features are built. This one asks whether the product works for a paying Tenant.

The CDP is done when **one real Tenant has used it on production for a month, a marketer ran Campaigns alone, the numbers matched the POS, nothing broke unseen, and the Tenant's customers were treated lawfully. Then the Tenant chooses to keep paying.**

Every slice in [`00-status.md`](./00-status.md) is ticked, so the features are mostly there. What stands between the CDP and done is mostly outside the code: production, the other teams' integrations, operations, and a real Tenant's data.

✅ built · 🟡 partly built · ⬜ not started

## 1. It runs for real

**Done when** the CDP runs on production and talks to the real POS, mini program, app and SMS gateway, not fakes.

| Check | Today |
|---|---|
| The CDP, the Customer API and Keycloak run on production with TLS and a hostname, and Keycloak is highly available | ⬜ staging only |
| The nightly warehouse load runs on production | 🟡 built on staging |
| The POS team has signed off the POS contract | 🟡 draft; Q1, Q3, Q7 open |
| Real outlets send completed orders, including orders replayed after going offline | ⬜ `fake_pos.py` only |
| The Mini Program Backend and the Mobile App Backend use the consumer API for real | ⬜ the fake clients pass |
| A real SMS goes out through iSMS and its delivery report comes back | ⬜ waits on an iSMS account |
| Both CDP databases are backed up, and a restore has been tried | ⬜ no backup or restore steps in the docs |

## 2. Problems are seen before customers see them

**Done when** a failure reaches the team, not a customer at the counter.

| Check | Today |
|---|---|
| A retried checkout call never spends points or a Voucher twice | ✅ slices 5, 7, 13b |
| Stuck SMS are failed and swept, and each delivery's status is visible | ✅ slice 9, `sms:fail-stuck` |
| A failed POS event shows on a staff page and can be retried | ⬜ |
| Errors and failed jobs alert someone on the team | ⬜ no error tracking or alerting in the docs |
| Checkout calls have a latency target and meet it under load (N2) | ⬜ the target is TBD |

## 3. The numbers are trusted

**Done when** the CDP's numbers survive being checked against the POS by someone who doubts them.

| Check | Today |
|---|---|
| A month of the CDP's orders matches POS sales per outlet and day | ⬜ needs real orders |
| A Campaign's redemptions match the Vouchers real orders used | ⬜ needs real orders |
| A refunded order takes back points, Visits and the Campaign's credit | ⬜ group E |
| Each Broadcast keeps a random holdout, and the Campaign shows the lift | ⬜ group G |
| Every figure shows its as-of date | ✅ slices 11, 12 |

## 4. Customers are treated lawfully

**Done when** the CDP would pass a PDPA complaint from any Member, however they joined.

| Check | Today |
|---|---|
| Consent is kept per channel, with its source, time and history | ✅ slice 4 |
| Every Member who gets an SMS can opt out, POS sign-ups included | 🟡 slice 9b covers the mini program and the app |
| The privacy notice says where to opt out | ⬜ product and legal team |
| Staff can export, correct and delete a Member, each one audited | ✅ slices 4, 14 |
| A retention period and real erasure are decided | ⬜ slice 14 is a soft delete |
| Personal data is encrypted at rest on production (ADR-022) | ⬜ no production yet |

## 5. A marketer needs no one

**Done when** a new Tenant gets from turning the CDP on to its first Campaign without calling Genie.

| Check | Today |
|---|---|
| Roles let a marketer send without being an admin | ✅ slice 2b |
| A new Tenant sets up loyalty, food cost % and quiet hours in the CDP on its own | 🟡 the settings exist; nothing walks a new Tenant through them |
| Every screen is in English, Malay and Chinese (N3) | 🟡 paused since slice 12 |
| The main screens work on a phone | ✅ end-to-end walk at 390 px |

## 6. It pays for itself

**Done when** a Tenant gets more back than the CDP costs, and says so by paying.

| Check | Today |
|---|---|
| One real Tenant uses it for 30 days on production, with no Genie staff help and no database edits | ⬜ |
| At least one Campaign shows lift over its holdout, after costs | ⬜ |
| The Tenant chooses to keep paying | ⬜ |

## Not needed for done

Features that make the CDP better but don't decide whether it works: points offers (slice 13g), Campaign comparison, next-step suggestions, WhatsApp and email, push, RFM, recurring Campaigns, item-level food cost, CSV import.

## What is left, in order

1. Production: hosting, TLS, highly available Keycloak, backups with a tried restore, encryption at rest.
2. Error alerts, a staff page for failed POS events, and a latency target for checkout calls.
3. The POS contract signed off, then real outlets sending orders. *Waits on the POS team.*
4. The Mini Program Backend and the Mobile App Backend on the consumer API. *Waits on those teams.*
5. Holdouts (group G) and refunds (group E). Holdouts go first, before the first real Broadcast, because a holdout cannot be made after a Campaign is sent.
6. Opt-out for POS sign-ups, the privacy notice and a retention decision. *Waits on product and legal.*
7. An iSMS account and one real send. *Waits on iSMS.*
8. Malay and Chinese, and a first-run guide for a new Tenant.
9. A pilot Tenant for 30 days, with its orders and Campaigns reconciled against the POS. *Waits on a real Tenant.*

## Where this differs from the first version

- **Same checks in both:** the opt-out for POS sign-ups, the privacy notice, iSMS, refunds (group E), holdouts (group G) and the as-of dates.
- **Only here:**
  - production;
  - the other teams' integrations;
  - backups and alerts;
  - reconciling the CDP's numbers against the POS;
  - retention and encryption;
  - translations and a first-run guide;
  - a pilot Tenant who keeps paying.
- **Only in the first version:** feature checks that are already built, such as the Segment builder, Automations and the Campaign page. This version counts those as given. It also leaves out points offers and Campaign comparison, which the first version needs.
