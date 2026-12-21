# What done looks like: Customer Data Platform (CDP)

The CDP is done when a marketer at a POS Tenant can do these three things alone, with no Genie staff help and no database edits:

1. **Keep** their customers in one place.
2. **Reach** a group of them.
3. **See** whether it worked.

Each outcome below has checks that can be shown in the real app, what is built today, and what is left. Requirements are in [`01-product.md`](./01-product.md), the build is in [`00-status.md`](./00-status.md), and the gaps are in [`pr-readiness.md`](./pr-readiness.md).

✅ built · 🟡 designed or partly built · ⬜ not started

## The proof

The whole is done when one real Tenant (not Hungry House on dev) goes through this on production, once per release:

> Find the regulars who have stopped coming → send them an SMS with a Voucher → a week later, see the gross profit those orders brought after the discount and the SMS cost, and how many came back because of the message.

## 1. A database of customer data

**Done when** every POS order with a phone lands on the right Member, and staff can trust what the CDP says about that Member.

| Check | Today |
|---|---|
| A completed order with a phone, online or offline, finds or creates one Member per Tenant + phone (M2, M3), and is never counted twice | ✅ slices 4, 5 |
| A Member's profile shows their details, Visits, points, tier, Vouchers and the Campaigns they were sent (M4) | ✅ slice 4 |
| Consent is kept per channel, with its source, time and full history (M5) | ✅ slice 4 |
| Points are a ledger, every change with its reason; they expire by the Tenant's rule (L5, L6) | ✅ slice 6 |
| A refunded order takes back what it earned: points, Visits, and the Campaign's credit (group E) | ⬜ |
| Staff can export, correct and delete a Member, each one audited (M6) | ✅ slice 14 (delete is soft) |
| Members join at the POS, in the mini program and in the app, consent captured each way (M9) | ✅ slices 5, 13 |
| Member facts (Visits, spend, rhythm, Lifecycle Stage, tier, points) are refreshed each night into the warehouse | ✅ slice 8a on dev and staging; ⬜ production load |

**Not needed for done:** CSV import (M7), erasure and anonymisation, item and category facts (they wait for POS's order lines).

## 2. Broadcast to a customer segment

**Done when** a marketer builds a Segment, sends it a real message, and only the right Members get it.

| Check | Today |
|---|---|
| Build a Segment from rules, with a live Member count while editing (S1, S2) | ✅ slice 8b |
| Start from a Prebuilt Segment (e.g. Lapsing regulars) and duplicate it to adapt (S3) | ✅ slice 8b |
| A Campaign sends one or more Broadcasts, each reviewed before it goes, now or later (C1, B4) | ✅ slices 10, 10b |
| Only Members with consent for the channel are messaged; quiet hours and the frequency cap are kept (B3, B4) | ✅ slices 9, 10 |
| Welcome, first visit, birthday and lapsed Automations run on their own (C6) | ✅ slice 10 |
| The offer is a Voucher or loyalty points (grant or boost) | ✅ Voucher (slice 7); 🟡 points (slice 13g designed) |
| Each recipient's delivery is tracked: sent, delivered, failed (B5) | ✅ slice 9 |
| **A real SMS reaches a real phone** through iSMS | ⬜ waits for an iSMS account; the fake gateway stands in |
| **Every Member who gets an SMS can opt out**, including POS sign-ups who use neither the mini program nor the app | ⬜ (slice 9b covers the mini program and the app only) |
| The privacy notice says where to opt out | ⬜ product and legal team |

**Not needed for done:** WhatsApp and email (B1), Member fields in templates (B2), push (group H), recurring Campaigns.

## 3. Show how helpful each campaign is

**Done when** each Campaign answers two questions in money, without a spreadsheet: *what did the Members who used the offer spend*, and *what did the Campaign cause*.

| Check | Today |
|---|---|
| Each Campaign's page shows sends, deliveries, redemptions, revenue, gross profit, cost and ROI (R3) | ✅ slice 11 |
| Gross profit uses the Tenant's food cost %, after the discount and the SMS cost (R2) | ✅ slice 11 |
| Each Automation's results are shown by month (R3) | ✅ slice 11 |
| When a Member holds several copies, the CDP decides which one an order used, so the credit goes to the right Campaign | ✅ slice 13f |
| A points offer is credited when its points are spent | 🟡 slice 13g |
| A refunded order is taken out of the Campaign's results | ⬜ group E |
| **A holdout** is kept from each Broadcast at random, and the page shows the lift: Members messaged vs. Members held out (R4, group G) | ⬜ |
| Campaigns can be compared side by side, so the marketer sees which kind works best | ⬜ |
| The numbers are labelled with their as-of date (the last Closed Day) | ✅ slice 11 |

Without a holdout, ROI counts what redeemers spent, including Members who would have come anyway. That is why the holdout is part of done, and why it must ship before the Campaigns it should measure: a holdout cannot be made after the fact.

**Not needed for done:** item-level food cost (waits for POS), points as a cost.

## What is left, in order

1. Slice 13g: points offers.
2. Group E: refunds reverse loyalty and Campaign credit.
3. Group G: holdouts and lift. Before the first real Broadcast, so early Campaigns can be measured.
4. A way for POS sign-ups to opt out, and the privacy notice.
5. An iSMS account and one real send.
6. Campaign comparison.
7. The production warehouse load and Keycloak.
8. The proof above, with a real Tenant.

## Open questions

- Is WhatsApp part of done? The original success metric names a WhatsApp Campaign; v1 has SMS only.
- Is push (group H) part of done, or after?
- What holdout % and window should the lift use (R4)?
