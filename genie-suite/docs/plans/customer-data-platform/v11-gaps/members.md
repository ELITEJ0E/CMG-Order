# v1.1 gaps: Members (MB)

Prototype paths are under `reference/CDP Prototype v1.1/`; ours under `apps/cdp/resources/js/` (`Pages/` is `pages/` on disk too).
v1.0 → v1.1 diffs: `member.html` (288 lines), `members.html` (61), `import.html` (40). `lifecycle-v3.html` changes only one italic style and is not a product page. `lifecycle.html`, `recency-detail.html`, the eight measure pages, `acquisition-funnel.html`, `reachable-members.html`, `cards-lifecycle.js`, `member-data.js` and `recency-band.js` are unchanged since v1.0.

## Member Trends (`lifecycle.html` → `Pages/Lifecycle/Index.vue`, /lifecycle)

No gaps. Every card, KPI, funnel row, band row and cohort cell matches. The differences left (period default, Second-Order Rate spark, bar colour, Never visited) are in `provisional.md` § Member Trends.

## Measure pages (`members-total`, `new-members`, `active-members`, `active-rate`, `second-order-rate`, `lapsing`, `came-back`, `went-quiet` .html → `Pages/Lifecycle/Measure.vue`, /lifecycle/<measure>)

No gaps. Each page's Compare with options, breakdown tabs and columns match. Total Members' *Became Inactive or Anonymised* compare line was dropped by decision (`archive/hitl-closed.md:503`).

## Acquisition Funnel (`acquisition-funnel.html` → `Pages/Lifecycle/Funnel.vue`, /lifecycle/acquisition-funnel)

No gaps.

## Recency Distribution (`recency-detail.html` → `Pages/Lifecycle/Recency.vue`, /lifecycle/recency)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| MB-24 | Members by Recency Band: Members, Share and Change sort from their headers (↕), as every record table in the kit does (T12) | `recency-detail.html:57-60`; `tablefilter.js:780-845` (`sweep`) | `Lifecycle/Recency.vue:184-206`: plain headers | UI only | S |

Band row chevrons and drawer, Rhythm pill, bar width and Never visited are decided (`provisional.md` § Recency Distribution).

## All Members (`members.html` → `Pages/Members/Index.vue`, /members)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| MB-1 | View tabs have no tooltips. In v1.1 each tab's definition shows on hover: All (open accounts only), each stage's rule, Reachable, New in the Last 28 Days, Closed | `members.html:341-352, 388-397, 432` | `components/list/ListTabs.vue:22-35`: no `tip` on `ListTab`; `Members/Index.vue:256-264` | UI only | S |
| MB-2 | The Reachable tab is missing its **Who can get each broadcast channel** link, which opens the **Reachable Members** drawer. The drawer holds: a link to *Reachable members over time* (MB-25); **Who you can reach** (a stacked bar and rows by channel combination, then the Reachable total); **Who you can't reach** (No marketing consent, Do Not Direct Market, each a count, a %, and a link that filters the list); **How each broadcast channel performs** in the period (Reachable, Messages, Ordered After, Opt-Outs, Cost / Message, Cost / Order, plus a footnote); and a **Show Reachable Members** button | `members.html:435, 441-468` | none | Existing data: counts by consent channel and DND from `MemberList`/`member_consents`. Per-channel performance is in the Campaign sends: aggregate what `CampaignChannelRow` (`components/campaigns/performance/MessagingChannels.vue`) holds per Campaign over the period. SMS and push only (no WhatsApp: `provisional.md` Can Be Messaged On) | L |
| MB-3 | Column headers have no tooltips. v1.1 gives a tip (from `member-kpis.js`) to Mobile, Status, Orders, Sales, Average Order Value, Visit Cadence, Points Held, Referred By, Preferred Outlet, Preferred Order Channel, Acquisition Source, Acquisition Outlet, Joined, App Account and Marketing. The labels also follow the registry: **Sales** (ours *Total Spent*) and **Joined** (ours *Joined Date*) | `members.html:40-146` (`ttl:MT(...)`), `:495` (`th data-tip`); `member-kpis.js:26-61` | `Members/Index.vue:145-190`; `components/list/ListTable.vue:119-143` and `packages/ui/src/components/ledger-table/types.ts:35-48` have no tip field | UI only (a `tip` on `LedgerColumn` and in `ListTable`'s header) | M |
| MB-4 | Status, Tier and Marketing cells are chips in v1.1: `stageChip` (a stage pill, Inactive and Anonymised too), `tierChip` (a tier pill) and `consentChip` (Consented, or the DND / No consent tone). Ours shows a dot plus the word, plain text and plain text | `members.html:57, 88, 146`; `shell.js:4056-4073` | `Members/Index.vue:396-405` (stage, consent), `:163` (tier) | UI only | S |
| MB-5 | Edit Columns lacks **Preferred Day Part**, **Preferred Payment** and **Addresses** (count) | `members.html:104-111` | none (`Members/Index.vue:184-186` has Outlet, Order Channel and Order Type only) | Day Part and Addresses: existing data (`cdp_member_profile.main_day_part`, which Show already gets as `preferences.mainDayPart`; the `member_addresses` count). Payment: new data, a `main_payment` column in `cdp_member_profile.sql` from the orders' payments | M |

## Member (`member.html` → `Pages/Members/Show.vue`, /members/{id})

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| MB-6 | The record header is v1.0's mobile number with a sentence under it. v1.1 has the white record header: an **initials tile** (an ID tile with no name), the mobile, then a **stage chip** whose hover gives the Status tip with this member's rhythm (`BASIS`), and the actions at the right. Under it is the **links row** that replaces the caption: Name; Tier (links to the tier page, tip "Earns ×N points per RM 1 spent"); Joined <date> (tip "Joined through <source>"); **Referrals: N successful** (opens the Referrals tab); and **Referred By** (opens that member). The tabs sit straight under it, above the four figures | `member.html:273-295`; `shell.js:734-737` (`initialsTile`), `:4089-4117` (`entityLinks`) | `Members/Show.vue:136-145` (caption), `:273-301`, `:311` (tabs under the KPIs); `components/page/RecordHead.vue` is not used here and has no member or initials kind | Existing data. Stage, tier, join and referredBy are on the props already. Each link goes to the tier page (`/loyalty/tiers/{code}`). The successful-referral count needs a prop: `referrals.friends` holds only the latest rows | M |
| MB-7 | The More button is now a ⋯ icon button ("More actions"), as on the other record pages. Ours reads "More ▾" | `member.html:278` | `Members/Show.vue:282` | UI only | S |
| MB-8 | The KPI label is **Sales** (ours *Sales (Total Spent)*). The KPI tips come from the registry (`member-kpis.js`), so this page, All Members and the order page say the same thing | `member.html:298-305`; `member-kpis.js:28-35` | `Members/Show.vue:148-168` | UI only | S |
| MB-9 | The Profile caption reads "Contact, consent, habits and sign-up, as at <date>". Ours: "Every field the CDP keeps on them", with no as-at date | `member.html:312` | `Members/Show.vue:314` | UI only (as-at date: `preferences.asOf` or today) | S |
| MB-10 | Consent ▸ Marketing is a **consent chip** (Consented / Do not direct market / No consent), with the DND source under it. Ours lists the agreed channels as text | `member.html:324-325` | `Members/Show.vue:357-369` | UI only | S |
| MB-11 | Consent ▸ Can Be Messaged On shows the reachable channels as grey **chips**, then one muted line for each channel that can't be used ("No app push: no app account"). Ours: a ✓/✗ list with the reason in brackets | `member.html:326-330`, CSS `:437-438` | `Members/Show.vue:370-380` | UI only | S |
| MB-12 | The Engagement group drops Status, Tier, Orders, Sales, Average Order Value and Points Held, which the header and the figures now show (28 Nov audit). It keeps Last Seen, Visit Cadence and App Account. Ours still repeats all six | `member.html:333-341` | `Members/Show.vue:392-437` | UI only | S |
| MB-13 | Preferences lacks **Preferred Payment** | `member.html:345` | `Members/Show.vue:212-222` | New data: a `main_payment` column in `cdp_member_profile.sql` (as MB-5) | M |
| MB-14 | What They Order shows POS item codes (ICE-LEMON-TEA) where the prototype shows item names. The Orders tab shows outlet codes where it shows outlet names | `member.html:363-369`, `:382-390` | `Members/Show.vue:231`; `components/member/MemberOrders.vue:19`; `app/Customer/Orders/OrderNames.php:18-21` returns no names | New data: names from the POS menu and an outlet list (slice 12d D1/D13; `OrderNames` has no producer) | L |
| MB-15 | Delivery Addresses: each address is a row with hairlines, the type in bold with a **Primary** pill, and the address on one comma-joined line. Ours: uppercase chips, with the address over four lines | `member.html:372-377`, CSS `:434-436` | `Members/Show.vue:531-548` | UI only | S |
| MB-16 | Orders tab: every column of Order Transactions sorts from its header (Order No, Date, Order Channel, Outlet, Amount, Points Earned, Running Total, Points Expire). A sort applies to the whole list and returns to page 1; the running total stays tied to each order | `member.html:217-238, 386-394, 450-461`; `tablefilter.js:787-794` (`data-sort="self"`) | `components/member/MemberOrders.vue:22-31` (no `sortable`), `:57-66` (fixed sort) | Existing data: a sort parameter on `MemberRecord::orders` (`app/Customer/Members/MemberRecord.php:114`) | M |
| MB-17 | Orders tab: the Points Earned header has a tip ("Points from the order's grand total at the <tier> rate of ×N per RM 1") | `member.html:390`; `member-kpis.js:64-67` | `components/member/MemberOrders.vue:28` | UI only (needs MB-3's header tip) | S |
| MB-18 | Referrals tab: Friends They Referred columns now read Friend, **Status**, Invited, First Order (Status moved second). Ours: Friend, Joined, First Order, Status | `member.html:201-207` | `components/member/ReferralsTab.vue:102-131` | UI only | S |
| MB-19 | Referrals tab with no referrals: one card titled **Referrals** with one muted line, "No referrals yet. Invites are sent from Refer a Friend in the Mobile App." or "This member has no app account, so they can't invite friends yet." Ours keeps the Friends They Referred card with "No friends have joined with their code yet." | `member.html:196-198` | `components/member/ReferralsTab.vue:99-100` | UI only (app account: `devices !== null` or a flag) | S |
| MB-20 | ⋯ ▸ Replace Mobile Number is a dialog: New Mobile Number, then a guard list ("An OTP goes to the new number. The number changes only when the member confirms the code…"), and **Send OTP**. Ours opens Edit Details at `#phone` and changes the number on save, with no OTP | `member.html:75-80, 116-124` | `Members/Show.vue:290-292`; `Members/Edit.vue:51-61` | New backend: an OTP to the new number and a confirm step before `members.update`. It can follow `AddMemberController` start/confirm | M |

Adjust Points (the ⋯ menu's sibling): v1.1 changed only the frame and the reason control (see Reopened). Our dialog has every field, and the floor rule is enforced in `PointsLedger::adjust`. No gap.

## Import Members (`import.html` → `Pages/Members/Imports/Index.vue` /members/imports, `Imports/Create.vue` /members/imports/create)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| MB-21 | Import History: Type is a tag chip | `import.html:177` | `Members/Imports/Index.vue:40-48` (plain text) | UI only | S |
| MB-22 | New Import is relabelled in v1.1. Step 1's sections: **Import Type** (ours "What are you importing?"), **File** ("The file"), **Template Columns** ("Template columns (Customer profiles)"). Step 2's card is **Map Columns**, with no caption (ours "2. Check & map columns" with a caption). The mapper head reads **Required Fields**, with "Map N required fields to import" (ours "Required fields for <kind>", "…below…"). The table reads **File Column**, Sample Value, Beely Field, **Status**; then "Choose Field" and "Do Not Import". Summary has no caption (ours "Every row is checked"); the four rules are shorter; and the Columns row says "All required fields matched" | `import.html:28-35, 92-95, 99, 111-117, 124, 127` | `Members/Imports/Create.vue:164, 232, 256-257, 262-263, 275, 338, 378-380, 401-404, 417, 473, 483-486` | UI only | S |
| MB-23 | Step 2's Status cells are chips: **Matched** (positive) and **Skipped** (the ended chip), beside Needs mapping. Ours: a green ✓ word and plain grey text | `import.html:97` | `Members/Imports/Create.vue:423-425` | UI only | S |

## Reachable Members (`reachable-members.html` → no app page)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| MB-25 | This page is missing (it opens from MB-2's drawer, "Reachable members over time"). It is a measure page with Back to All Members. It shows the **Reachable Members Trend** (the figure, its change against the previous period, a trend line), with Compare with **Total Members** on the left scale. Then the **Reachable Members Breakdown**, one tab, *Broadcast Channels*: Broadcast Channel, Reachable Members (with a bar), Share of Reachable and Change, for SMS, WhatsApp and App push (a member can be on several) | `reachable-members.html:8-18`; capture `shots/reachable-members.proto.png` | none | New data: a daily count of reachable members, overall and by channel. The warehouse keeps only today's consent: the same lack as HITL 102 (`hitl.md:55`). In the CDP the channels are SMS and push only | L |

## Reopened

- **All Members' Referrals column** (`provisional.md:28`, HITL 5: "the Member list holds no referral counts"). Referrals are built now (D5: `referrals` table, All Referrals). So the v1.0/v1.1 default **Referrals** column (`members.html:79`) and the **Referred By** column (`members.html:82`, a text filter) have data, and the premise of the decision no longer holds.
- **Adjust Points' reason** (`provisional.md:42`: a typed reason, where the prototype has a list). v1.1 replaced the native select with the kit's dropdown, with the same four reasons (`member.html:69-73`). The control changed, but the list did not, so the decision can stand unless the list is wanted.
- **Member profile Heading and More menu** (`provisional.md:40-41`). v1.1 changed both since v1.0: the header in MB-6 and the ⋯ button in MB-7. The extra item (Export Data) stays as decided; Edit Details was removed on 2026-12-08 (feedback.md item 1).
- **Engagement: First Order in place of App Account** (`provisional.md:46`). v1.1 also removed six fields from this group (MB-12). The First Order choice is unaffected.
- **Tabs style.** v1.1 draws underline tabs (`utabs`). K6a decided that the prototype's underline tabs are `SegTabs` (`campaigns-v1.1.md:105`), so only their position (MB-6) is reported.

## Shared pieces

- **Header tooltips on list columns** (MB-3, MB-17): v1.1 `tablefilter.js` puts `data-tip` on `th` (`members.html:495`). Ours: `LedgerColumn` (`packages/ui/src/components/ledger-table/types.ts`) and `components/list/ListTable.vue` have no tip. This affects every list built on `ListTable` (All Orders, All Referrals and others).
- **View tab tooltips** (MB-1): v1.1 `.tl-vt` buttons carry `data-tip` and `data-tip-h`. Ours: `components/list/ListTabs.vue`.
- **Record header with links row** (MB-6): v1.1 `shell.js` `entityLinks` and `initialsTile`. Ours: `components/page/RecordHead.vue`, which already serves Segments, Tier, Voucher, Campaign and Automation pages. It needs a member kind with initials, and `Members/Show` needs to move onto it.
- **Stage, tier and consent chips** (MB-4, MB-6, MB-10): v1.1 `shell.js:4051-4073` (`tagChip`, `stageChip`, `tierChip`, `consentChip`), also used by `transactions.html` and `builder.html`. Ours has only `.status-chip` (`resources/css/components.css:3161`), with no stage, tier or consent variants.
- **Sortable record tables, T12** (MB-16, MB-24): v1.1 `tablefilter.js` `sweep` makes every `.tw table` that isn't a list sort from its headers. Ours: only `ListTable`, `MeasureBreakdownCard`, `ContributionPartsCard` and `MessagingChannels` sort. Plain `data-tbl` tables (What They Order, Points tables, Friends They Referred, the Recency band table) do not.
- **`member-kpis.js`** (new in v1.1) is read by `member.html`, `members.html` and `transaction.html`: one label and one tip per member and order term (Orders, Sales, Average Order Value, Points Held, Status, Tier, Marketing, Can Be Messaged On, Mobile, Visit Cadence, App Account, Preferred Outlet/Order Channel, Joined, Acquisition Source/Outlet, Referred By, Grand Total, Points Earned, Day Part, Service Type, Order Status). Ours repeats labels and tips per page: `Members/Show.vue`, `Members/Index.vue` and `Transactions/Show.vue` (Orders area).

## Notes

- A registry for MB-3, MB-8 and MB-17 could sit in `resources/js/members.ts` beside `joinSourceLabel` and friends, as `memberTerm(key, ctx) → { label, tip }`, ported from `member-kpis.js:26-73`. Keep the CDP's own tip facts where they are truer than the prototype's: Orders counts non-voided orders at Genie POS outlets, and Sales is net of refunds.
- MB-6's stage tip needs this member's rhythm sentence. `engagement.usualGap`, `quietDays` and `stage` are on the props (`Members/Show.vue:191-201`). The prototype's wording is `member.html:142-149`.
- MB-18: v1.1's **Invited** date and friends invited who never joined (shown by name or mobile) are not possible. `referral_invites` keeps counts only, with no friend's name or number (`database/migrations/customer/2026_11_26_000014_referrals.php:17`). So ours keeps **Joined**, and only the column order is a gap.
- The extra cards on our Referrals tab (Refer a Friend, Referred By) and our Points tab layout are not in v1.1 but are decided or harmless: `provisional.md:50-51`.
- Top bar breadcrumbs ("All Members / Member") on the member page are shell work, so they are left to the shell auditor.
