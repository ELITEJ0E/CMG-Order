# Slice W14: formerly provisional (slice map)

Plan: [plan.md](./plan.md), row W14. `provisional.md` (hi-fi v1.0's provisional choices, removed 2026-12-07; `git show e78b25b5:docs/plans/customer-data-platform/provisional.md`) held one row per choice the build made where the design system or the data did not settle it. The audit (BRIEF.md) reported such a row only where v1.1 changed the element since v1.0, so the rest were never checked against v1.1. Each of its 153 rows is checked here against prototype v1.1 and today's code (after W1 to W13 and `c936a15d`), under the user's rule "always follow prototype unless it is a deviation", and lands in one section:

- **Gap rows** (PV-n): ours differs from v1.1 and nothing rules v1.1 out. Build them.
- **Proposed deviation rows** (DV-n): ours differs on purpose, for a reason the design system, the data or a product rule gives; or a HITL, D-number or slice call already backs the difference but `deviations.md` has no row for it (the Why cites it). Proposed only: the coordinator moves the agreed ones into `../deviations.md`.
- **Already done or matching**: W1 to W13 built it, ours matches v1.1, an area inventory numbers it, or a HITL or call backs it and `deviations.md` already has its row.

Where a provisional row splits (part gap, part kept), it lands where its row index entry says (end of file), and the other part is noted in that row. The audit's own "decided" notes (inventory Notes that set a v1.1 difference aside on the audit's say alone) are checked the same way and marked "audit note".

Paths: **P/** is `docs/plans/customer-data-platform/reference/CDP Prototype v1.1/`; **J/** is `apps/cdp/resources/js/`; **A/** is `apps/cdp/app/`; **C** is `apps/cdp/resources/css/components.css`; **H** is `apps/cdp/resources/css/hifi.css`.

Designer files (`*.tokens.json`, `*.tokens.css`) are not touched: every colour below goes in the CDP's own H or `apps/cdp/resources/css/app.css`, as `--series-5`, `--d6` and `--d7` already do (H:421-437).

Money: v1.1's `fmt.m` (P/shell.js:971-974) shows whole ringgit in tables and figure lists; ours shows sen in the Segments pages (PV-24). Edit Details' removal (feedback item 1) is uncommitted work in this worktree (git status: `pages/Members/Edit.vue`, `UpdateMember.php`, `EditMemberTest.php` deleted); W14 does not touch it.

## Gap rows

shell.md · design system and shell

| ID | What differs (v1.1 quoted) | Prototype | Ours | Data | Size |
|---|---|---|---|---|---|
| PV-1 | **Identity colours.** v1.1: Campaign and Broadcast `#5b3fd6` on `#f1edff`, Automation `#0891b2` on `#e6f6fa`, Voucher `#0f766e` on `#e6f6f4`, Segment `#a21caf` on `#fbe9f4`; links-row icons take the record's colour (`.k-seg{--k:#9333ea}.k-vouch{--k:#0f766e}.k-camp,.k-goal{--k:#5b3fd6}.k-auto{--k:#0891b2}.k-mem{--k:#4338ca}.k-tier{--k:#946200}`). Ours: Segment `--d2` #c026d3, Campaign `--d4` #9333ea, Voucher **and** Automation both `--d1` #0891b2 (they collide), all on a 10% tint; Jump Back In links in ink-3. Add `--id-*` pairs to H (not the data colours, which stay for charts) and point `.id-tile--*`, `.elink*` and `.rec-links` at them. The design system has no identity set, so v1.1 applies (Segments agent's (b) alternative rejected for the collision). | P/shell.js:740-751, 5494-5500 | C:3426-3447, 12081-12090, 13266-13271; H:209-213 | UI only | S |
| PV-2 | **Automation tile icon.** v1.1 `idTile('auto')` is `sync` (Lucide refresh-cw), also in search, autoLink and Jump Back In; v1.1 keeps `zap` only for the Trigger box, Earn Rate and Distribution. Swap Tabler `IconBolt` for `IconRefresh` where it marks an Automation; keep it at the three bolt places. | P/shell.js:671-673, 732, 1257, 3325, 3328; P/campaign-page.js:387; bolt kept: P/campaign-builder.html:728, P/campaign-page.js:936, P/tier.html:89, P/voucher.html:54 | swap: J/search.ts:165; J/components/home/RecordTile.vue:12; J/components/shell/RecordSlideIn.vue:81; J/pages/Automations/Show.vue:285-286; Builder.vue:220; Index.vue:267; J/pages/Vouchers/Show.vue:556, 559, 811, 817; J/pages/Campaigns/Show.vue:803, 815; Goals.vue:174, 180; J/pages/Segments/Show.vue:415, 491. Keep: J/components/automations/builder/AutomationFlow.vue:39, Automations/Show.vue:216, J/pages/Loyalty/Tier.vue:111 | UI only | S |
| PV-3 | **Frozen first column** on full-page lists: `.tl-t th:first-child,.tl-t td:first-child{position:sticky;left:0;background:#fff}` (also in v1.0). Ours scrolls the name column away; must sit under `heldHeaders.ts`'s held head. | P/tablefilter.js:328-329 | J/components/list/ListTable.vue:136-137; C:1997-2033 (no sticky-left rule for `.data-tbl--list`) | UI only | S-M |
| PV-4 | **Record header band** (audit note, shell.md:74, decided on the audit's say): v1.1's `.ent-top` is a white band edge to edge with a bottom border, the record's tabs inside it. Ours: `.page-head.record-head` on the page background, no band. The design system has no record header, so v1.1 applies. | P/shell.js:5484 | J/components/page/RecordHead.vue:49 | UI only | M |
| PV-5 | **Orders per Member to two places** (audit note): v1.1 `toFixed(2)` ("3.70"); ours `formatDecimal(opm, 2)` with maximumFractionDigits only ("3.7"). Add minimumFractionDigits for this figure. | P/habits.html:106; P/orders-per-member.html:41 | J/i18n/index.ts:105-106; J/pages/Orders/Habits.vue:85; J/pages/Orders/HabitsMeasure.vue:46 | UI only | S |

members.md · Member profile, Member Trends, Recency

| ID | What differs (v1.1 quoted) | Prototype | Ours | Data | Size |
|---|---|---|---|---|---|
| PV-6 | **More menu: "Allow Marketing Again"** for a member on Do Not Direct Market; ours hides the item. (Export Data in the menu is DV-8.) | P/member.html:279-285 (281) | J/pages/Members/Show.vue:333-335 | existing data | S |
| PV-7 | **Adjust Points reason** is a dropdown: "Points missed on an offline order", "Service recovery", "Duplicate points reversed", "Other", with the hint "A balance cannot go below zero. This member has N points." Ours: a typed reason. | P/member.html:72 | J/components/member/AdjustPointsDialog.vue:59-61 | UI only | S |
| PV-8 | **Can Be Messaged On** shows SMS, WhatsApp and App push chips, and "No WhatsApp: number not on WhatsApp / replied STOP on WhatsApp". Ours: SMS and push only, though `MemberReach::CHANNELS` has whatsapp. | P/member.html:326-330; P/member-data.js:422-430 | J/pages/Members/Show.vue:199-212; A/Customer/Members/MemberReach.php:23 | existing data | S |
| PV-9 | **What They Order** as rank bars: No., Item, Orders, Share, top 5. Ours: a plain list. `RankTable.vue` exists. | P/member.html:363-369; P/shell.js:1675-1690 | J/pages/Members/Show.vue:553-584 | existing data | S |
| PV-10 | **Points tab**: named "Points"; a Points Ledger, then "Points and Vouchers Used" (What, Code, Date, Where, Points). Ours: Ledger facts, Rewards Redeemed, Points History, Wallet. Code shows the voucher's own code where one exists (promo codes are HITL 108). | P/member.html:295, 401-429 | J/components/member/PointsTab.vue:67-208; J/pages/Members/Show.vue:134 | existing data | M |
| PV-11 | **Second-Order Rate spark** on its Member Trends card; ours has none for it. | P/cards-lifecycle.js:52-59, 136-145 | J/analytics.ts:214-225; A/Analytics/MemberMeasures.php:144, 175; A/Analytics/Lifecycle.php:76, 103 | existing data | S-M |
| PV-12 | **A stock with no day before**: "No data for <dates>" or "Data from <day> only" (W2's call kept our copy). | P/period-copy.js:199-200; P/shell.js:3925-3927, 3958 | J/analytics.ts:141, 202 | UI only | S |
| PV-13 | **Cohort Retention**: the dark tooltip, the diagonal and "Month not finished". (The Average is DV-13.) | P/lifecycle.html:143-175, 296-305, 320-334 | J/components/analytics/CohortRetention.vue:82-91, 117 | UI only | S |
| PV-14 | **Recency band drawer** (done in W20, HITL 112: `RecencyBandDrawer.vue`, opened from each band row's name and row on both pages; slice-W20.md): each band row, on the Member Trends card and on the Recency page, opens a slide-in with "Message These Members, Save as Segment, View These Members, the four figures, the band over time, Where These Members Came From, Where These Members Went (the band's row of the stage movement matrix), Members by Tier and Members by Order Channel". HITL 18 dropped the old stage drawer "as the prototype"; v1.1 now has one. | P/recency-band.js:1-6, 104-150; P/lifecycle.html:212; P/recency-detail.html:60-72 | J/components/analytics/RecencyBands.vue:84-103; J/pages/Analytics/Recency.vue:270-274 | new data (stage moves per band) | L |
| PV-15 | **Recency table: Members column bold**. | P/recency-detail.html:68 | Recency.vue:264 | UI only | S |
| PV-16 | **Rhythm choice** reads "<Rhythm>, <count>", and the caption "<Rhythm> only, N members". (The native select vs our kit is DV-30.) | P/recency-detail.html:194-198 | Recency.vue:208 | existing data | S |
| PV-17 | **Histogram bar width** defaults to 3 days; ours 7. | P/recency-detail.html:270 | A/Analytics/RecencyDistribution.php:20 | UI only | S |
| PV-18 | **Narrow Recency table** keeps Cadence and scrolls; ours hides the column. | P/recency-detail.html:257; `v11-gaps/shots-390/recency-detail.proto.txt:7-10` | C:3111-3115 | UI only | S |

orders.md · All Orders and the Order page (J/pages/Transactions/)

| ID | What differs (v1.1 quoted) | Prototype | Ours | Data | Size |
|---|---|---|---|---|---|
| PV-19 | **Labels "Service" and "Subtotal"**; ours "Order Type" and "Gross", in Edit Columns and on the Order page. (Missing City, State, Outlet Type are DV-16.) | P/transactions.html:50, 56 | J/pages/Transactions/Index.vue:87, 113; Show.vue:310 | UI only | S |
| PV-20 | **Heading line** names the Member to staff who may see personal data; ours shows no name. | P/transaction.html:87 | J/pages/Transactions/Show.vue:206-217; A/Customer/Orders/OrderRecord.php:187-204 | existing data | S |
| PV-21 | **Items: a Subtotal row** under the lines. | P/transaction.html:125-133 | Show.vue:262-293 | existing data | S |
| PV-22 | **Payment Breakdown order and labels**: Subtotal, "Service Charge", "SST", Promotion Discount, Grand Total, Paid by, in Title Case; ours lists discounts before charges, in sentence case. (The rates in the labels, the voucher discount row, several Paid-by rows and Refunded/Net are DV-21.) | P/transaction.html:142-147 | Show.vue:125-130, 310 | existing data | S |
| PV-23 | **Points card**: Grand Total, "<Tier> Earn Rate ×", Points Earned, Points Expire (or Expired); no card for a guest. (Spent, points-to-cash and ledger entries are DV-22.) | P/transaction.html:150-157 | Show.vue:347-370 | existing data | S |

segments.md · All Segments, Segment Performance, the builder, the Segment page (J/pages/Segments/)

| ID | What differs (v1.1 quoted) | Prototype | Ours | Data | Size |
|---|---|---|---|---|---|
| PV-24 | **Whole ringgit and one decimal** on the Segments pages: Sales a Month and Room to Grow in whole ringgit, Visits a Month as "2.0"; the Average Order tip says "before vouchers" only with the Mobile App; a missing Sales a Month gets the tip "No visits a month recorded…". Ours shows sen, "2", the tip always, a bare dash. | P/shell.js:971-974; P/all-segments.html:26-30; P/segments.html:91-92; P/builder.html:93 | Index.vue:86-88; Compare.vue:40, 242; Edit.vue:386 (Matching Members' Lifetime Spend) | UI only | S |
| PV-25 | **Rule wording**: "Visit Cadence is Weekly Regulars", and every condition after the first lower-cased ("…and visits a month is at most 1.5"). Ours: the Rhythm Prebuilt Segments read "Usual gap is at most 7 days"; each condition keeps its capital. Add a Visit Cadence fact over `Rhythm::condition()` and use it in `prebuilt.json`. | P/seg-model.js:21, 71-74, 117-121 | J/segments.ts:305-316; `apps/cdp/resources/segments/prebuilt.json`; A/Analytics/Rhythm.php:22-30 | existing data | M |
| PV-26 | **Main Order Channels** column (off by default; "POS, Mini Program, Mobile App"). A run records only `day_part_visits`, so EvaluateSegment must count channels per run. (Main Day Part, Version and Last Saved are DV-26.) | P/all-segments.html:31 | Index.vue:84-91; A/Segments/SegmentRun.php:28 | new data | M |
| PV-27 | **List state and text filters**: v1.1's table keeps search, sort, filters, page and columns for the session (Back from a Segment finds the list as it was), takes a URL filter on any column, and offers "contains" on Segment and Rule. Ours: refs only, `?family=` only, Status and Family filters. `LedgerColumn` already has `contains`. | P/tablefilter.js:192-200, 415, 456-462, 486 | Index.vue:107-112; `packages/ui/src/components/ledger-table/types.ts:18` | UI only | S |
| PV-28 | **Compare Segments' own page** (plan.md "Not built here" moved it to W14): "Back to Segment Performance", "Compare Segments", 2 to 4 equal cards from `?s=`, each with the name (links to the Segment), the rule in muted 13px, Members, Visits a Month (one decimal), Average Order (sen), Sales a Month (whole ringgit), each a bold figure over a 6px bar scaled to the largest of **all** Segments in `['#6f78e0','#3f9c92','#c0739f','#b38b45']`, and "As at <date>"; no period. Reached from the top bar's search only. Build `GET /segments/compare?s=` (`cdp.view`; Segment links only with `segments.build`), a controller over `SegmentComparison::figures()` plus the picked rules and tiers as `SegmentsController::index` passes them, a ~100-line page, and a `subpages` entry under Segment Performance. With no `?s=` see DV-29b. | P/compare-segments.html:12-23; P/shell.js:3200, 3241-3254 | J/search.ts:45-60; J/layouts/CdpLayout.vue:99, 150; `apps/cdp/routes/web.php:126-138`; A/Segments/SegmentComparison.php:56-76; A/Segments/Http/SegmentsController.php:55-80 | existing data | M |
| PV-29 | **Card tabs remembered**: Best Performing's and Visit Cadence's tabs kept for the session (`cdp.stop`, `cdp.srhy`); ours reset. Precedent: J/pages/Campaigns/Performance.vue:116-127. | P/segments.html:94, 102, 114, 129 | Compare.vue:51, 107 | UI only | S |
| PV-30 | **Pick colours** from `COMPARE_COLORS`, so "a pick reads the same here as on every trend page's Compare"; ours a local `PICK_COLORS`. Use J/trend.ts's `COMPARE_COLORS` and `keepSlots`. | P/segments.html:132-135; P/shell.js:4725 | Compare.vue:37-38; J/trend.ts:134 | UI only | S |
| PV-31 | **Narrow screens**: paired cards stack when the container is 940px or less, and the compare table scrolls at 480px minimum under a 560px window. Ours: `.panel-pair` goes two-up from 880px (13 Vue files use it). | P/shell.js:1922; P/segments.html:226 | C:2821-2830 | UI only | S |
| PV-32 | **Searched Members outside the Segment**: "<Field> is <their value> (rule requires <value>).", or "The account is anonymised." / "The member is inactive.", under "…Matching profiles outside this segment:". Ours: "Does not meet: <rule line>." under "Matching profiles outside it:". | P/builder.html:100-124 | Edit.vue:233-241, 352-364 | existing data | M |
| PV-33 | **Matching Members shows 25**; ours 20. | P/builder.html:90 | A/Segments/Http/SegmentsController.php:42 | UI only | S |
| PV-34 | **Duplicate opens an unsaved copy** in the builder, "Duplicate Segment", named "Copy of X", saved only on Save. Ours saves the copy first, so an abandoned duplicate leaves a Segment behind. | P/segment.html:61; P/builder.html:15-25 | A/Segments/Http/SegmentsController.php:252-257 | existing data | S-M |
| PV-35 | **Segment Members' Last Seen** reads "42d"; ours "42d ago". | P/segment.html:129 | Show.vue:578 | UI only | S |
| PV-36 | **Tiles by room**: five across; three at a window of 1240px or less with four or more tiles; two at 1100px; one at 560px. Ours: one under 300px, two from 300px, N from 960px (no three-across step; a phone shows two). | P/segment.html:81-83 | C:5370-5387, 5719-5727 | UI only | S |

vouchers.md · All Vouchers, the Voucher page, Voucher Settings

| ID | What differs (v1.1 quoted) | Prototype | Ours | Data | Size |
|---|---|---|---|---|---|
| PV-37 | **"Issuing From"** (default) and **"Issuing To"** ("Ongoing" when open); ours "Valid From" and "Valid Until". | P/voucher-model.js:152-153 | J/pages/Vouchers/Index.vue:87-88 | existing data | S |
| PV-38 | **All Vouchers' figures, views and period.** v1.1 defaults: Voucher, Status, Type, Distribution, Segments, Issuing From, Valid For, Issued, Used, Use Rate. Edit Columns adds Code, Points Price, Eligible Tiers, Issuing To, Days and Times, Discount Given, Voucher Order Sales, Voucher ROI, Outstanding, Points Spent, Users, New Members, Won Back, Regulars, Back Within 30 and 60 Days, each with its tip. Named views `?view=acquisition` (sorted by New Members), `?view=roi`, `?view=rate`, `?sort=`, and a "View:" chip. The header's period (`period:'live'`) drives the figures. Ours: no period, no views, defaults without Used and Use Rate; Held Now, Terms and Cap are ours only (keep in Edit Columns). Data: `VoucherPerformance::overview($period)['vouchers']` has used, discount, sales, roi, issued, useRate, users, new, wonBack, regular, back30/60; Outstanding as `VouchersController:171`; Points Spent as `RewardsController::withCounts`. Code waits on HITL 108. Previous Period: follow deviations row 50's call (dropped). | P/voucher-model.js:56-70, 127, 143-160; P/vouchers.html:16, 26-30, 49; P/tablefilter.js:425-447, 526 | Index.vue:88-95, 102; A/Customer/Vouchers/Http/VouchersController.php:57-90, 171; A/Customer/Vouchers/VoucherRows.php:24-34; A/Customer/Vouchers/VoucherPerformance.php:108-137, 556-590 | existing data | M |
| PV-39 | **Paging and search**: pages of 50; search also matches code, type and distribution. Ours shows every row and searches the name only. | P/tablefilter.js:276, 415, 606; P/voucher-model.js:165 | Index.vue:135, 154-171 | UI only | S |
| PV-40 | **Voucher Order Sales is "Order value, before the discount"**; ours is collected less refunds. Use the order's gross; ROI moves with it (Campaigns already count before discount, HITL 93). | P/voucher-model.js:61 | A/Customer/Vouchers/VoucherPerformance.php:18-21, uses() near :212 | existing data | S |
| PV-41 | **Breakdown copy**: no description line ("Uses in the chosen dates, by order channel or outlet" goes), and "Top 12 outlets by uses." shown always. | P/voucher.html:183-184 | J/pages/Vouchers/Show.vue:659, 691 | UI only | S |
| PV-42 | **Voucher Settings on the view-section pattern** (SH-16) that every other settings page uses; v1.1 has no Voucher Settings page (ADR-041 keeps ours). | SH-16's pattern (shell.md) | J/pages/Vouchers/Settings.vue | UI only | M |

Slide-ins · loyalty-referrals-content.md · Loyalty

| ID | What differs (v1.1 quoted) | Prototype | Ours | Data | Size |
|---|---|---|---|---|---|
| PV-43 | **Slide-in Profile labels** 128px and wrapping; ours 112px. | P/shell.js:72-73 | C:7422-7426 | UI only | S |
| PV-44 | **Loyalty Performance before any points**: "No points activity yet" / "Loyalty Performance fills in once members earn points." with a "Set Up Loyalty Rules" button; ours shows the generic empty state. (Loyalty off is HITL 37, done.) | P/rewards.html:28 | J/components/analytics/AnalyticsEmpty.vue:18-19; J/pages/Loyalty/Analytics.vue:246-252 | UI only | S |
| PV-45 | **Tier swatches on Loyalty Rules**: `TIERCOL={Bronze:'#b07a4a',Silver:'#9aa0ab',Gold:'#d9a628',Platinum:'#5b6b86'}`; ours the heat ramp (Loyalty Performance's one-hue ramp stays: v1.1 uses `--seq` there). Add the four to H, keyed by tier position. | P/loyalty-settings.html:66, 77, 124 | J/pages/Loyalty/Settings.vue:146; Edit.vue:500; C:5793-5817 (TierChip) | UI only | S |
| PV-46 | **What Members See**: one channel line, "Collect … at X. Spend them as cash off at Y, or on vouchers in the Mobile App.", and no expiry line. | P/loyalty-settings.html:212 | J/loyalty.ts:279-309 | UI only | S |
| PV-47 | **Add Claimable Voucher in Title Case**: "Points to Redeem", "Redemptions per Member", "Last Day to Redeem"; ours sentence case, also in its summary. | P/voucher-builder.html:338-342 | J/pages/Rewards/Edit.vue:86-88, 178-191 | UI only | S |

## Proposed deviation rows

| ID | Area | Prototype shows | CDP does | Why |
|---|---|---|---|---|
| DV-1 | Table headers | The 28 Nov audit draws every table head 44px, `#f8f9fb`, 13px 700 ink (P/shell.js:5466-5468) | The design system's head: 12px 600 ink-3, letter-spacing .02em, 32px on record tables (H:270-274, as the Dashboard's `apps/dashboard/resources/css/hifi.css:271-274`) | Design system wins (plan.md:11); DesignTokensTest keeps the CDP's tokens the Dashboard's |
| DV-2 | Lifecycle stage colours | One set: Active `#0b8c60`, Lapsing `#c2740a`, At Risk `#d1550a`, Dormant `#dc2626` (P/shell.js:1669-1673) | `--cdp-stage-*`: `#0b8c60`, `#c9a000`, `#e2560a`, `#9b1c3c`, Never visited `#8b93a7` (apps/cdp/resources/css/app.css:21-33; J/analytics.ts:13) | v1.1's neighbours sit 12.9 and 13.6 apart (CIEDE2000), under the ΔE 17 rule ours was re-stepped for; ours are 37.2, 31.0, 30.3 apart |
| DV-3 | Tenant tile | The merchant's logo on the product rail; the menu reads "Hungry House / Customer Data Platform" (P/shell.js:828-829, 1147, 1154-1158) | The Tenant's initial on a white tile (J/components/shell/CdpRail.vue:89-97) | No app in the suite stores a Tenant logo (tenant-portal, genie-auth); needs a decision (reply) |
| DV-4 | Person menu (from the Language row) | Name over role, no menu (P/shell.js:1162-1166) | Name over email, a menu with Manage account and Sign out (CdpRail.vue:113-150) | Sign-out and account management need a place; the suite has no roles yet (HITL 110 parked) |
| DV-5 | All Members: number and date filters | Sort and list filters only (P/members.html:58, 491, 535) | From–to filters on numbers and dates (J/pages/Members/Index.vue:162-170, 191; ColumnMenu.vue) | The same column menu as All Orders (D8); a range is how staff ask these |
| DV-6 | All Members and All Orders: CSV Export | No list Export; the top bar's Export only (P/members.html:678-680; P/transactions.html:19) | A list CSV beside the top bar's Excel (Members Index.vue:467-469, 526-528; J/pages/Transactions/Index.vue:219-238, 265) | The top bar's Excel holds only the page on screen (J/components/list/ListTable.vue:117-123); the CSV is the whole filtered list |
| DV-7 | All Members: extra columns | No Segments column; no Gender, Profile Complete, First Visit (P/members.html:36-146) | Segments "as of" the latest run, Gender, Profile Complete, First Visit (Members Index.vue:181, 189, 229-238, 464-466) | Facts the CDP holds that staff filter by; off by default where v1.1 has none |
| DV-8 | Member: Export Data | More menu without it (P/member.html:279-285) | Export Data in the More menu (J/pages/Members/Show.vue:335) | PDPA access requests (ExportMember) |
| DV-9 | Member: Identity | No Gender (backed: HITL 11 for City, State, Addresses) | Gender shown (Show.vue:407-410) | Collected at sign-up; HITL 11 settled the rest of the card |
| DV-11 | Acquisition Funnel colour | brand-400 `#6d6bff` (P/shell.js:1821) | `--bar` `#0600ec` (C:2947) | Backed: HITL 14; design system's bar colour |
| DV-12 | Recency: Never visited | A band row | Left out of the bands, counted in Total Members | Backed: HITL 15 |
| DV-13 | Cohort Retention: Average | An Average row (P/lifecycle.html:264-270) | Its own average (CohortRetention.vue:53-60) | To check in build: kept only if ours is the better figure (e.g. weighted by cohort size), else it becomes a gap row |
| DV-14 | Recency: spark colour | P/shell.js:4668-4676 | The design system's spark (J/pages/Analytics/Recency.vue:94, 269) | Design system wins (plan.md:11) |
| DV-15 | All Orders: default total | Grand Total (P/transactions.html:59) | Net Total (A/Customer/Orders/OrderColumn.php:45) | Backed: slice 12d |
| DV-16 | All Orders: outlet columns | City, State, Outlet Type (P/transactions.html:46-48) | None | No outlet list yet (D13) |
| DV-17 | All Orders: column menus | Sort only (P/transactions.html:40-41) | Sort and from–to filters | Backed: D8 |
| DV-18 | All Orders: search | Outlet name and city (P/transactions.html:83-84) | Order number and outlet ID (A/Customer/Orders/OrderQuery.php:185-193) | No outlet names (D13) |
| DV-19 | Order: status chip | Paid or Refunded (P/transaction.html:60-61, 92) | The order's own status (J/pages/Transactions/Show.vue:57-59, 194) | The POS sends voided and part-refunded orders too |
| DV-20 | Order: Order Details | Outlet Type, City, State | No outlet facts (D13); adds Completed At, Voided At, Member ID, Tier, Items, Captured Offline, Version | What the POS contract carries |
| DV-21 | Order: Payment Breakdown (part of PV-22) | "Service Charge, 10%", "SST, 6%", one Paid-by line (P/transaction.html:142-147) | No rates in labels; a voucher discount row; one row per payment; Refunded and Net | The POS sends amounts, not rates; real orders split payments and refund |
| DV-22 | Order: Points (part of PV-23) | Earned and expiry only (P/transaction.html:150-157) | Also points spent, points-to-cash and each ledger entry | The ledger is the record of truth |
| DV-23 | Order: Voucher card | None | Each Voucher copy used and the Campaign or Automation credited | Backed: ADR-034 |
| DV-24 | All Segments: In Use | A Campaign not in Draft, plus an Automation by trigger (P/seg-model.js:159-175) | Sends not cancelled, plus Automations, with a hover count (J/pages/Segments/Index.vue:26, 229) | Backed: HITL 22 |
| DV-25 | All Segments: note under the list | None | "Members as each Segment's latest run counted them, to <date>" (Index.vue:238-240) | Counts are as at a run, not live |
| DV-26 | Segments: versions | No versions anywhere | A Versions card and "Changed rules save as a new version…" (Edit.vue:335, 435-442); Version, Last Saved and Main Day Part columns (Index.vue:89-91) | Runs and sends name the version they used |
| DV-27 | Visit Cadence: Rhythm Not Yet Known's sales | "—" with "No visits a month recorded…" (P/segments.html:110, 117, 126-127) | Their real sales a month (Compare.vue:134, 156) | v1.1 models sales; the CDP has the orders |
| DV-28 | Visit Cadence colours | `--seq-6`..`--seq-3`, `--line-2` for not known (P/segments.html:111) | `--data-1`, `--heat-5..3`, `--axis` (Compare.vue:110-116) | Design system's sequential steps |
| DV-29 | Segment Performance: Compare's first picks; (b) Compare Segments with no `?s=` | SEG-006, 015, 007 (P/segments.html:132-135); an empty page (P/compare-segments.html:13) | The three largest Segments with figures (Compare.vue:167-173), and the same three on PV-28's page | The prototype's codes name its sample Segments; an empty page helps no one |
| DV-30 | Form kit | Kit `.inp`, `.dd-*` in brand purple; native selects (P/builder.html:30, 65-71; P/recency-detail.html:242) | Design-system controls, 36px, Beely Blue focus (J/components/form/) | Design system wins (plan.md:11) |
| DV-31 | Form sections fold | At an 860px window (P/theme-v12.js) | When the form card is 640px or less (C:4020-4026) | The design system's container query |
| DV-32 | Segment conditions | v1.1's fields incl. modelled ones (Marketing status, Kiosk share; P/seg-model.js:19-52) | The CDP's Member facts with units, between, windows (A/Segments/Fact.php; J/segments.ts:39-100) | Conditions use facts the warehouse computes; extends rows 28-29 |
| DV-33 | Segment page: Edit Rule | Always "Edit Rule" (P/segment.html:59, 117) | "View Rule" read-only for Prebuilt and archived (Show.vue:374, 437; Edit.vue:57) | Prebuilt are Genie's; archived are not run |
| DV-34 | Segment Breakdown: Average Order | Mean of members' own averages; fixed channel order; no "No tier" (P/segment.html:93-111) | Paid over 91 days ÷ Visits; channels most first; a "No tier" row (Show.vue:256-288) | Average Order is spend per Visit across the CDP |
| DV-35 | All Vouchers: Type | v1.1's type list | Amount off, Percentage, Cash, Bonus points (VC-10) | Backed: D4, the types the CDP issues |
| DV-36 | All Vouchers: Distribution, Segments | One distribution and target Segments per Voucher | "Given Through" and "Segments" from the issues and Rewards (Index.vue:68-86) | Backed: HITL 26 |
| DV-37 | All Vouchers: Voucher Settings button | Add Voucher only | Voucher Settings before Add Voucher | Backed: HITL 47 |
| DV-38 | Voucher page: Issues tab | Performance, Terms (P/voucher.html:26) | Plus Issues (J/pages/Vouchers/Show.vue:202-207, 836) | Each give by a Campaign, Automation, Reward or staff is auditable |
| DV-39 | Voucher page: actions | "…" holds Duplicate only (P/voucher.html:40-43) | "…" holds Edit, Duplicate, End Voucher (Show.vue:524-531) | Backed: HITL 63 |
| DV-40 | Voucher: Repeat Orders | No "Too Soon to Tell" (P/voucher.html:170-173) | "Too Soon to Tell" (Show.vue:371-377; VoucherPerformance.php:460) | A recent use cannot show a 30-day return yet |
| DV-41 | Slide-in URL | No URL (P/shell.js:583-588; P/slidein.js:317-352) | `?preview=` (J/records.ts:5-10, 66-95) | A shared link reopens it; Back closes it |
| DV-42 | Loyalty Performance: staff row | Points In and Out without staff (P/rewards.html:79-82) | "Added or Taken by Staff" when not zero (Analytics.vue:136-143) | Otherwise In and Out don't sum to the change |
| DV-43 | Loyalty Rules: edit pages (widen row 17) | Card footers (P/loyalty-settings.html:98, 116, 131, 135) | `/loyalty/edit/{points\|tiers}` with the pinned bar's buttons (`apps/cdp/routes/web.php:118`; J/pages/Loyalty/Edit.vue:300-312) | Row 17's reason |
| DV-44 | Points-to-voucher | Rows (HITL 44; row 57 covers the first column only); Ready tab (F5's call, campaigns-v1.1.md:126); search; Points Spent (row 40) | As built (J/pages/Rewards/Index.vue:114, 134) | Backed; widen rows 57 and 40, add Ready |
| DV-45 | Status chips (audit note, shell.md:74) | Per-status icons and grey tags (P/shell.js:4030-4068, `ST_ICON`) | The design system's dot | Backed: K4 and F-slice calls (campaigns-v1.1.md); no row yet |
| DV-46 | Dialog frame (audit note) | Title over a hairline, tinted footer, destructive action at the left (P/shell.js:4226-4230) | The design system's Dialog (`packages/ui/src/components/dialog/DialogFooter.vue:16-19`) | Design system wins (plan.md:11) |
| DV-47 (call, W14a) | Member: Points tab (part of PV-10) | Points Ledger and "Points and Vouchers Used" (What, Code, Date, Where, Points) only; ledger lines Earned, each adjustment, Spent as Cash, Spent on Vouchers, Expired (P/member.html:401-429) | Below them, Points History (every ledger entry) and the Wallet (each copy held, used or expired); ledger lines also for an opening balance, profile bonuses, referrals, given back and taken back when not zero; no Code column (J/components/member/PointsTab.vue) | The ledger's entries are the record of truth (as DV-22); held Vouchers show nowhere else; no Voucher carries a code until HITL 108, so the column would be all dashes |

## Already done or matching

Design system and shell
- 13 Section tabs: ListTabs matches `.tl-vt` (24px gap, 14px 500, active 600 `#0600ec` with a 2px underline, count pill): P/tablefilter.js:303-309 vs C:1941-1995; record tabs as `.utabs` (K6a).
- 18 Page header: title in the top bar, `.pbar` with scope and actions (P/shell.js:1138, 1485-1487; P/members.html:18) vs PageBar.
- Top bar's right side: W3b and W3c (topbar.md TB-1..TB-9).
- Sidebar pages: v1.1's NAV (P/shell.js:768-801) matches CdpLayout.vue's groups; Voucher Settings off the menu is HITL 47; the fake phone is dev only (A/Messaging/FakePhone.php:6-23).
- Language: neither has one ("gone, Ivy, 17 Nov"); the person menu is DV-4.
- Audit notes: Compare Segments name wrap, `overflow-wrap:anywhere` (C:3929-3935, segments.md:58); toast top centre in both (P/styles.js `.toast`; `packages/ui/src/components/sonner/Sonner.vue:10`); campaigns.md:207-218 all HITL- or K-backed.

All Members
- Referrals column: HITL 5, built (A/Customer/Members/MemberColumn.php:54; Index.vue:198-201, 251).
- A tab: Index.vue:336-361 vs P/members.html:375-376.
- Ticks in a column menu: match.
- Page size: A/Customer/Members/MemberListQuery.php:17-18 vs P/members.html:177.

Member profile
- Heading: MB-6 (Show.vue:316-377).
- KPI cards: match.
- Engagement: deviations row 18.
- Orders by Month: Show.vue:541-551.
- Activity tab: D5.

Recency
- Histogram: match (parity.spec.ts:565).

All Orders and Order
- Tabs: A/Customer/Orders/OrderLedger.php:49-61.
- Order numbers, outlets: D13 and HITL 58 (IDs until names come; plan.md "Not built here", MB-14).
- Opening an order from a list: W5 (J/pages/Transactions/Show.vue:151-158).

All Segments: none beyond the gap and deviation rows.

Segment Performance
- KPI row: none in both (P/segments.html:18; Compare.vue:295-405).
- Best Performing Segments: top five by three tabs (P/segments.html:89-103; Compare.vue:49-101); money is PV-24.
- Visit Cadence: P/segments.html:105-130 vs Compare.vue:103-163.
- Visits and Average Order: doubling ticks and bubble sizes (P/segments.html:137-154; J/components/charts/ValueMap.vue:62-87).
- Add to Compare at four: "Four picked: remove one to add another" (P/segments.html:177, 197; Compare.vue:367-368); the provisional's "not drawn" is stale.

Builder
- Builder layout: the same 640px work-column rule (P/builder-frame.js:135, 146-149; C:4778-4787).
- Description, Any-of groups, Lead words: deviations row 29 (Edit.vue:272-274, 284-313).
- Summary: W7, with Average Lifetime Spend (Edit.vue:403-433).
- Save state: Not saved yet, No changes, Unsaved changes (P/builder-frame.js:85-99; J/unsaved.ts:226).
- Cancel and Back: P/builder.html:23 vs Edit.vue:92.
- Empty rule: HITL 24, built to the prototype (A/Segments/Http/TakesRules.php:37).

Segment page
- Address: routes correspond (P/segment.html:20, 92; Show.vue:76-87); Duplicate is PV-34.
- Heading: SG-11 (Show.vue:363-369).
- Use in a Campaign: F3 (Show.vue:373).
- Rule: P/seg-model.js:124-129 vs Show.vue:435-458.
- Segment Trend: HITL 25, built as the prototype (Show.vue:465-471).
- Used In: F3 (Show.vue:214-254, 474-505).

Edit Details
- The page, Fields: removed as v1.1 (feedback.md item 1); uncommitted in this worktree.

All Vouchers
- Tabs: Running, Scheduled, Paused, Ready, Draft, Ended (P/voucher-model.js:164; Index.vue:140-152).
- Valid For: deviations row 34.
- Period: PV-38.

Voucher page
- Trend: HITL 30.
- Period: match.
- Profile: VC-12, deviations row 40.
- Terms tab: HITL 26.
- Edit form: VC-19.
- Save bar: VC-16 (Edit.vue:590-599).

Loyalty Performance
- KPI cards, Liability, Period, By Tier: match.
- Tier colours: v1.1 now uses one hue, `--seq` (P/rewards.html:100, 104), as ours (J/analytics.ts:72-76).
- Loyalty off: HITL 37 (Analytics.vue:246-252); the empty copy is PV-44.

Loyalty Rules
- The page: deviations row 55.
- Tier Members: match.
- Related Reward Pages: D5, deviations row 53.
- Points expiry: match.

Points-to-voucher
- The list, Columns shown: W11 (Index.vue:114).
- A saved Reward's Voucher: match.

Record slide-ins
- The body: HITL 48.
- Size and place: C:7040-7057; H:91, 101-102 vs P/shell.js:1347.
- Reflow at 400: match; labels are PV-43.
- Where it opens: HITL 49 (J/records.ts:12-27).
- Inside it: live redraw (records.ts:305-345; RecordSlideIn.vue:134-154; P/slidein.js:261, 290-313).
- Focus: RecordSlideIn.vue:102-112, 195-197, 222-223.

## Tests

Pest (apps/cdp/tests/Feature/):
- Vouchers/VouchersTest.php: PV-37, PV-38 (the period's figures per row, named views, Points Spent, Outstanding), PV-39.
- Vouchers/VoucherPerformanceTest.php: PV-40 (Order Sales before the discount; ROI).
- Segments/CompareTest.php: PV-28 (route, `?s=` of 2 to 4, bar maxima over all Segments, links only with `segments.build`).
- Segments/SegmentsTest.php: PV-26 (channels per run), PV-33, PV-34 (Duplicate saves nothing until Save).
- Segments/RulesTest.php, PrebuiltSegmentsTest.php: PV-25 (Visit Cadence fact, Prebuilt rules).
- Segments/SegmentFactsTest.php: PV-32 (an outside Member's own value).
- Members/MemberProfileTest.php, Members/DoNotDirectMarketTest.php: PV-6, PV-8, PV-10.
- MembersTest.php: PV-7 (the reason from the list).
- Analytics/MemberMeasuresTest.php, LifecycleTest.php: PV-11; RecencyDistributionTest.php: PV-17, PV-16, PV-14.
- Transactions/TransactionsTest.php: PV-20 (name only with personal-data permission).

UI (apps/cdp/tests/ui/specs/, `pnpm test:ui`):
- parity.spec.ts: PV-1 (tile and links colours), PV-3; tables.spec.ts: PV-3 with held headers.
- shell.spec.ts: PV-2 (search's Automation icon); record-pages.spec.ts: PV-4; measure.spec.ts: PV-5.
- slide-in.spec.ts: PV-43.
- member-trends.spec.ts: PV-11, PV-12, PV-13, PV-14.
- journeys/members.spec.ts: PV-6 to PV-10, PV-15 to PV-18.
- columns.spec.ts: PV-19; record-pages.spec.ts: PV-20 to PV-23.
- journeys/segments.spec.ts, segment-page.spec.ts: PV-24 to PV-36.
- journeys/vouchers.spec.ts: PV-37 to PV-42.
- journeys/loyalty.spec.ts: PV-44 to PV-46; journeys/rewards.spec.ts: PV-47.
- tests/ui/pages.ts: add `/segments/compare?s=`.

## Row index

Every provisional row, by its section in provisional.md, to where it landed (c = Already done or matching).

- Design system: 5 PV-1 · 13 c · 14 PV-3 (head style DV-1) · 18 c · 20 DV-2
- Shell: Top bar c · Tenant tile DV-3 · Sidebar c · Language c (DV-4)
- All Members: Referrals c · A tab c · Filters DV-5 · Ticks c · Export DV-6 · Segments as of DV-7 · Page size c
- Member profile: Heading c · More menu PV-6 (DV-8) · Adjust Points PV-7 · KPI c · Identity DV-9 · Can Be Messaged On PV-8 · Engagement c · Orders by Month c · What They Order PV-9 · Activity c · Points and Vouchers PV-10
- Member Trends: Period: v1.1's presets on the shared filter (W16; DV-10 dropped, feedback item 2) · Second-Order Rate PV-11 · Stock PV-12 · Funnel DV-11 · Recency Distribution PV-14 (done, W20) · Cohort PV-13 (DV-13)
- Recency: Band rows PV-14 (done, W20) · Band row button PV-14 (done, W20: a chevron column for the Segment column, the Segment action in the drawer) · Members column PV-15 · Change, Trend DV-14 · Rhythm PV-16 (DV-30) · Bar width PV-17 · Histogram c · Never visited DV-12 · Narrow PV-18
- All Orders: Default columns DV-15 · Edit Columns PV-19 (DV-16) · Column menus DV-17 · Search DV-18 · Export DV-6 · Tabs c · Order numbers c
- Order: Opening c · Status chip DV-19 · Heading line PV-20 · Order Details DV-20 · Items PV-21 · Payment Breakdown PV-22 (DV-21) · Points PV-23 (DV-22) · Voucher DV-23
- All Segments: In Use DV-24 · Figures PV-24 (DV-25) · Rule PV-25 · Extra columns PV-26 (DV-26) · Identity tile PV-1 · Paging, filters PV-27
- Segment Performance: compare-segments.html PV-28 · KPI c · Best Performing c (PV-24) · Visit Cadence c · Not Yet Known's sales DV-27 · Not-known colour DV-28 · Tabs PV-29 · Visits and Average Order c · Compare Segments DV-29 · Pick colours PV-30 · Add at four c · Narrow PV-31
- Builder: Form kit DV-30 · Sections fold DV-31 · Layout c · Description c · Conditions DV-32 · Any-of c · Lead words c · Matching Members PV-33 (PV-24) · Searched outside PV-32 · Summary c · Versions DV-26 · Save state c · Duplicate, Archive, Restore PV-34 · Cancel and Back c · Empty rule c
- Segment page: Address c · Heading c · Edit Rule DV-33 · Use in a Campaign c · Rule c · Segment Trend c · Used In c · Breakdown DV-34 · Members PV-35 · Tiles by room PV-36
- Edit Details: The page c · Fields c
- All Vouchers: Tabs c · Type DV-35 · Distribution, Segments DV-36 · Issuing From PV-37 · Valid For c · Figures PV-38 · Period c (in PV-38) · Settings DV-37 · Identity tile PV-1 · Paging PV-39
- Voucher page: Tabs DV-38 · Trend c · Figures PV-40 · Period c · Repeat Orders DV-40 · Breakdown PV-41 · Profile c · Terms c · Actions DV-39 · Edit form c · Save bar c · Voucher Settings PV-42
- Loyalty Performance: KPI c · Liability c · Period c · Points In and Out DV-42 · By Tier c · Tier colours c · Loyalty off c (PV-44)
- Loyalty Rules: The page c · Tier Settings PV-45 · Tier Members c · Related Reward Pages c · Edit pages DV-43 · Points expiry c · What Members See PV-46
- Points-to-voucher: The list c · Rows DV-44 · Columns c · Tabs DV-44 · Search DV-44 · Points Spent DV-44 · Add Claimable Voucher PV-47 · Saved Reward's Voucher c
- Slide-ins: Body c · Size c · Reflow c (PV-43) · Where it opens c · The URL DV-41 · Inside it c · Focus c
- Audit notes: shell.md:74 PV-4 · Orders per Member PV-5 · dialog frame DV-46 · status chips DV-45 · name wrap, toast, campaigns.md list c
