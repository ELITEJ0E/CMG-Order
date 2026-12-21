# Product: Customer Data Platform (CDP)

## Problem

Restaurant operators on POS know who their customers are, but cannot act on it. Messaging a lapsed regular, running a voucher, or rewarding a loyal member needs separate tools. None of them can say whether the campaign made money. The dashboard's Customers and Loyalty pages show segments and points, but the operator cannot do anything from them.

## Success metric

A POS Tenant can go from a segment to a sent WhatsApp campaign with a voucher. They then see the **gross profit of the orders that redeemed it, after discount and messaging cost**. No Genie staff help and no database edits. Measured by a manual end-to-end run once per release. Adoption targets: TBD.

## Announcement — the blog post before the feature

Genie now turns your customer list into revenue you can trace. Pick a group, such as regulars who haven't been back in 60 days, and send them a WhatsApp, SMS or email with a voucher that POS applies at the counter. Every redemption is tied back to the campaign, and results show as gross profit after the discount and message costs. Set up welcome, birthday and win-back messages once, and Genie sends them automatically. Loyalty points, tiers and rewards live in the same place, and members earn points on every POS order, even when the outlet is offline.

## Scope and packaging

- **P1** The CDP is a separately sold product, enabled per Tenant by entitlement. The Analytical Dashboard does not require it, and it does not require the dashboard.
- **P2** The CDP requires Genie POS. Tenants on EIOS, HH or MP API cannot buy it.
- **P3** The CDP gets its own **Customers** (Overview, Behaviour, RFM, Lifecycle) and **Loyalty** (Tiers, Rewards, Points) analytics. The dashboard's read-only versions stay for now, along with their Ask Genie Page Snapshots, and are removed in a later release. *Changed 2026-10-29 (slice 12, D1, D4): the Dashboard already retired those tabs (IA v0.3), so the CDP builds the user's prototype pages on its own marts: Lifecycle, Loyalty (points and tiers) and the Segments page's Compare. No RFM and no Rewards. The Dashboard's Members and Loyalty pages, and the `GET /customers` Page Snapshot, are removed from the Dashboard later; its churn bands are not changed.* *Changed 2026-11-12 (the user): the Dashboard keeps its Members and Loyalty pages. They are neither removed nor moved to the CDP: a Tenant sees them when its subscribed plan includes them, through an entitlement (today the Dashboard checks the CDP entitlement, `CdpAccess`).*
- **P4** The dashboard keeps member-based KPIs that are not customer analytics (the Performance **Customers** KPI, member penetration). Their definitions are shared with the CDP and defined once.
- **P5** Staff sign in once at the **Tenant Portal** and choose the Analytical Dashboard or the CDP, reaching either through SSO. A user belongs to one Tenant. The two products link to each other where it makes sense (e.g. from a KPI to the Segment behind it).
- **P5a** The Tenant Portal also handles user management and POS configuration. POS users are created there, then sign in to POS directly.
- **P6** Members exist only for Tenants who pay for the CDP. POS without the CDP keeps no customer records.
  - It skips the member lookup, points and vouchers at checkout, based on the Tenant's CDP entitlement.
  - The dashboard's member KPIs (Performance Customers, member penetration) show the Missing Mart empty state for these Tenants.

## Requirements

### Members and profiles

- **M1** The CDP is the system of record for Members, because the mini program and mobile app are built on it. Profile fields are name, phone, email, birthday, gender and notes. Staff edit them in the CDP; Members edit their own in the app (K3).
- **M2** One Member per Tenant + normalised Malaysian phone (same rule as ADR-013).
- **M3** POS captures the phone on an order, online or offline. The CDP resolves or creates the Member from the completed order and records which Member the order belongs to.
- **M4** Staff can search for a Member and see their profile, visit history, points balance, tier, vouchers and the campaigns they received. *Completed 2026-11-04 (slice 15): the profile lists the Member's Voucher copies (held, used and expired, with the Campaign or Automation that issued each) and the Campaign and Automation messages sent to them, by channel, with delivery status; All Members searches, filters and sorts every Member live (ADR-040).*
- **M5** Consent is recorded per channel (SMS, email, WhatsApp) with source and timestamp, and keeps its full history.
- **M6** PDPA requests: a Member's data can be exported (access) and corrected by staff in the CDP. Each export and correction is audited. *Narrowed 2026-10-21 (slice 4): deletion and anonymisation are not supported for now.* *Changed 2026-10-28 (slice 14): staff can delete a Member, as a soft delete for now: the Member is hidden everywhere and their marketing stops, but nothing is erased or anonymised yet.*
- **M7** Members can be imported in bulk from CSV, with consent status included. *Deferred 2026-10-21 (slice 5, D6): slice 4's import is removed for now.*
- **M8** A Tenant starts the CDP with **zero Members and no member history**. POS does not record customer phones for Tenants without the CDP, so there is nothing to backfill. Orders before activation are all Walk-ins.
- **M9** *Proposed:* Members can join in these ways, each capturing consent per channel:
  - phone entry at POS checkout, with consent per channel recorded at the POS (decided 2026-10-21; no confirmation on the customer's phone). *Changed 2026-10-21 (ADR-023): at the POS and in the mini program, every channel defaults to yes under a privacy notice below the phone field (the phone is used for marketing; opt out later). The phone is optional: it earns loyalty points, and without it the order is a Walk-in.* *Changed 2026-10-21 (slice 5, D6): for now Members join only at POS, online or captured offline; staff no longer add Members in the CDP;*
  - a QR code at the counter or on the receipt that opens mini program sign-up;
  - mobile app sign-up; *built: Sign-in through the Mobile App Backend joins as `app` (slice 13c, R2);*
  - CSV import (M7, deferred).

### Consumer channels (mini program and mobile app)

The mini program and mobile app are **CDP-only**: they are not offered to Tenants without the CDP. K1–K6 are proposed; v1 scope to confirm.

- **K1** Members sign in with phone + OTP. OTP requests are rate-limited per phone and per device. *Changed 2026-10-27 ([slice 13a](./slices/13a-mini-program-ordering.md)): the mini program has no sign-in for now. A customer gives a phone with an order to earn, as at the POS; the OTP only authorises spending points (13b). Changed 2026-10-28 (13a D14): the Mini Program Backend looks the customer up by phone, or signs them up, and puts their `member_id` on the order. Changed again 2026-10-28 ([ADR-030](../../../../adr/030-cdp-issues-member-tokens.md), 13a D16): sign-in with phone + OTP is back. The right code signs a new phone up, and the CDP returns a Member Token that the Mini Program Backend keeps as its session; spending points still needed its own OTP until ADR-031 (13a D17) dropped it: a signed-in Member's points are held in one call.*
- **K2** Members see their points balance, tier, rewards, voucher wallet and visit history. *Built 2026-10-29 ([slice 13c](./slices/13c-member-account-and-reward-shop.md)): the account (profile, consent, standing), the points history and the Visits, in the mini program and the app; Vouchers and rewards in the app only.*
- **K3** Members edit their own profile (except the phone, which only staff change) and consent per channel. Self-service consent changes are recorded with source "app" (M5). *Built 2026-10-29 (slice 13c, R2): with source `app` in the app and `mini_program` in the mini program; profile edits go on the Member's audit trail.*
- **K4** Members exchange points for rewards, which are issued as vouchers in their wallet. *Changed 2026-10-21 ([slice 6](./slices/06-loyalty.md) D4): in the reward shop, for Tenants with the mobile app entitlement. Whether a shop item becomes a Voucher is still open. Changed 2026-10-27 ([slice 13a](./slices/13a-mini-program-ordering.md)): Members also spend points as a cash discount on mini program orders (Points-to-cash, slice 13b), and no longer at the POS. Changed 2026-10-29 ([slice 13d](./slices/13c-member-account-and-reward-shop.md), ADR-032): a Reward is a Voucher sold for points; exchanging puts a copy in the Wallet. No mobile app entitlement exists yet, so any Tenant's shop is open once staff offer a Reward (review log R9).*
- **K5** Orders placed through the app or mini program go to the POS backend, not the CDP. The CDP provides the Member's identity and vouchers at checkout. *Changed 2026-10-23 ([ADR-018](../../../../adr/018-cdp-data-ownership-and-flow.md), [slice 5b](./slices/05b-customer-api-split.md) D6): the app sends its order to the CDP's Customer API, which places it with the POS backend for the kitchen. POS still owns every order, from every channel. Changed 2026-10-27 ([ADR-027](../../../../adr/027-cdp-owns-mini-program-orders-for-now.md), slice 13a): the CDP takes and owns mini program orders (Dine-in Sessions and Pickups) through its consumer API, prices them and takes payment, until POS can take them; they are pushed to POS later. Changed 2026-10-28 ([ADR-029](../../../../adr/029-mini-program-backend-owns-its-orders.md)): the Mini Program Backend owns mini program orders (menu, Dine-in Sessions, payment). The CDP provides the Member and points-to-cash, and records each order only once it is completed, as a POS Event.*
- **K6** Push notifications as a broadcast channel next to B1: v1 or later? *Deferred 2026-10-29 (slice 13c, R10), then brought into v1 by the user (2026-11-02, group H). Built 2026-11-02 (slice 9c, [design](./slices/09c-push.md), ADR-035):* push is a fourth consent Channel, asked by the app only; the Mobile App Backend registers each phone's FCM or APNs token; the CDP sends through both providers; Broadcasts and Automations go by SMS, push, or push with SMS for those push cannot reach.

### Customer analytics (moved from the dashboard)

- **A1** The current Customers Tabs (Overview, Behaviour, RFM, Lifecycle) and Loyalty Tabs (Tiers, Rewards, Points) are available in the CDP. Until the dashboard versions are removed (P3), both products use the same components; nothing is copied. *Changed 2026-10-29 (slice 12, D1, D3): the CDP's Lifecycle (12a), Loyalty (12b) and Compare (12c) pages, from the user's prototype. Only the generic charts and KPI cards are shared, from `@genie/ui`, moved out of the Dashboard and not copied.*
- **A2** Customer analytics covers every Member, including lapsed Members and Members who never visited. The dashboard's choice to drop Members with no visit in 12 months from RFM no longer applies.
- **A3** Any analytics segment (e.g. RFM "At Risk") can be turned into a saved segment in one action. *Built 2026-10-29 (slice 12a, D10): *Save as Segment* on a stage, a Rhythm or both opens the builder filled in with its rules and a name, or *Open Segment* when one with those rules exists.*
- **A4** Customer analytics starts on the CDP activation date (M8). Until enough history builds up, recency- and frequency-based views say how many days of history they cover, instead of showing scores that mean nothing yet. *Built 2026-10-29 (slice 12a, D12): the pages start at the Tenant's first POS Order in the CDP and say so; a period reaching further back is cut there, and its change reads *Not enough history*.*
- **A5** Staff can list every order the CDP recorded, Walk-ins and voided ones included, filter, sort and export it, and open each order with its items, payments, points and Voucher. *Asked by the user 2026-11-02, built the same day (slice 12d, [design](./slices/12d-all-transactions.md)): All Transactions, from the midfi, for every CDP user; item, category and outlet names and the payment method wait for their sources. Every order event is kept for good (ADR-036).*

### Segmentation

- **S1** Segments are built from rules over Member facts: recency, frequency, spend, favourite outlet, items or categories ordered, channel, order type, tier, points balance, lifecycle stage, consent, and profile fields. *Narrowed 2026-10-27 (slice 8): v1 has Visits and spend over a preset or custom window, visit rhythm and Lifecycle Stage, outlet, channel and order type, and profile and consent. Items and categories wait for POS's order lines; tier and points wait for slice 6.* *Changed 2026-10-27 (slice 8, D14): tier, points balance, points earned and redeemed, and points expiring soon join v1, built as 8a2 before the builder.*
- **S2** The segment builder shows a live Member count while rules are edited. *Slice 8: the count changes as rules are edited, over facts as of the last nightly refresh, and the builder shows that date.*
- **S3** Segments are saved and versioned. A campaign records which segment version it used. *Slice 8: a version never changes. Genie ships prebuilt Segments, versioned the same way; only Genie changes them, and staff duplicate one to adapt it. Each Segment's membership is recorded daily.*
- **S4** Thresholds are fixed values (e.g. "no visit in 60 days"), so membership changes only when behaviour changes, not because the population shifted. *Changed 2026-10-29 ([slice 10](./slices/10-campaigns.md) D3): the Usual Gap needs 2 days visited, not 3, and the fixed 14-day stand-in applies only to a Member with one day visited.*

### Broadcasting

- **B1** Channels: SMS (iSMS), email (provider TBD), WhatsApp (Meta WhatsApp Cloud API). Providers sit behind an adapter so they can be swapped.
- **B2** Templates with personalisation (name, points balance, voucher code). WhatsApp templates follow Meta's approval flow.
- **B3** Messages go only to Members with consent for that channel. Opt-out replies (e.g. STOP) are honoured automatically. *Changed 2026-10-30 (slice 9b, ADR-033): no opt-out line in SMS and no STOP; a Member opts out on the CDP's opt-out page, opened from the mini program, or in the app.*
- **B4** A broadcast can be sent now or scheduled. Quiet hours are enforced per Tenant. *Changed 2026-10-29 ([slice 10](./slices/10-campaigns.md) D1, D5, D9, D10): a Campaign is what is scheduled; quiet hours and a Tenant-wide frequency cap are kept at delivery, for every marketing SMS.*
- **B5** Delivery status is tracked per recipient (sent, delivered, read where the channel supports it, failed).
- **B6** The cost of each message is recorded for ROI.
- *Built 2026-11-02 (slice 9c, [design](./slices/09c-push.md)):* push beside SMS (K6), with one Frequency Cap and the Quiet Hours over both, and tests to the Tenant's Test Accounts on every channel. Email and WhatsApp are still later.
- *Built 2026-10-27 (slice 9, [design](./slices/09-broadcasting.md)):* SMS only (B1; WhatsApp and email later), in English only for now (D15), through Genie's own gateway accounts with failover. Templates fill in the brand name only (B2). Consent is read when each message is sent, every SMS starts with `RM0` and ends with an opt-out line, and a STOP reply withdraws SMS consent (B3). Sent now to a Segment; no scheduling and no quiet hours yet (B4, slice 10). Delivery status per Member (B5), and each Delivery records its parts and rate (B6).

### Campaigns and vouchers

- **C1** A Campaign is a one-off outreach to a Segment version: a Broadcast, handing out Vouchers or codes, or both, on a schedule. *Changed 2026-10-29 ([slice 10](./slices/10-campaigns.md) D1, D6, D8, D9): sent now or at a future date and time, with a Voucher, an SMS, or both, the Voucher first. It is the only way to reach a Segment, replacing slice 9's *New Broadcast* and slice 7's *Issue to a Segment*. No codes yet.* *Changed 2026-10-30 ([slice 10b](./slices/10b-campaign-broadcasts.md)): a Campaign is the offer (a name and an optional Voucher) and sends in any number of Broadcasts, each with its own Segment version, text and time, reviewed before it is sent or scheduled. Each Broadcast gives the Voucher only to Members new to the Campaign.*
- **C1a** Promotions (discounts open to everyone, e.g. happy hour) are not part of the CDP. They belong to the Menu in POS.
- **C2** Voucher rules use the POS menu: item, category, combo, minimum spend, order type, channel, outlet, day and time window, valid dates, uses per Member, and total uses. *Changed 2026-10-28 ([slice 7](./slices/07-vouchers.md) D3, D6, D7): bill-level only for now, an amount or a percentage off with an optional cap. Its terms are a minimum spend, valid dates, and optionally outlets, order types, days of the week and a time window. Each copy is used once. Item, category and combo rules wait for POS to publish its menu.*
- **C3** Voucher codes can be unique (one code per Member) or generic (one code for everyone). *Changed 2026-10-28 ([slice 7](./slices/07-vouchers.md) D2): staff issue a Voucher to a Segment, which puts a copy in each Member's Wallet. There are no codes yet; codes, issuing to one Member and claiming in the app are later.*
- **C4** POS checks and redeems vouchers at checkout and applies the discount. *Changed 2026-10-28 ([slice 7](./slices/07-vouchers.md) D1, D4): only mobile app users use Vouchers. The Mobile App Backend holds one on its order through the CDP's consumer API, which checks it and gives the discount; the order's `OrderCompleted` from POS uses it. Not at the POS or in the mini program.*
- **C5** Vouchers cannot be redeemed while the outlet is offline. POS shows them as unavailable until it reconnects. *Changed 2026-10-28 ([slice 7](./slices/07-vouchers.md)): moot at the POS, which no longer takes Vouchers. An app order completed while the outlet is offline still uses its Voucher when the event arrives.*
- **C6** Automated campaigns in v1, triggered by an event or condition: welcome on joining, birthday, first visit, lapsed after N days. Each automation has a frequency cap so a Member is not messaged repeatedly. *Changed 2026-10-29 ([slice 10](./slices/10-campaigns.md) D2, D4, D12): lapsed is not a fixed N days but the day a Member enters Lapsing (quiet for more than 2× their own Usual Gap), recomputed on each Visit; it needs 2 days visited. Each Automation has its own cap, and a Tenant-wide cap covers every marketing SMS.*

### Loyalty

- **L1** Points are earned on every completed POS order by a Member, including orders made while the outlet was offline (credited once it reconnects, never twice).
- **L2** Points are spent at checkout against rewards, with a live balance check. Spending is blocked while the outlet is offline. *Changed 2026-10-21 ([slice 6](./slices/06-loyalty.md) D4, D5): every Tenant's points are spent at the POS as a discount, in whole units at a per-Tenant rate (default 100 points = RM1) with a per-Tenant minimum, up to the amount due. Changed again 2026-10-29 (ADR-029, ADR-031): points are not spent at the POS. They are spent as Points-to-cash on a mini program or app order, held on the order and spent when it completes, and on Rewards in the app (slice 13d).*
- **L3** Tiers are defined by rules (spend or visits over a window) and come with benefits. Members move up or down a tier when the rules say so. *Decided 2026-10-21 ([slice 6](./slices/06-loyalty.md) D1, D2): tiers are on the amount collected over the trailing 12 months. A Member moves up at once, keeps the tier for 12 months, then is re-checked. Each tier multiplies the Tenant's base earning rate.*
- **L4** The rewards catalogue is managed in the CDP. *Changed 2026-10-21 ([slice 6](./slices/06-loyalty.md) D4): the catalogue is a **reward shop**, for Tenants with the mobile app entitlement. Members spend points in it in the app. Built 2026-10-29 ([slice 13d](./slices/13c-member-account-and-reward-shop.md)): staff offer Vouchers for points at *Rewards*.*
- **L5** Every change to a points balance is a ledger entry with its reason (order, redemption, expiry, manual adjustment by a named user).
- **L6** Points expire according to a per-Tenant rule. *Decided 2026-10-21 ([slice 6](./slices/06-loyalty.md) D3): each earning expires N months after it is earned (default 12, or never), oldest points spent first.*

### Campaign ROI

- **R1** **v1: direct attribution.** A voucher redemption ties an order to the campaign.
- **R2** ROI is reported on gross profit using Genie food cost (ADR-015/016). It subtracts discount cost and messaging cost. Revenue is shown too. *Changed 2026-10-29 ([slice 11](./slices/11-campaign-roi.md) D1, D5, D6, D8): until POS reports what each item costs, the food cost is estimated from a food cost % each Tenant sets, taken of the order's sales before discounts. Sales are the items after discounts, before service charge and tax. ROI = (gross profit − messaging cost) ÷ (Voucher discount + messaging cost).*
- **R3** Each campaign has a results page with sends, deliveries, redemptions, attributed revenue and gross profit, cost, and ROI. *Changed 2026-10-29 ([slice 11](./slices/11-campaign-roi.md) D2, D3, D9, D10): on the Campaign's page, and by month on each Automation's, as of the last Closed Day, for everyone with `cdp.view`. An SMS without a Voucher shows its cost and deliveries only.*
- **R4** **Later, not in v1:** a holdout group chosen at random when the campaign is sent, and exposure attribution (a visit within N days of delivery, compared with the holdout). This answers "what did the campaign cause" rather than "what did redeemers spend". The window and the default holdout % are decided then.
  - Risk: a holdout cannot be created after the fact. Campaigns sent before R4 ships can never show incremental results.

### Roles and permissions

- **U1** Separate permissions for: viewing personal data, exporting Members, editing Members, building segments, sending broadcasts, managing vouchers and rewards, and adjusting points.
- **U2** Exports, broadcast sends and manual points adjustments are audit-logged with the user who did them.
- The role model is the fixed catalogue in `genie-auth` (ADR-021, refined in slice 2b). The CDP roles are `admin`, `marketer`, `support` and `analyst`; their permissions are listed in [`slices/02b-portal-management.md`](./slices/02b-portal-management.md).

### Non-functional

- **N1** POS works offline. Earning points and capturing Members must not need the CDP to be reachable at checkout. Redeeming vouchers and spending points are blocked offline (C5, L2).
- **N2** Checkout calls (voucher check, voucher redemption, spending points) are fast and safe to retry, so a retry never redeems twice. Latency target: TBD.
- **N3** English, Malay and Chinese, matching the dashboard.
- **N4** Personal data is encrypted at rest. The warehouse receives Member IDs and events, not message text or contact details.
- **N5** Deployment: SaaS only. Self-hosting the CDP is not supported yet.

## Out of scope

- A general-purpose CDP for non-restaurant businesses or third-party data sources.
- The CDP for Tenants on EIOS, HH or MP API POS.
- Orders entering through the CDP. Orders come only from POS.
- v1: holdout groups and exposure attribution (R4), and self-hosting (N5).

## Decisions (2026-10-20)

| # | Question | Decision |
|---|---|---|
| 1 | Offline vouchers and points spending | Blocked while offline |
| 2 | Where the POS backend lives | Its own service, separate from `backend-laravel` |
| 3 | Dashboard Customers / Loyalty pages | Stay (read-only) for now, removed later |
| 5 | Automated campaigns | In v1 |
| 6 | Attribution | Direct first. Holdout and exposure attribution later. |
| 7 | Self-hosted CDP | Not supported yet |
| 8 | Messaging providers | Meta WhatsApp Cloud API, iSMS for SMS. Email TBD. |
| 9 | Ask Genie Page Snapshots for Customers / Loyalty | Keep for now |
| 4 | Where Members live | The CDP. The mini program and mobile app are built on it. |
| P6 | Members without the CDP | No. Members exist only for Tenants who pay for the CDP. |
| — | Phone on orders without the CDP | Not recorded. No backfill; the CDP starts from zero (M8). |
| — | Mini program and app without the CDP | CDP-only |
| — | Promotions | Not in the CDP; part of the Menu in POS |
| — | Campaign | A Broadcast, handing out Vouchers or codes, or both |

## Open questions

1. **Consumer channels:** which mini program platform(s)? Are K1–K6 and M9 in v1? Push notifications?
2. **Email provider.**
3. **Deployment model: pool, silo, or both** (shared stack vs dedicated stack per Tenant), and **data residency** requirements. The staff identity provider is decided: self-hosted Keycloak (ADR-021), which works under every option.
4. **POS backend stack:** .NET or Laravel. It affects only the POS ↔ CDP contract tooling, since the contract is language-neutral (OpenAPI for the API, a JSON schema for each event).

## Screens

No mockups yet. Planned:
- Members list and Member profile
- Customer analytics (moved Customers and Loyalty Tabs)
- Segment builder with live count
- Campaign builder (segment, offer, message, schedule)
- Automations (trigger, message, offer, frequency cap)
- Campaign results (direct attribution, gross-profit ROI)
- Vouchers
- Loyalty setup (tiers, rewards, points rules)
- Consent and PDPA requests
