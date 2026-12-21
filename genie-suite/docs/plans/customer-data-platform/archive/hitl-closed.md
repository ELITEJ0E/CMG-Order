# CDP hi-fi: closed HITL items

*Items moved out of [`../hitl.md`](../hitl.md) on 2026-11-25: answered and built, closed with the default kept, group A's calls (reviewed in chat), or replaced by a group B item (6 by 61, 9 by 62, 29 by 63). Each keeps its number, which the code, tests, ADRs and commits cite ("HITL 33"); numbers are never reused. Kept as written, for the reasons behind what the CDP does. A question reopened goes back to `hitl.md` under its own number.*

## Triage (2026-11-23)

The user asked that only important or impactful calls go to them. Under their rule (follow the prototype; the build decides smaller calls, builds them and records them here), the open items split three ways. Each item the build took has a **Decided by the build (triage, 2026-11-23)** line, labelled Design, Dev or Product; any of them goes back to the user on request.

**For the user** (four calls; the items folded in are settled by the same answer):

1. **A Reward, or a points price on the Voucher** (44, with 45, 26 and 41): the model behind Points-to-voucher, a Voucher's Distribution and a programme switch for claiming.
2. **Who counts as Won Back** (33): built on the user's leaning (Lapsing and Dormant); to confirm or change.
3. **Do Not Direct Market, Anonymise and closed Members** (10, with 5's Closed tab): what each means under the PDPA, beside the CDP's consent per channel and its deletion.
4. **Next-phase scope, in order** (3, with 5's referrals, 6, 9, 11, 14, 16, 19, 27, 29, 31, 35, 36, 37, 39 and 40's tier rewards): none is built, and none blocks the MR; each needs data, a POS or contract change, or the tier engine first.

**Parked until the Campaign module resumes:** 4 and 40's tier rewards (birthday and monthly vouchers are Automations).

**Decided by the build, to build** (follow the prototype): 7 short Member ID, 8 Marketing column, 17 compare pill, 21 Family column, 23 Visits (90d), 32 Pause in Edit Terms, 42 midfi names, 28 the builder's steps, 30 Compare vouchers.

**Decided by the build, closed** (the default stays): 2, 18, 20, 25, 34, 38, 40's tier editor, 43, 52.

## 1. "All Orders" or "All Transactions"

The prototype's sidebar and page say **All Orders** (`transactions.html`). The CDP's glossary (`apps/cdp/CONTEXT.md`) and ADR-036 named the page **All Transactions**.

- **Default:** the UI says "All Orders", as the prototype; the routes (`/transactions`) and the code's names stay.
- The same on the Recency page: the prototype's "Members by Days Since Last Order" where the glossary would say *Visit* (a Member's order). The UI says "Order", as the prototype.
- All Orders' tabs: the prototype's **Guest** is the glossary's **Walk-in** (_Avoid: guest_), which the Member ID cells, the order page and the export already say. The UI says "Walk-in".
- **Question:** rename the glossary term too, or keep "All Transactions" in the UI? "Order" or "Visit" for a Member's order on screen? "Guest" or "Walk-in"?
- **Answer (the user, 2026-11-23):** All Orders, following the prototype: the UI says "All Orders", "Order" (not Visit) and "Guest" (not Walk-in); the glossary (`apps/cdp/CONTEXT.md`) follows.
- **Built (2026-11-23):** All Orders' tab, the Member ID cells and the order page say **Guest**; the glossary's term is Guest (_Avoid: walk-in_), and All Transactions became All Orders there too. The code keeps `walk_in` and `/transactions`.

## 2. Which Member Trends page

The prototype has four Lifecycle pages: `lifecycle.html` (the sidebar's link, "Member Trends"), `lifecycle-v2.html`, `-v3`, `-v4`.

- **Default:** `lifecycle.html`, because the sidebar links it.
- **Question (designers):** is `lifecycle.html` the current one?
- **Decided by the build (triage, 2026-11-23, Design):** `lifecycle.html`, the page the prototype's sidebar links. Closed unless the designers say a later version replaced it.
- **Answer:**

## 5. The Closed tab and the Referrals column (All Members)

`members.html` has a **Closed** tab (3,487 in the drawing) and a **Referrals** column among the defaults. The CDP has no closed Members (a deleted Member is gone, by the PDPA) and no referrals.

- **Default:** neither is shown. The tabs are All, Active, Lapsing, At risk, Dormant, Reachable and New in the Last 28 Days.
- **Question:** what is a closed Member: an opt-out, a deletion request, something else? Are referrals in this rebuild (HITL 3)?
- **Decided by the build (triage, 2026-11-23, Product):** part of the user's calls: the Closed tab with 10 (what a closed Member is), referrals with 3 (scope).
- **Answer (the user, 2026-11-23):** the **Closed** tab lists Anonymised Members (HITL 10). Referrals are next-phase scope, group D (HITL 3). The Closed tab is to build with 10.
- **Built (249720bb):** All Members' **Closed** tab, last after New in the Last 28 Days, counts and lists the Anonymised Members (Status filter *Anonymised*), whom every other tab leaves out. A row shows the Member ID, "Anonymised" for the Mobile and Marketing, and the Status muted, as drawn; search finds them by Member ID only. **Product:** Closed holds only Anonymised Members: the CDP has no *Inactive* (no order in 24 months) account state. Referrals not built (HITL 3).

## 6. Add Member

The page bar has **Add Member** beside Import Members. In the CDP a Member joins at a Genie POS till, in the mini program or in the app; staff cannot add one.

- **Default:** not shown (Import is HITL 3).
- **Question:** should staff add a Member by hand, and with what consent record?
- **Decided by the build (triage, 2026-11-23, Product):** part of 3 (scope); a Member added by staff needs a consent record decided with it.
- **Answer (the user, 2026-11-23):** next-phase scope, group B of A → B → C → D (HITL 3). Not built; its own sub-questions are asked when group B starts.
- **Group B (the user, 2026-11-25):** to build, as HITL 61's defaults (to review).

## 7. Member ID

The prototype's IDs read `CUS-000001`. The CDP's Member ID is a UUID (36 characters), so the column cuts it, with the whole ID on hover.

- **Default:** the UUID, cut.
- **Question (design or dev):** show a short ID (such as the UUID's last 8 characters), add a readable number to Members, or keep the UUID?
- **Decided by the build (triage, 2026-11-23, Design, Dev):** follow the prototype's short ID: the column shows the UUID's last 8 characters (a UUIDv7 starts with its time, so Members who joined together share the first ones), the whole ID on hover and on the profile; "Member ID contains" still searches the whole ID. A readable number (`CUS-000001`) would be a new column on every Member, and is not built. Taken back by the user's answer below.
- **Answer (the user, 2026-11-23):** "we need a readable number. but do i need to keep the UUID?" Yes, as the key only: every link, the Customer API, the mini program's Member Token, push and SMS and the warehouse know a Member by it, and it never changes. Staff never see it.
- **Built (2026-11-23, f2d05f66, e1d0a1cb, 234be025):** each Tenant numbers its Members from 1 in the order they joined, deleted ones included, and never gives a number twice; the database numbers every insert (a trigger on one counter row per Tenant, so two sign-ups never share one) and generates the code, `CUS-000001` (`CUS-1000000` past six digits). All Members, the profile, All Orders and the order page show the code; it sorts by the number, and the filter, the search and both exports use it. The UUID stays the key and is shown nowhere. Staging needs the customer migration on its next deploy.

## 8. The Marketing column

The prototype's Marketing says "Consented" or "No consent". The CDP keeps consent per channel (SMS, email, WhatsApp, push).

- **Default:** the channels the Member consented to ("SMS, Push"), or "No consent" in muted italic.
- **Question (designers):** the channels, or one word with the channels on hover?
- **Decided by the build (triage, 2026-11-23, Design):** follow the prototype: "Consented" when the Member consented to any channel, otherwise "No consent"; the channels on hover. To build.
- **Answer (the user, 2026-11-23):** yes, "Consented" when the Member consented to any channel.
- **Built (2026-11-23, 55d3a751):** the column says "Consented" or "No consent" (muted italic), with the channels as the cell's hover title. The Marketing filter still lists each channel, so the Reachable tab keeps meaning consent to the channels the CDP sends on.
- **Answer:**

## 9. Change Tier

The profile's More menu has **Change Tier**. The CDP's tier comes from the loyalty programme's rules (reviewed on a day); staff cannot set one.

- **Default:** not shown.
- **Question:** may staff set a Member's tier by hand, for how long, and does the next review overrule it?
- **Decided by the build (triage, 2026-11-23, Product):** part of 3 (scope).
- **Answer (the user, 2026-11-23):** next-phase scope, group B of A → B → C → D (HITL 3). Not built; its own sub-questions are asked when group B starts.
- **Group B (the user, 2026-11-25):** to build, as HITL 62's defaults (to review).

## 10. Do Not Direct Market, and Anonymise

The More menu has **Do Not Direct Market** (one switch against every Campaign) and **Anonymise** (keep the ID, remove the personal data). The CDP keeps consent per channel, and a deletion removes the Member (PDPA), with Delete Member in its place.

- **Default:** neither is shown; Delete Member sits where Anonymise is, in red.
- **Question:** is Do Not Direct Market a switch of its own or a withdrawal of every channel's consent? Is Anonymise the CDP's deletion, renamed, or a second way out?
- **Decided by the build (triage, 2026-11-23, Product):** one of the user's calls (PDPA): stays as it is (neither shown, Delete Member in red) until answered.
- **Answer (the user, 2026-11-23):** (a) **Do Not Direct Market** is a staff action, on the Member's request, that withdraws every channel's Consent, recorded with a new Consent source (a staff request, with the staff ID): an exception to "staff cannot change a Member's Consent". The Member can opt in again themselves later. (b) **Anonymise** replaces Delete Member, one way out in the More menu as drawn: "just soft delete customer info, but keep orders bind to an unnamed customer id". The personal data (name, phone, email, birthday, ...) is soft-deleted, hidden not erased; the Member stays as an unnamed Member ID (CUS-000123) with its orders and points, so figures do not change. Consent is withdrawn and the phone is free to sign up again as a new Member. Anonymised Members leave the other tabs, Segments and Campaigns, and are listed on All Members' Closed tab (HITL 5); their profile shows orders only. To build, with CONTEXT.md's Consent and Deleted Member entries and an ADR.
- **Built, (a) (be0a78f0):** More has **Do Not Direct Market** (for staff who edit Members, `members.edit`: Admin and Support), opening the prototype's dialog with its Source (Customer called the outlet, HQ CRM request). It withdraws each channel granted, as `staff_request` rows with the staff user and the Source; the profile's Marketing then reads "Do Not Direct Market" with "<Source>, recorded by <staff> on <date>", and Can Be Messaged On says why. The opt-out page's *Opt in again* does not undo it; the Member granting a channel in the app or mini program ends it. Calls for review: **Product:** staff get no *Allow Marketing Again* (the prototype's toggle), as the answer says the Member opts in themselves; the item shows only while the Member has a channel granted. **Product:** the dialog's note says only the Member can opt in again, in place of the prototype's "A STOP reply is recorded automatically" (STOP replies are no longer recorded, slice 9b). **Dev:** no permission of its own; it uses `members.edit`. Not built: All Members' Consent filter has no "Do not direct market" value and Reachable Members no such row; such Members count as No consent there.
- **Built, (b) (249720bb, ADR-043):** More's **Anonymise** (Admin, `members.delete`, in red after a divider as drawn) opens the prototype's *Anonymise Account* dialog. It moves the name, phone, email, birthday, gender and notes to an archive table (`anonymised_members`, shown nowhere), clears them from the Member, withdraws Consent, lets held points and Vouchers go, and lands on the Member's page: their Member ID as the heading, "Anonymised accounts can't be changed", and their orders. All Members lists them on the Closed tab only (HITL 5); All Orders shows their Member ID, and an order's page says the Member was anonymised. Segments, Campaigns and lookups leave them out; the warehouse keeps them in every mart (flag `anonymised`), so figures do not change. The Members deleted before were anonymised by the migration. Calls for review: **Product:** their points are kept, not cancelled as the prototype's dialog says ("cancelled and cannot be restored"): nobody can use them, and the points figures do not move. **Product:** their page is the Member ID and orders only (the answer), where the prototype keeps the whole profile with empty fields. **Dev:** the optional reason field is kept from Delete Member (the prototype has none); it goes in the audit. **Dev:** the Consent source and audit action keep their names (`deletion`, `deleted`) as history. **Design:** the dialog is the design system's (title and description), not the prototype's modal with a header rule.

## 12. The Activity tab

The prototype's profile has no place for the Consent history, the phones with the app, the messages sent, or the audit trail, all of which the CDP shows today.

- **Default:** a fourth tab, **Activity**, after Points and Vouchers.
- **Question (designers):** keep the tab, or where do these go?
- **Answer (the user, 2026-11-23):** Remove the Activity tab. Where the consent history, app phones, messages sent and audit trail can still be seen is a new item (HITL 50).
- **Built (2026-11-23):** the profile's tabs are Overview, Orders, and Points and Vouchers. Where their contents went is HITL 50.

## 13. RM or MYR

The prototype writes money as **RM 2,029.74**; the CDP writes **MYR 2,029.74** everywhere.

- **Default:** MYR, unchanged.
- **Question (designers):** RM across the CDP?
- **Answer (the user, 2026-11-23):** RM, the symbol, across the CDP.
- **Built (2026-11-23):** money reads **RM 2,029.74** on every page (the currency's narrow symbol), the Segment builder's amounts included.

## 15. Never visited: in Total Members, out of Recency

The prototype counts Total Members as "every registered member … across all four recency bands", and the Recency Distribution has four bands. The CDP has a fifth stage, **Never visited** (joined, no Visit yet).

- **Default:** Total Members counts them (every Member who has joined); the Recency Distribution leaves them out (they have no recency), its shares of the four.
- **Question (designers):** count them in Total Members, and show them somewhere on the page (a note under the bands, a fifth row)?
- **Answer (the user, 2026-11-23):** No fifth band: "Never visited" is likely mock-data noise. Before any count changes, check whether a real Member can exist with no order (HITL 51); Total Members is unchanged until the user has seen that.

## 16. The Outlets filter on Member Trends

The prototype has an **Outlets: All** filter, and a card notes "all outlets" when one is picked. A Member has no single outlet: where they joined, their favourite and their last can all differ.

- **Default:** not shown.
- **Question:** which outlet does a Member count under: where they joined, their favourite, or where they ordered in the dates?
- **Decided by the build (triage, 2026-11-23, Product):** part of 3 (scope).
- **Answer (the user, 2026-11-23):** next-phase scope, group A of A → B → C → D (HITL 3). Not built; its own questions come when group A starts.
- **Answer (the user, 2026-11-25):** New Members count under the outlet where they joined. Built (A6). As in the prototype's `cards-lifecycle.js`, only New Members and the Second-Order Rate follow the pick (their cards, and their pages' figure, lines and breakdowns), by joining outlet. The other four cards stay brand-wide and say ", all outlets".
- **Dev: a Member who joined with no outlet counts only under all outlets.** App and mini program sign-ups have no outlet to pick.
  - **Affects:** [Member Trends ▸ New Members card](http://localhost:8002/lifecycle?period=28#kpi-new); [Member Trends ▸ Second-Order Rate card](http://localhost:8002/lifecycle?period=28#kpi-second-order); [New Members' page: figure and line](http://localhost:8002/lifecycle/new-members?period=28#measure-trend); [Second-Order Rate's page: figure and line](http://localhost:8002/lifecycle/second-order-rate?period=28#measure-trend)
- **Answer (the user, 2026-11-25, in chat):** leave them out of a picked outlet, as built.
- **Dev: only outlets with orders can be picked**, as on Member Contribution and Ordering Habits. A joining outlet with no orders can't be picked.
  - **Affects:** [Member Trends' Outlets filter](http://localhost:8002/lifecycle?period=28); [New Members' Outlets filter](http://localhost:8002/lifecycle/new-members?period=28); [Second-Order Rate's Outlets filter](http://localhost:8002/lifecycle/second-order-rate?period=28)
- **Dev: New Members come from each Member's first stage.** New Members' page already read them there, and it can be filtered by outlet; the daily joins in the stage moves can't. Both count the same Members.
  - **Affects:** [Member Trends ▸ New Members card](http://localhost:8002/lifecycle?period=28#kpi-new); [New Members' page: figure and line](http://localhost:8002/lifecycle/new-members?period=28#measure-trend); [Active Members' page: the New Members compare line](http://localhost:8002/lifecycle/active-members?period=28#measure-trend)
- **Dev: every card carries the pick to its page.** Only New Members' and the Second-Order Rate's pages show the filter; the others keep the pick for the way back. The Acquisition Funnel, the Recency Distribution and the Cohort Retention Analysis stay brand-wide, as in the prototype, and open without the pick.
  - **Affects:** [Member Trends ▸ the six cards, an outlet picked](http://localhost:8002/lifecycle?period=28&outlets=HH-BANGSAR#kpis); [Member Trends ▸ Acquisition Funnel card](http://localhost:8002/lifecycle?period=28#funnel); [Member Trends ▸ Recency Distribution card](http://localhost:8002/lifecycle?period=28#recency-bands); [Member Trends ▸ Cohort Retention Analysis](http://localhost:8002/lifecycle?period=28#cohorts)

## 17. The compare pill

The prototype's filter bar has a **Previous Period** pill. The CDP compares every analytics page with the period before (stocks with the day before it), and nothing else.

- **Default:** no compare pill; the KPI cards say "vs prev 28 days", or "on <date>" / "in the chosen dates" when the first order leaves nothing to compare with.
- **Question (designers):** which comparisons does the pill offer (Same Period Last Year, No Comparison)? Until there is a second, is a pill with one choice wanted?
- **Decided by the build (triage, 2026-11-23, Design):** follow the prototype: the filter bar shows the **Previous Period** pill, its one choice for now (more choices come when a second comparison exists); the KPI cards keep "vs prev 28 days". To build.
- **Built (2026-11-23, 17034092):** `PeriodPicker`'s `compare` shows the **Previous Period** pill after the period's, as `shell.js` draws it (its two-arrows icon, never highlighted while it is the default), on the five pages the prototype gives it: Member Trends, Recency, Loyalty Performance, a Voucher and a Segment; All Orders compares nothing and has none. Its one choice is Previous Period; its hover names the dates it compares with (`Period::toArray()`'s `previous`), or that nothing before the first order can be compared.
- **Answer:**

## 18. What the old Lifecycle page had

Not in `lifecycle.html`, so Member Trends dropped them: each stage's mix **by tier** and **by main channel**, the **stage drawer** (median days quiet, median usual gap, Visits per Member, spend per Visit), **Moves between stages** (joined, first Visit, came back to Active, stepped down, each stage's net), and each stage's **Save as Segment**. The code is in the commit before the Member Trends page (baa17e1a) if any comes back.

- **Default:** dropped; Save as Segment moved to the Recency Distribution page's bands, on the whole base. The old page's stage within one Rhythm (Lapsing weekly regulars, say) is not offered: the Recency page offers the Rhythm's own segment, and the builder can add the stage to it.
- **Question:** is any of it wanted, on Member Trends, on the Recency page, or in a KPI detail page (HITL 3)?
- **Decided by the build (triage, 2026-11-23, Product):** dropped, as the prototype. Closed; anything wanted back comes with the KPI detail pages (3).
- **Answer:**

## 19. Where Members Slip

The prototype's `recency-detail.html` ends with **Where Members Slip**: by Outlet or by Order Channel, each one's Members, how many are slipping (stepped down from Active in the dates), the share now and in the period before, and the change. The CDP had no figure for it: a Member has no single outlet or channel (HITL 16), and stage moves aren't kept by outlet.

- **Default:** not shown.
- **Question:** which outlet and channel does a Member count under (favourite, last order's, joining), and is "slipping" a step down from Active in the dates? Either way it needs a new dbt mart.
- **Decided by the build (triage, 2026-11-23, Product):** part of 3 (scope).
- **Answer (the user, 2026-11-23):** next-phase scope, group A of A → B → C → D (HITL 3). Not built; its own questions come when group A starts.
- **Answer (the user, 2026-11-25):** a Member counts under the outlet where they joined (as HITL 16); the channel is the first order's channel or the join source, whichever matches; slipping is a step down from Active in the dates. Built (A7), below the Members by Days panel, in the prototype's Outlet Ranking layout (`RateRankCard`, as on the Acquisition Funnel): No., Outlet or Order Channel, Members, Slipping, This Period, Previous Period and the change in points (lower is better). Highest first; six outlets, then Show All. Read from each Member's stage periods; no new mart.
- **Product: Slipping is a step down in the dates, not the prototype's count.** The prototype counts who is Lapsing or At risk on the last day. The build counts Members who went from Active to Lapsing, At risk or Dormant in the dates, once each, out of the Members on the last day (joined by it). The tooltip says so.
  - **Affects:** [Recency Distribution ▸ Where Members Slip: Slipping and This Period](http://localhost:8002/lifecycle/recency?period=28#slips)
- **Dev: the channel is the first order's, or the join channel before any order** (POS, App, Mini Program). Both use the same names, so "whichever matches" means the first one known.
  - **Affects:** [Recency Distribution ▸ Where Members Slip, Order Channels tab](http://localhost:8002/lifecycle/recency?period=28#slips:Order Channels)
- **Dev: a Member who joined at no outlet is in no outlet's row**, as in the prototype. They still count under their channel.
  - **Affects:** [Recency Distribution ▸ Where Members Slip, Outlets tab](http://localhost:8002/lifecycle/recency?period=28#slips)
- **Dev: every channel with Members is listed, never cut to six.** The prototype hides App without the Mobile App and gives long lists Show All. Without the app, no Member joined or first ordered there, and there are only three channels.
  - **Affects:** [Recency Distribution ▸ Where Members Slip, Order Channels tab](http://localhost:8002/lifecycle/recency?period=28#slips:Order Channels)
- **Dev: anonymised Members still count**, in their outlet's and channel's Members and Slipping, like every Member figure (ADR-043).
  - **Affects:** [Recency Distribution ▸ Where Members Slip: Members and Slipping](http://localhost:8002/lifecycle/recency?period=28#slips)
- **Dev: the period carries both ways.** Member Trends' card opens the Recency Distribution with the same dates, and its Back returns with them. Before, both dropped the period.
  - **Affects:** [Member Trends ▸ Recency Distribution card (its link)](http://localhost:8002/lifecycle?period=28#recency-bands); [Recency Distribution's Back](http://localhost:8002/lifecycle/recency?period=28)

## 20. All Orders' KPI cards

The midfi page had four KPI cards over the filtered list (slice 12d D7; Gross Sales by ADR-039): Orders (and how many voided), Member Orders (and their share), Gross Sales (with the average order) and Points Earned. `transactions.html` has none: "All Orders is only its list: the member figures live on Member Contribution, points on Loyalty Programme", and Member Contribution has no backend (HITL 3).

- **Default:** dropped, as the prototype; the tabs count the period's orders (All, Member, Walk-in). `OrderLedger::totals()` and its tests are in the commit before All Orders' rebuild (ed88b89f) if they come back.
- **Question:** are the four figures wanted until Member Contribution is built, and where: above the list, or on Member Contribution only?
- **Decided by the build (triage, 2026-11-23, Product):** dropped, as the prototype. Closed.
- **Answer:**

## 21. A Segment's Family

`all-segments.html` has a **Family** column (Lifecycle, Value, Rhythm, Order Channel, Location, Loyalty, Data Quality), filterable. The CDP's Segments have no family: a Prebuilt one could be given one in `resources/segments/prebuilt.json`, but a Custom one mixes facts from any group.

- **Default:** a **Kind** column (Prebuilt or Custom) in its place, filterable the same way.
- **Question:** is Family wanted? Set by Genie for the Prebuilt ones and chosen by staff for their own, or read from the first condition's fact?
- **Decided by the build (triage, 2026-11-23, Product, Design):** follow the prototype: a **Family** column, filterable. Genie sets each Prebuilt Segment's family in `resources/segments/prebuilt.json`; a Segment of the Tenant's own reads "Custom". It takes the Kind column's place. To build.
- **Built (2026-11-23, dd9de7cb):** `SegmentFamily` holds the prototype's seven families in its order; `prebuilt.json` gives each Prebuilt Segment one, as the prototype files its own: the four Regulars Rhythm, New Joiners, Lapsing and Dormant Lifecycle, Single Outlet Loyalists Location, Birthday This Month Loyalty, Incomplete Profile Data Quality (Value and Order Channel have none yet). All Segments' **Family** column takes Kind's place, filters on the families and Custom, and sorts in the prototype's order with Custom last; a browser that kept Kind in its columns shows Family.
- **Answer:**

## 22. When a Segment is In Use

The prototype's tabs are **In Use** and **Not Used**: In Use when a Campaign names the Segment. A CDP Campaign names a Segment on each of its sends (Broadcasts), and a send can be scheduled, sent, failed or cancelled; Automations name none.

- **Default:** In Use when a Campaign has a send to it that was not cancelled, those already sent included. Archived Segments have a tab of their own.
- **Question:** do sends already made count, or only those still to go out (so Not Used means safe to change or archive)?
- **Answer (the user, 2026-11-23):** Follow the prototype: no Archived tab. Sends already made count as In Use. Expect a change once the prototype's Campaign design is ready. Where archived Segments go without their tab is the build's call, recorded as HITL 52.
- **Built (2026-11-23):** All Segments' tabs are All, In Use and Not Used; In Use is unchanged (any send not cancelled). Archived Segments are listed through the Status filter (HITL 52).

## 23. Matching Members' Visits and Lifetime Spend

`builder.html`'s Matching Members shows **Visits (90d)** beside **Lifetime Spend**. The Member facts keep Visits over any window, but a 90-day count next to a lifetime figure reads as two different periods in one row, and the rule's own window may be something else.

- **Default:** both over all time (**Visits** and **Lifetime Spend**), as on All Members.
- **Question:** keep Visits over 90 days as drawn, follow the rule's window when it has one, or all time?
- **Decided by the build (triage, 2026-11-23, Design):** follow the prototype: **Visits (90d)** beside Lifetime Spend. To build.
- **Answer (the user, 2026-11-23):** Follow the prototype.
- **Built (2026-11-23, 3ee65da4):** the builder's Matching Members shows **Visits (90d)**: the Member's Visits over the 90 days to the facts' as-of date (`SegmentFacts::RECENT_VISIT_DAYS`), read for the sampled Members only. The Segment page's Members tab keeps Visits over all time, as `segment.html` draws it.

## 24. A rule with no conditions

The prototype's builder always holds at least one condition (its bin is disabled on the last one). The CDP's rules accept none, which matches every Member, and the old builder allowed it.

- **Default:** allowed: removing the last condition leaves "No conditions: every Member matches", and the Segment can be saved as every Member. A new Segment opens on one condition, as the prototype's.
- **Question:** keep "every Member" possible, or require a condition, as drawn?
- **Answer (the user, 2026-11-23):** Follow the prototype: a rule requires at least one condition.
- **Built (2026-11-23):** the last condition's bin is off ("A segment needs at least one condition"), and saving a Segment with none says "Add at least one condition." The preview still counts a rule with none.

## 25. Segment Trend: one figure at a time

`segment.html`'s Segment Trend lets several tiles be ticked at once, each figure a line on its own scale (Visits a Month and Average Order on a right axis). The CDP's chart was the shared midfi trend chart, which draws one figure against the period before.

- **Default:** one figure at a time: ticking a tile swaps the line; the period before is the dashed line.
- **Update (2026-11-20, parity P15):** the design system's trend chart is now ported, so the default follows the prototype and the Dashboard's detail trend: several tiles on at once (Segment and Voucher Trend), each in its own colour, on three scales at most; one figure keyed in the title row with the period before dashed, several keyed by their tiles. One at a time is a revert of `FigureTrendCard`'s picks if you prefer it.
- **Question:** is one figure against the period before enough, or should several figures share the chart, as drawn (two scales, no period before)?
- **Decided by the build (triage, 2026-11-23, Design):** closed: built as the prototype in parity P15 (several figures on one chart).
- **Answer:**

## 26. A Voucher's Distribution

`vouchers.html` gives each Voucher one **Distribution** (Save to catalogue, Redeem with points, Promo code, Direct to wallet) and the **Segments** it targets. A CDP Voucher has neither: Campaigns, Automations and Rewards give it, each to its own audience, and there are no promo codes or catalogue.

- **Default:** **Given Through** lists what has given the Voucher so far (Campaign, Automation, Issued by staff) and Points (Reward) while a Reward in the shop offers it; **Segments** lists the Segments its issues went to, by their names at the time. A Voucher not given yet shows a dash in both.
- **Question:** is "what has given it" the right reading, or should a Voucher carry a distribution of its own, as drawn (a product change to Vouchers)?
- **Decided by the build (triage, 2026-11-23, Product):** part of the user's call on 44: a Voucher's own distribution only makes sense if the points price moves onto the Voucher.
- **Answer (the user, 2026-11-23):** settled by 44: Given Through as built. Closed.

## 28. The six-step builder

`voucher-builder.html` is a wizard: Offer, Eligibility, Schedule, Limits, Distribution, Review, with Back and Continue. The CDP builds it as one page of form sections (Voucher type, Name, Discount or Cash value, Schedule, When and where, Caps), with the wallet card and the summary beside it. That is the same form kit as the Segment builder and Edit Details.

- **Default:** one page. Eligibility is left out, since every Voucher is for Members only. Distribution is left out too: Campaigns, Automations and Rewards give a Voucher (HITL 26).
- **Question:** keep one page, or build the steps as drawn?
- **Decided by the build (triage, 2026-11-23, Design):** follow the prototype: the builder becomes steps with Back and Continue: Offer, Schedule, Limits, Review. Eligibility and Distribution are left out, as the CDP has neither (every Voucher is for Members; 26). To build; the largest item in the queue.
- **Built (2026-11-23, f3e51d09):** a new or not-yet-issued Voucher is built in four steps, as `voucher-builder.html` draws them: a sticky bar under the top bar numbers them (`StepBar`, any step a click away, done green, missing amber), the card asks each step's question ("1. What kind of offer is it?"), its footer says "Step 1 of 4" with Back and Continue. Offer holds the name (first, as the prototype), the type and the discount or cash value; Schedule the dates, each copy's validity, and when and where (days, times, order types, outlets: the prototype's Eligibility has them, and the CDP has no Eligibility step); Limits the caps and, once live, Pause; Review reads each part back, a missing one "Not set" with a button to its step. Continue stops on a step with something missing and says what; Save is on Review only, once nothing is missing; a failed save opens the first step the server found something on. As the prototype, a step passed by clicking ahead reads done until it is visited.
  - **Dev:** the bar holds the save state and Cancel, not the prototype's Save as Draft: a Draft needs every term (the server checks them all), so saving from step 1 would only send the errors back. Save as Draft (Save Changes when editing) is Review's main button.
  - **Dev:** an issued Voucher's Edit Terms stays one card (name, description, caps, Pause): its terms are fixed, so three of the four steps would be empty.
- **Answer:**

## 29. Send to Test Members

`voucher-test.html` has **Send to Test Members** on the Voucher page. It puts the Voucher in test accounts' wallets so staff can try it at the counter, with a list of saved staff phones, and marks test uses so they don't count in results. The CDP has no test accounts, and nothing to mark a use as a test.

- **Default:** not built; the button is left out.
- **Question:** wanted? If so, are test accounts Members flagged as test, or a separate list of phones as drawn, and must the POS skip their uses in reporting?
- **Decided by the build (triage, 2026-11-23, Product):** part of 3 (scope).
- **Answer (the user, 2026-11-23):** next-phase scope, group B of A → B → C → D (HITL 3). Not built; its own sub-questions are asked when group B starts.
- **Group B (the user, 2026-11-25):** to build, as HITL 63's defaults (to review).

## 30. Compare vouchers on the trend

`voucher.html`'s Voucher Trend has a **Compare vouchers** menu that puts other Vouchers' lines on the chart.

- **Default:** not built. The trend shows one figure against the period before, as the Segment page does (HITL 25).
- **Question:** wanted, and against which Vouchers: any, or ones of the same type?
- **Decided by the build (triage, 2026-11-23, Product):** follow the prototype: a **Compare vouchers** menu on Voucher Trend, against any of the Tenant's Vouchers. To build, last in the queue.
- **Built (2026-11-23, 7fb32de9):** a **Compare vouchers** pick in Voucher Trend's title row lists the Tenant's other Vouchers, the most used first, each with its stage, with search, up to four, "n of 4 picked" and Clear. While any are picked, the chart shows the figure ticked last: this Voucher in Beely blue and each picked one a line of its own, gaps before its first issue, with no period before; a tile then picks that one figure. The picks are in the URL (`compare`), so a change of dates keeps them, and a pick reloads only the picked Vouchers' figures.
  - **Design call:** the picked Vouchers take the design system's data series colours (cyan, magenta, amber, purple), not the prototype's orange, green, amber and pink, as green means up. Their key sits over the chart, as the design system's trend key does, not under it.
  - **Design call:** the pick is the design system's card head pick (32px, 12px), as Add to Compare on Compare Segments, not the prototype's 13px select.
- **Answer:**

## 32. Pause in Edit Terms

`voucher-terms.html` has an **Availability** section with a **Pause voucher** switch, saved with the other changes. The CDP pauses and resumes straight from the Voucher page's header (Pause or Resume), as `voucher.html` also shows.

- **Default:** the header only; Edit Terms has no Pause switch.
- **Question:** is the header enough, or should Edit Terms carry the switch as well?
- **Decided by the build (triage, 2026-11-23, Design):** follow the prototype: Edit Terms gets the **Availability** section with the Pause voucher switch, saved with the other changes; the header's Pause and Resume stay. To build.
- **Built (2026-11-23, 432462fe):** Edit Terms ends with **Availability**: a **Pause voucher** switch saved with the other changes (`paused` on the Voucher's save, `Voucher::isPausable()`), and the wallet card's stage follows it before saving. Only a live Voucher (active or paused, not ended or expired) shows it, as the header's Pause does; a draft goes live by activating it, so it has no switch (the prototype also shows it on a Scheduled Voucher). The switch says what Paused means in the CDP, "Campaigns, Automations and Rewards give out no new copies until you resume. Members can still use the copies they hold.", not the prototype's "Members cannot collect or use new copies" (Dev: held copies stay usable, ADR-041). The prototype's second "Paused while live" notice is not built: the switch says it.
- **Answer:**

## 33. Who counts as Won Back

`voucher.html`'s **New and Won Back Members** splits a Voucher's uses into New Members, Won Back and Regulars without saying where the line is.

- **Default:** **New** is a use on the Member's first order. **Won Back** means the Member's stage the day before was Lapsing, At Risk or Dormant (the warehouse's stage history). **Regulars** are the rest. If the warehouse can't be read, the card says so and the rest of the page still shows.
- **Question:** should At Risk count as Won Back, or only Lapsing and Dormant?
- **Answer (the user, 2026-11-23):** Discuss. Leaning: Lapsing and Dormant count as Won Back, At Risk doesn't; built that way, left open.
- **Built (2026-11-23):** on the leaning: a use is Won Back when the Member's stage the day before was Lapsing or Dormant; At Risk counts as a Regular.
- **Answer (the user, 2026-11-23, confirmed over the page's earlier "Lapsing and Dormant"):** only Dormant counts as Won Back; Lapsing and At Risk count as Regulars.
- **Built (2026-11-23, 3863ccf8):** a use is Won Back when the Member's stage the day before was Dormant; Lapsing and At Risk count as Regulars.

## 34. What the old Loyalty page had

The midfi Loyalty page (`Loyalty/Analytics` before ad6eb836) had a weekly points chart, **Where the points went** (to date), **Points expiring** by month, **Tier moves** (up, down, by reason), **Members who can spend** and an **Earns** multiplier column. `rewards.html` has none of these: five KPI cards, Points In and Out, and Members and Points by Tier.

- **Default:** dropped, as the prototype. `LoyaltyHistory::tierMoves()` stays in the code, unused by the page. The KPI cards' detail pages (`points-issued.html` and the like) fall under HITL 3.
- **Question:** is any of them wanted back, on this page or on a detail page?
- **Decided by the build (triage, 2026-11-23, Product):** dropped, as the prototype. Closed.
- **Built (2026-12-08, v1.1 gap build W10):** the KPI cards' detail pages no longer wait on HITL 3 (all its groups are built): Points Issued, Points Used (with its Cash Uses drawer), Points Expired, Points Outstanding, Estimated Liability, Redemption Rate and Redeeming Members, at `/loyalty/performance/<page>`, as v1.1. `rewards-tiers.html` and `rewards-cash.html` are not built: v1.1 links them from nowhere. The midfi items above stay dropped.
- **Answer:**

## 38. One switch for the programme, or one for earning

The prototype has separate switches: **Members earn points when they spend** and **Members can spend points as money off**. The CDP has one switch for the whole programme (off: nothing is earned or spent and tiers are not reviewed; balances and tiers kept) and one for spending.

- **Default:** the programme's switch sits where the prototype's earn switch is, under that title, its text saying it turns loyalty off.
- **Question:** is an earn-only switch wanted (spend points, earn none), or is the programme switch right, retitled?
- **Decided by the build (triage, 2026-11-23, Product):** the programme switch stays, under the prototype's title. Closed.
- **Answer:**

## 41. Claim vouchers with points

The prototype has a **Members can claim vouchers with points** switch. In the CDP a Member can claim any Reward on Points-to-voucher while the Reward is on; there is no programme-wide switch.

- **Default:** no switch; a note under Ways to Spend links to Points-to-voucher, and Related Reward Pages links there.
- **Question:** is a programme-wide switch wanted, or is turning each Reward on or off enough?
- **Decided by the build (triage, 2026-11-23, Product):** part of the user's call on 44: no programme switch while each Reward is turned on or off.
- **Answer (the user, 2026-11-23):** settled by 44: no programme-wide switch; each Reward is turned on or off. Closed.

## 42. Midfi names left at their midfi value

The shared theme (`@genie/ui/theme.css`) reads 72 midfi names; `hifi.css` re-points 29 of them to the design system (and 8 more that the shared charts and components read). The other 43 keep their midfi value in the CDP, and in the Dashboard too: brand tint and hover, surface hover, the error, warning and success colours and badge fills, the tooltip, the font family (Urbanist), weights, letter spacing, line heights, radii, spacing, motion, icon sizes and the modal shadow. Found by the UI tests (`keptMidfi` in `apps/cdp/tests/ui/specs/parity.spec.ts`).

- **Default:** kept as they are, each listed as "not reviewed yet"; a name the shared theme starts reading fails the tests until it is re-pointed or listed.
- **Question (design):** which of these should take a design-system value (and which one), and which are right as they are? Some already agree with the prototype (the font family is Urbanist in both); the radii, spacing and status colours are where a shared component would look midfi.
- **Decided by the build (triage, 2026-11-23, Design):** the design system wins: each of the 43 names takes the design-system value the prototype uses for the same job, where there is one, in the CDP's `hifi.css` (outside the block it shares word for word with the Dashboard); a name with no match keeps its value and stays listed. To build.
- **Built (2026-11-23, 516e20df):** 28 re-pointed in `hifi.css`'s CDP block: weights (medium, semibold, `--fig-fw`), line heights by size (`--lh-4xl`, `--lh-xl`, `--lh-base`), the eyebrow's tracking (`--table-head-ls`), radii (`--chart-bar-r`, `--r-inner`, `--r-card`, `--r-pill`), the 4px grid (`--sp-1` to `--sp-8`), the modal shadow (`--el-modal`), and the prototype's hovers (a button `--brand-700`, a secondary one `--fill`), status inks and pills (`--danger`, `--warn`, `--good` and the `--st-*-bg` fills) and info tip (the ink, 88% white text). 15 keep their value, each with its reason in `keptMidfi`: those the prototype already has (brand tint, white on brand, Urbanist, the 16px modal radius, motion at 100/120/300 ms), the Genie mark's yellow, and those the design system has no token for (title and figure tracking, the 48px step, icon sizes). The rebuilt pages are unchanged pixel for pixel; the shared components (dialogs, info tips, error text, skeletons, the `text-*` utilities) take the new values.
- **Answer:**

## 43. Type sizes off the design system's scale

The prototype sets a text input's text at 13.5px and a small button's (`.btn.sm`) at 12.5px. Neither is on the design system's type scale (`--fs-2xs` 11px to `--fs-4xl` 30px), so the CDP uses 13px and 12px. The UI tests record both as deviations.

- **Default:** the design system's nearest smaller size (13px, 12px).
- **Question (design):** keep the scale, or add 12.5px and 13.5px to it?
- **Decided by the build (triage, 2026-11-23, Design):** the design system's scale stays (13px, 12px), as the design system wins over the prototype. Closed.
- **Answer:**

## 44. A points price on the Voucher, or a Reward

The prototype sets the price on the Voucher: its distribution **Redeem with points** (in the voucher builder, from Points-to-voucher's *Add Claimable Voucher*) gives it Points to redeem and eligible tiers, and Points-to-voucher is All Vouchers filtered to that distribution, a row opening the Voucher. The CDP keeps a **Reward** apart from its Voucher: a Reward offers an existing Voucher for points (with its own name and description in the app, and its Tiers), one Voucher can be several Rewards (a lower price for a higher Tier), and the same Voucher can also go out through Campaigns and Automations.

- **Default:** Rewards kept. *Add Claimable Voucher* opens the Reward form (choose a Voucher, then its price, text, Tiers); a row opens the Reward; the Voucher is a column under Edit Columns, and the Voucher page lists its Rewards under Issues.
- **Question (product):** keep Rewards apart, or make "Redeem with points" a Voucher's distribution as the prototype does? The second means one price per Voucher (a Tier's lower price would be a second Voucher) and a Voucher that is claimed with points could not also be given in a Campaign.
- **Parity (P4, P5, 2026-11-20):** built on the default: Points-to-voucher's list card, its first column and its empty states follow the prototype's, over Rewards.
- **Answer (the user, 2026-11-23):** Discuss. The user asks: what differs, apart from the name?
- **Answer (the user, 2026-11-23):** keep Rewards. The backend and the app's `rewards/*` API stay as they are (ADR-032); the screens keep saying "voucher". Settles 26 and 41. Closed.

## 45. Redemptions per member and a last day to redeem

The prototype's "Redeem with points" sets **Redemptions per member** (1, 2, 5 or Unlimited) and an optional **Last day to redeem**. In the CDP a Member can claim a Reward as often as their points allow, up to the Voucher's cap per Member (which counts copies from every Campaign, Automation and Reward); it can be claimed until its Voucher's last day, or until staff turn it off.

- **Default:** not built; the Voucher's cap per Member and its dates stand in.
- **Question (product):** are a limit per Member on the Reward itself, and a last day to claim it before the Voucher's own, wanted?
- **Answer (the user, 2026-11-23):** Discuss. The prototype calls both a Voucher given and one bought with points "Vouchers".
- **Answer (the user, 2026-11-23):** add both, on the Reward: an optional **Redemptions per member** (1, 2, 5 or Unlimited; Unlimited by default) and an optional **Last day to redeem** (no later than the Voucher's own last day). The app's exchange call enforces both. To build.
- **Built (51cea368):** "Redeem with points" on the Reward form gets the prototype's Redemptions per member (1, 2, 5, Unlimited or Custom, Unlimited by default) and Last day to redeem (Optional). Exchanging past either answers 409 `reward_limit_reached` or `reward_unavailable`; the shop lists `redemptions_per_member`, `redemptions_left` and `redeem_until`. Calls for review: **Dev:** the limit counts every copy a Member got from this Reward, used or not; Custom takes 1 to 999. **Product:** at its limit the Reward stays in the Member's shop with `redemptions_left: 0` (like `sold_out`), and leaves it after its last day; the list shows it Ended then. **Design:** Custom's box is the design system's full-width input with "redemptions" inside it, not the prototype's narrow box with the word beside it. **Dev:** a saved last day already past may stay when the Reward is edited; a new one must be today or later.

## 46. Points-to-voucher's tabs and status

The prototype's tabs are All Vouchers' (Running, Scheduled, Drafts, Ended), since its rows are Vouchers. A Reward is in the app's shop or not, so the CDP's tabs are **On Sale** (Members can claim it now), **Off Sale** (turned off, or its Voucher paused, a draft, sold out, or for no current Tier) and **Ended** (its Voucher ended or expired); the Status column says why one is off sale. Points Spent counts what each Member paid, so a new price leaves earlier claims at theirs; Redemptions and Points Spent are since the Reward began (the page has no period, as the prototype's).

- **Default:** All, On Sale, Off Sale, Ended; Status as a chip (green on sale, amber when on but not claimable, grey when turned off or ended).
- **Question (design):** are these tabs and words right for a list of Rewards?
- **Parity (P2, 2026-11-20):** built on the default: the colours as above, in the prototype's v1.2 chip (a neutral fill; the state in the dot and the word's ink), so off sale reads amber ink, turned off and ended grey.
- **Answer (the user, 2026-11-23):** All wording follows the prototype, Points-to-voucher's tabs and status words included.
- **Built (2026-11-23):** All Vouchers' tabs and Status words (All, Running, Scheduled, Paused, Drafts, Ended), as the prototype's page shares them: a Reward takes its Voucher's stage, and is Paused when staff turned it off. A Running one that Members still cannot claim (sold out, or for no current Tier) says why on hover over its chip. All Vouchers' Paused tab is the CDP's own, kept on both pages.

## 47. Where Voucher Settings live

The prototype's sidebar "lists places only": New Segment, New Voucher and the like are the top-right button of their list page. It has no page for the Tenant's voucher settings (the alert address when an Automation reaches a Voucher's cap, and the other switches of ADR-041). The CDP lists **Voucher Settings** under Vouchers, after All Vouchers.

- **Default:** in the sidebar, under Vouchers; the sidebar test lists it as the CDP's own.
- **Question (design):** keep it in the sidebar, or reach it from All Vouchers (a secondary button beside Add Voucher, or the page's More menu), or move it under Settings at the foot of the sidebar?
- **Parity (2026-11-20):** on the default; the page has no prototype to match, so the page-by-page list shows it as the CDP's own.
- **Answer (the user, 2026-11-23):** Take Voucher Settings out of the sidebar (the sidebar follows the prototype) and reach it from All Vouchers. Say "sidebar", not "rail".
- **Built (2026-11-23):** a secondary **Voucher Settings** button before Add Voucher on All Vouchers' page bar; the settings page's back arrow returns to All Vouchers, and the sidebar keeps All Vouchers lit there.

## 48. A slide-in holds the record's page, not a summary

The prototype's record slide-in (`slidein.js` `recordSlide`, 14 Nov) loads the record page itself with `?embed=1` under a 48px header, so "the slide-in and the page cannot drift apart: they are one page". The handoff had planned it as the Dashboard's Outlet and Item slide-ins are built: a summary component per record, shared by the page and the slide-in, filled from a `preview` prop. The CDP's record pages have tabs, paging, dialogs and actions (Adjust Points, Pause, Duplicate) that a summary would have to rebuild or leave out.

- **Default:** the prototype's way. The slide-in frames the record's page (the page leaves out the sidebar and the top bar, and its own heading's name, which heads the slide-in); everything on the page works in it. A visit within the record stays in it, another record moves the slide-in there, any other page closes it and goes there; a change saved in it reloads the list on close. Each opening loads the whole page in the frame (a skeleton until it has drawn), where a summary would load one prop.
- **Question (dev and design):** keep the record's page in the slide-in, or a shorter summary per record as the Dashboard's (quicker to open, but a second body per record to keep in step, and the page's actions only on Open Full Page)?
- **Parity (2026-11-20):** the slide-ins are matched on the default (built in 4g); the parity list adds no gap to them.
- **Answer (the user, 2026-11-23):** Follow the prototype (already built that way).

## 49. Which rows open a slide-in

The prototype opens a record in its slide-in from any row or link that names one (V17; Ivy, 14 Nov: "stick with list decision open slide in"); Open Full Page goes to the page, and a new tab (Ctrl or Cmd-click) still opens the page. The CDP does so for a Member, an order, a Segment and a Voucher, wherever one is listed: the four All lists, a Member's orders, an order's Member, a Segment's Members, Segment Performance's ranking, Loyalty Performance's tier rows (their Segment) and the builder's Matching Members, where the slide-in keeps the unsaved rule under it. A Reward opens its form page (it has no record page in the prototype); a Tier is a record in the prototype since 16 Nov (V17a), but the CDP has no Tier page, so its row opens the tier's Segment.

- **Default:** as above; Close and Escape add a step to the browser's history, as the Dashboard's slide-in does (Back opens it again).
- **Question (design):** are these the right places? Should a Reward have a record page and slide-in of its own?
- **Parity (2026-11-20):** on the default; no parity gap depends on it.
- **Answer (the user, 2026-11-23):** Follow the prototype (already built that way).

## 50. Where a Member's activity can be seen without the Activity tab

HITL 12 removed the profile's Activity tab, as the prototype's profile has none. It held four things.

- **Decided by the build (2026-11-23):**
  - **Consent history** (every change, its source, outlet and POS staff), **phones with the app** and the **audit trail** (staff edits and exports, the Member's own edits): no longer on screen. They stay in the Member's data export (More → Export Data, for staff with members.export), which also records the export in the audit trail. The Overview still shows the current consent, "Can Be Messaged On" and whether push can reach them.
  - **Messages sent to the Member** (each Campaign or Automation send, by SMS or push, and what came of it): no longer seen anywhere per Member, and not in the export: a send's page counts its deliveries but does not name who got it. The code that listed them per Member is removed (git history has it, should it come back).
- **Question (product):** is that enough, for support answering "why did I get this SMS?" or a PDPA request? Or should some of it come back (the messages in the export, or a section on the Overview)?
- **Answer (the user, 2026-11-23):** Put the messages in the data export (the build's recommendation); no new screen.
- **Built (2026-11-23):** the export's `messages` lists every SMS and push a Campaign or Automation sent the Member, oldest first: channel, Campaign or Automation and its name, the title and text, status (with the skip reason or failure, and whether a push fell back to SMS), and when it was queued, sent and delivered. Staff tests are left out. A "last message" line on the Overview is not built; it waits until support asks.

## 51. Members with no order are real, not only mock data

HITL 15's answer: no fifth band, and "Never visited" is probably mock-data noise. Checked before changing any count (2026-11-23): a real Member can have no order, in three ways.

- **The mini program or the app.** Signing in with a phone and its code signs a new customer up there and then (`POST /api/v1/consumer/members/verify`, 201), before any order: someone who signs in to look at the menu or their vouchers, and leaves, is a Member with no order.
- **POS's sign-up call** (the POS contract's §3.2): staff sign a customer up at the till before the order is reported. They have no order until it completes, and none at all if it is voided or never completes.
- **Only voided orders.** A voided order is not a Visit, so a Member whose orders were all voided has none.
- On the dev database, 1 of Hungry House's 61 Members has no order (an app sign-up). Staging and production were not checked.

- **Nothing changed:** Total Members still counts every Member who has joined, Never visited ones included; the Recency Distribution already has the prototype's four bands (no fifth), with a note in its legend saying how many have joined but never visited; Segments can still pick the Never visited stage.
- **Question (product):** with these real, keep Total Members counting them (and the legend's note), or leave them out of Total Members too?
- **Answer (the user, 2026-11-23):** Keep counting them in Total Members.

## 52. Where archived Segments are listed

The prototype has no archive, and All Segments' tabs are All, In Use and Not Used (HITL 22: no Archived tab). The CDP keeps Archive and Restore on a Segment of the Tenant's own (an archived Segment is not run and cannot be sent to, and its name is free again).

- **Decided by the build (2026-11-23):** archived Segments are left out of the tabs and their counts. The Status column, which the prototype filters as a list, offers **Archived** beside In Use and Not Used: ticking it lists them, and "Showing n of N" then counts them too. A Segment's page still says it is archived and offers Restore.
- **Question (design):** is the Status filter the right way back to them, or should archiving go (a Segment no Campaign uses is just deleted)?
- **Decided by the build (triage, 2026-11-23, Design):** the Status filter stays as the way to archived Segments. Closed.
- **Answer:**

## 53. Voucher Performance: how its figures are counted (group A, A1)

`voucher-performance.html` built as Voucher Performance (Vouchers ▸ Voucher Performance). Each call follows the Voucher's own page, so the two agree.

- **Dev: the use rate is the share of copies issued in the dates that have been used since.** The prototype divides uses in the dates by copies issued in them, which passes 100% when older copies get used.
  - **Affects:** [Voucher Performance ▸ Vouchers Used card: its use rate line](http://localhost:8002/vouchers/performance?period=28#kpi-used); [Voucher Performance ▸ Top Vouchers](http://localhost:8002/vouchers/performance?period=28#top-vouchers)
- **Dev: Repeat Orders counts each Voucher user once**, by their first use in the dates, as the Voucher's page does; the prototype weights by uses. *Too Soon to Tell* is users whose use was under 60 days ago and who haven't come back.
  - **Affects:** [Voucher Performance ▸ Repeat Orders](http://localhost:8002/vouchers/performance?period=28#voucher-repeat)
- **Dev: Back Within 30 and 60 Days leaves out Too Soon to Tell.** It's the share of a Voucher's users whose next order can already be judged.
  - **Affects:** [Voucher Performance ▸ Repeat Orders: Back Within 30 and 60 Days](http://localhost:8002/vouchers/performance?period=28#voucher-repeat)
- **Dev: the period is live from the POS Orders up to today**, as on the Voucher's page. Won Back reads the warehouse's stage history and counts Dormant only (HITL 33), so the Won Back tab's empty line says Dormant, not "Lapsing or Dormant".
  - **Affects:** [Voucher Performance ▸ the four cards](http://localhost:8002/vouchers/performance?period=28#kpis); [Voucher Performance ▸ who used them: Won Back](http://localhost:8002/vouchers/performance?period=28#voucher-who)
- **Design system: the KPI card's basis line sits under the figure** ("12.2% use rate, 123 issued"), as `KpiCard` does, not under the change. Bars and bubbles use the design system's data colours, as on the Voucher page.
  - **Affects:** [Voucher Performance ▸ the four cards](http://localhost:8002/vouchers/performance?period=28#kpis); [Voucher Performance ▸ value map](http://localhost:8002/vouchers/performance?period=28#value-map)
- **Product: who opens a Voucher.** The page is for anyone with `cdp.view` on a Tenant with the Mobile App. Its rows and bubbles open the Voucher only for staff who manage Vouchers.
  - **Affects:** [Voucher Performance ▸ Top Vouchers rows](http://localhost:8002/vouchers/performance?period=28#top-vouchers); [Voucher Performance ▸ value map bubbles](http://localhost:8002/vouchers/performance?period=28#value-map)
- **Answer (the user, 2026-11-25, relayed from another session):** "no" to only staff who manage Vouchers opening one. Built: the rows and bubbles here, and the Voucher rows on its figure pages, open the Voucher for everyone who sees Voucher Performance (`cdp.view`, a Tenant with the Mobile App). They can read it (Performance, Terms, Issues), and its back link goes to Voucher Performance. Activate, Pause, Resume, Edit, Duplicate, End and Send in a Campaign show and work only for staff who manage Vouchers; All Vouchers stays theirs.
- **Answer (the user, 2026-11-25, in chat):** the use rate stays as built: of the copies issued in the dates, the share used since.
- **Answer (the user, 2026-11-25, in chat):** Repeat Orders counts each use, "because it is Voucher used", as the prototype. Built (eb9c54b8): a Member who used two Vouchers counts twice, each by their next order with no Voucher after that use. Back Within 30 and 60 Days on Top Vouchers, and each Voucher's own Repeat Orders, count uses too, so the pages agree; Too Soon to Tell is uses under 60 days ago with no order since.
- Superseded 2026-12-08 by prototype v1.1 (users), under the user's rule: each Voucher's own Repeat Orders counts its users, by their next order after their last use in the dates (W9); Voucher Performance still counts uses.

## 54. Voucher Performance's figure pages (group A, A1b)

`vouchers-used.html`, `discount-given.html`, `voucher-order-sales.html` and `voucher-roi.html` built at `/vouchers/performance/<the prototype's file name>`. Voucher Performance's KPI cards open them, keeping the period. They're the first pages on the measure kit (`components/measure`), which A2's Member Trends pages reuse.

- **Dev: a point a day.** The trend drew every day in the dates, as on the Voucher's page, not the prototype's weeks or months for long periods. The answer below changed this.
  - **Affects:** [Vouchers Used's page: the line (91 days, a point a week since HITL 54's answer)](http://localhost:8002/vouchers/performance/vouchers-used?period=91#measure-trend)
- **Dev: real order channels and outlets.** Order Channels and Outlets read each use's own order, not the prototype's modelled shares.
  - **Affects:** [Vouchers Used's page: breakdown, Order Channels and Outlets](http://localhost:8002/vouchers/performance/vouchers-used?period=28#measure-breakdown)
- **Dev: Distribution Methods is each used copy's Offer Issue** with All Vouchers' *Given Through* labels: Campaign, Automation, Points (Reward), Issued by staff (a Segment). A copy with none reads *Not known*.
  - **Affects:** [Voucher ROI's page: breakdown, Distribution Methods](http://localhost:8002/vouchers/performance/voucher-roi?period=28#measure-breakdown:Distribution Methods)
- **Dev: Voucher ROI's line has gaps on days with no discount**, where the prototype carries the last value. A breakdown part with no discount is left out.
  - **Affects:** [Voucher ROI's page: the line](http://localhost:8002/vouchers/performance/voucher-roi?period=28#measure-trend)
- **Dev: money to the sen** (`formatMoney`). The prototype shows whole ringgit.
  - **Affects:** [Discount Given's page: figure and line](http://localhost:8002/vouchers/performance/discount-given?period=28#measure-trend)
- **Dev: Vouchers Issued has no page.** The prototype's figure row leaves it out, so its card doesn't open.
  - **Affects:** [Voucher Performance ▸ the four cards](http://localhost:8002/vouchers/performance?period=28#kpis)
- **Design system: colours.** The figure's line is `--series-1`. Compare with and Compare vouchers share the four compare colours (`--d1` to `--d4`); each line keeps its colour as others come and go.
  - **Affects:** [Vouchers Used's page: the line and compare lines](http://localhost:8002/vouchers/performance/vouchers-used?period=28#measure-trend)
- **Design system: the breakdown's column widths follow the prototype**: a count or money 132px, a share 96, This Period and Previous Period 120, a change 104, widened for a longer header. The name takes the rest, at least 220px.
  - **Affects:** [Vouchers Used's page: breakdown](http://localhost:8002/vouchers/performance/vouchers-used?period=28#measure-breakdown)
- **Product: who opens a Voucher.** As HITL 53, answered: the rows open the Voucher for everyone who sees the page.
  - **Affects:** [Vouchers Used's page: Voucher rows](http://localhost:8002/vouchers/performance/vouchers-used?period=28#measure-breakdown)
- **Answer (the user, 2026-11-25, relayed from another session):** "data point should be based on date range, can refer to dashboard". Built with the Dashboard's rule (`TrendInterval::forDays`): up to 31 days, a point a day; up to 98, a point a week (counted back from the last day, so a first week cut by the first order is short); up to 731, a calendar month (cut to the dates); longer, a year. The period before lines up point for point. A flow sums its point's days (Vouchers Used, Discount Given, New Members, Came Back, points issued). A rate is built from its point's summed parts (Voucher ROI from the week's sales and discount; the Second-Order Rate from the week's cohorts; Came Back and Went Quiet from the week's moves over the Members quiet or Active the day before). It covers every trend and KPI card spark on Voucher Performance and each Voucher's page, HITL 55's Member Trends pages and cards, HITL 57's Member Contribution, and Loyalty Performance. Axis labels and the hover give each point's dates.
  - **Dev: a headcount reads its point's last day** (Total, Active, Lapsing Members, Active Rate, points outstanding and their liability), as its card reads the period's last day. The Dashboard draws its Members figures a day at a time whatever the length. A Voucher's line still starts at its first issue; a point that ends before it is a gap.
  - **Affects:** [Active Members' page: the line (91 days)](http://localhost:8002/lifecycle/active-members?period=91#measure-trend); [Total Members' page: the line (91 days)](http://localhost:8002/lifecycle/members-total?period=91#measure-trend)
  - Left as they are: a Segment's trend (its own windows) and the Member and Segment pages' charts.

## 55. Member Trends' figure pages (group A, A2)

`members-total.html`, `new-members.html`, `active-members.html`, `active-rate.html`, `second-order-rate.html`, `lapsing.html`, `came-back.html` and `went-quiet.html` built at `/lifecycle/<the prototype's file name>` on the measure kit. Member Trends' six cards now open them with the period, as in the prototype (before, they opened All Members filtered by stage).

- **Dev: a point a day, and what each figure compares with.** Every day in the dates, as HITL 54. A headcount (Total, Active, Active Rate, Lapsing) reads the last day against the day before the dates, as its card. A flow (New Members, Came Back, Went Quiet, Second-Order Rate) compares with the period before.
  - **Affects:** [Active Members' page: figure against the day before](http://localhost:8002/lifecycle/active-members?period=28#measure-trend); [New Members' page: figure against the period before](http://localhost:8002/lifecycle/new-members?period=28#measure-trend)
- **Dev: profile facts are as they are now.** Tier, preferred order channel, rhythm, joining outlet and first order channel come from each Member's profile on the as-of date; the warehouse keeps no history of them. So a breakdown's period before groups Members by where they stand now.
  - **Affects:** [New Members' page: breakdown](http://localhost:8002/lifecycle/new-members?period=28#measure-breakdown); [Active Members' page: breakdown](http://localhost:8002/lifecycle/active-members?period=28#measure-breakdown)
- **Dev: no "left" figures.** The prototype's *Became Inactive or Anonymised* compare line and Movement's *Left while Active* row are dropped. Members never leave; anonymising keeps them (ADR-043).
  - **Affects:** [Active Members' page: compare lines and Movement](http://localhost:8002/lifecycle/active-members?period=28#measure-trend)
- **Dev: Movement has a First Order row** (a Member who had never visited ordering for the first time), so the bridge adds up from start to end.
  - **Affects:** [Active Members' page: Movement](http://localhost:8002/lifecycle/active-members?period=28#measure-breakdown)
- **Dev: Came Back and Went Quiet's figure compares two days**: where each Member stood the day before the dates against the last day (the prototype's `activeFlows`). The line is each day's own moves.
  The two can disagree. A Member who goes quiet and comes back within the dates is in the line twice and not in the figure. On dates the first order cuts (nobody was Active before), Went Quiet reads 0 while its line shows the day's moves. Likewise, Movement's *New Members* row counts only new Members still Active on the last day; New Members' page counts everyone who joined.
  - **Affects:** [Came Back's page: figure and line](http://localhost:8002/lifecycle/came-back?period=28#measure-trend); [Went Quiet's page: figure and line](http://localhost:8002/lifecycle/went-quiet?period=28#measure-trend)
- **Dev: Second-Order Rate's line** is, each day, the share of the Members who joined 30 days before who ordered again within 30 days (empty on a day nobody joined). *Average of Last 12 Cohorts* is the rate over everyone who joined in the 364 days before (the prototype's `so(last-395, last-30)` reads 30 days earlier still). With nobody to judge, the figure reads –, not the prototype's 0, captioned *nobody joined 30 days before these dates*; the chart still draws the period before and the compare lines.
  - **Affects:** [Second-Order Rate's page: figure, line and Average of Last 12 Cohorts](http://localhost:8002/lifecycle/second-order-rate?period=28#measure-trend)
- **Dev: names.** Outlets show their code until the outlet names come through (`OrderNames`). A Member with no order reads *No order yet* under First Order Channels. Joining sources and rhythms use All Members' and the Segment rules' names (*Signed up at POS / in the app / in the mini program*; *Weekly … Not known yet*), not the prototype's (*In store / Mobile App / Mini Program*; *Weekly Regulars … Rhythm Not Yet Known*), so a fact reads the same on every page.
  - **Affects:** [New Members' page: breakdown names](http://localhost:8002/lifecycle/new-members?period=28#measure-breakdown)
- **Dev: open lists show what's there.** Outlets and First Order Channels list those with Members in either period, not the prototype's fixed Mini Program / POS / Kiosk and every outlet. The Outlets filter (HITL 16, A6) brings the outlet list.
  - **Affects:** [New Members' page: breakdown, Outlets](http://localhost:8002/lifecycle/new-members?period=28#measure-breakdown:Outlets)
- **Dev: Total Members' Recency Stages has a Never visited row**, a fifth beside the prototype's four, so the stages add up to Total Members (Members with no order are real, HITL 51).
  - **Affects:** [Total Members' page: Recency Stages](http://localhost:8002/lifecycle/members-total?period=28#measure-breakdown)
- **Product: reaching Came Back and Went Quiet.** The prototype opens them only from its index. Here, Active Members' Movement rows open New Members, Came Back and Went Quiet.
  - **Affects:** [Active Members' page: Movement rows](http://localhost:8002/lifecycle/active-members?period=28#measure-breakdown)
- **Design system: the segmented switch scrolls sideways when its tabs don't fit** (Active Members' four tabs on a phone). The page never does.
  - **Affects:** [Active Members' page: breakdown tabs, on a phone](http://localhost:8002/lifecycle/active-members?period=28)
- **Answer (the user, 2026-11-25, in chat):** Came Back and Went Quiet count every move in the dates, so the figure is its line's sum and a Member who went quiet and came back counts in both. Built (6d04110a): Movement counts the moves too and still adds up; its New Members row is a move into Active by a Member who joined in the dates, First Order one by a Member who joined before. Profile facts as they are now: OK for now.

## 56. The Acquisition Funnel's page (group A, A2)

`acquisition-funnel.html` built at `/lifecycle/acquisition-funnel`, opened from the chevron on Member Trends' Acquisition Funnel card, keeping the period. `cdp_orders_daily` is now kept by outlet, channel and order type, with Gross Sales; Member Contribution reads it too.

- **Dev: no App Users, so one ranking.** The funnel ends at Unique Members (HITL 14, group D), so there is no App Use step or its ranking. The Orders group isn't a choice either: no picked ring, and the ranking is always Member Share of Orders.
  - **Affects:** [Acquisition Funnel: the funnel](http://localhost:8002/lifecycle/acquisition-funnel?period=28#funnel)
- **Dev: the ranking lists outlets and channels with an order in the dates**, highest Member Share of Orders first (ties by orders), each order at its own outlet and channel. One with orders only in the period before isn't listed. Outlets show their code until the POS sends names (`OrderNames`); channels use the CDP's names (POS, Mini program, App).
  - **Affects:** [Acquisition Funnel: Member Share of Orders ranking](http://localhost:8002/lifecycle/acquisition-funnel?period=28#rate-rank)
- **Dev: no line under the title.** The prototype's "How many customers we get to know, and where we lose them." is dropped, as on every figure page; the title is in the top bar.
  - **Affects:** [Acquisition Funnel's title](http://localhost:8002/lifecycle/acquisition-funnel?period=28)
- **Design system: the funnel's bars are `--bar` (Beely blue)**, as on Member Trends' card, not the prototype's lighter `--brand-400`. The ranking is the design system's table (40px rows, No. at the card's edge).
  - **Affects:** [Acquisition Funnel: the funnel](http://localhost:8002/lifecycle/acquisition-funnel?period=28#funnel); [Acquisition Funnel: the ranking table](http://localhost:8002/lifecycle/acquisition-funnel?period=28#rate-rank)
- **Dev: changes use the CDP's format.** Point and percent changes drop a trailing zero ("5pp", not the prototype's "5.0 pts"), as every CDP change pill (`change.ts`). The tooltips and the drop line keep Member Trends' card wording ("Orders that carried a Member…", "with no Member").
  - **Affects:** [Acquisition Funnel: change pills and tooltips](http://localhost:8002/lifecycle/acquisition-funnel?period=28#funnel)
- **Answer (the user, 2026-11-25, relayed from another session):** "its probably pp, not pts". Built: every CDP change in points reads "pp", no space ("+1.2pp", as the Dashboard), on every change pill and Member Contribution's Change columns. The trailing zero still drops ("5pp").

## 57. Member Contribution (group A, A3)

`contribution.html` built at `/orders/contribution`, first under Orders in the sidebar (Member Contribution, then All Orders), with the Outlets filter beside the period. Its four cards open `member-share`, `member-sales`, `guest-sales` and `member-aov` on the measure kit, keeping the period and the outlets picked. `cdp_member_daily` now keeps each Member's Gross Sales for the Tiers split.

- **Dev: four figure pages, not six.** The prototype also has Member Orders and Guest AOV pages. Here they're compare lines on Member Sales and Member AOV, so every card opens a page and no page repeats another's chart.
  - **Affects:** [Member Contribution ▸ the four cards](http://localhost:8002/orders/contribution?period=28#kpis); [Member Sales' page: Member Orders compare line](http://localhost:8002/orders/contribution/member-sales?period=28#measure-trend)
- **Dev: a Member's tier is the one they hold on the as-of date**, from the profile, as HITL 55. There's no tier history, so the period before is split by today's tiers. Tiers show only on Member Sales and Member AOV (a guest has no tier); Members with no tier come last.
  - **Affects:** [Member Sales' page: Tiers](http://localhost:8002/orders/contribution/member-sales?period=28#measure-breakdown:Tiers); [Member AOV's page: Tiers](http://localhost:8002/orders/contribution/member-aov?period=28#measure-breakdown:Tiers)
- **Dev: no Delivery Apps row.** The CDP's channels are POS, Mini program and App; there are no delivery-app channels to group. A part with no Member orders shows a dash in Member AOV and Uplift.
  - **Affects:** [Member Contribution ▸ Order Channels](http://localhost:8002/orders/contribution?period=28#contribution-channels)
- **Dev: the Outlets filter is a flat list** (`OutletFilter`, also used in A6). The CDP knows no regions, so no region groups. Outlets show their code until the POS sends names (`OrderNames`). The icon is the Dashboard's map pin. Each tick applies at once and is kept in the URL; Clear picks none and the page shows no orders.
  - **Affects:** [Member Contribution's Outlets filter](http://localhost:8002/orders/contribution?period=28)
- **Dev: money to the sen** (`formatMoney`), as HITL 54. The prototype shows whole ringgit.
  - **Affects:** [Member Contribution ▸ the four cards](http://localhost:8002/orders/contribution?period=28#kpis)
- **Dev: wording.** "Member" and "Gross Sales", as in the rest of the CDP (ADR-039). The Member AOV card's line reads ":share above Guest AOV".
  - **Affects:** [Member Contribution ▸ Member AOV card](http://localhost:8002/orders/contribution?period=28#kpi-memberAov)
- **Dev: no line under the title**, as on every page; the title is in the top bar.
  - **Affects:** [Member Contribution's title](http://localhost:8002/orders/contribution?period=28)
- **Design system: the two half-width cards size their columns to the content** (Order Channels, Order Types), so the AOV view's four columns fit beside the name. The Outlets card keeps the prototype's widths. Each table scrolls sideways in its card on a phone.
  - **Affects:** [Member Contribution ▸ Order Channels](http://localhost:8002/orders/contribution?period=28#contribution-channels); [Member Contribution ▸ Order Types](http://localhost:8002/orders/contribution?period=28#contribution-types)
- **Design system: a third unit gets no axis.** On Member Sales, Member Orders takes the right axis. Tick Member AOV too and it gets its own scale with no axis, its values in the tooltip (the design system's trend chart). The prototype puts both on the right.
  - **Affects:** [Member Sales' page: the chart with compare lines ticked](http://localhost:8002/orders/contribution/member-sales?period=28#measure-trend)
- **Design system: a KPI card's name stays on one line**, cut with an ellipsis when the card is narrow ("Member Share o…" on a phone), as on the Dashboard; the prototype wraps it. The full name is in its definition on hover.
  - **Affects:** [Member Contribution ▸ Member Share of Sales card](http://localhost:8002/orders/contribution?period=28#kpi-share)
- **Design system: the two-tone bar uses two new hi-fi tokens**, `--contrib-member` (Beely blue, light) and `--contrib-guest` (ink, light). Uplift below zero is the one red, as in the prototype.
  - **Affects:** [Member Contribution ▸ Outlets](http://localhost:8002/orders/contribution?period=28#contribution-outlets)
- **Answer (the user, 2026-11-25, in chat):** tiers as they are now: OK for now. The Outlets filter with none ticked shows every outlet, not an empty page. Built (5fc089af): Clear unticks them all so one can be ticked, the page reading all outlets meanwhile.

## 58. Ordering Habits (group A, A4)

`habits.html` built at `/orders/habits`, second under Orders in the sidebar (Member Contribution, Ordering Habits, All Orders), with the Outlets filter beside the period. Its four cards open `member-orders`, `orders-per-member`, `visit-cadence` and `repeat-rate` at `/orders/habits/<file>`, keeping the period and the outlets picked. The warehouse now loads each order's items (`pos_order_lines`, the current order version only) and builds three marts for the page: Member orders by hour, each Member's visit days with the gap before each, and each order's items.

- **Dev: Member Orders' page is built like Member Contribution's.** Same kit: Guest Orders and Total Orders to compare; Order Channels, Outlets, Order Types and Tiers. It goes back to Ordering Habits and follows the Outlets filter. HITL 57's Member Orders compare line on Member Sales stays.
  - **Affects:** [Member Orders' page](http://localhost:8002/orders/habits/member-orders?period=28#measure-trend)
- **Dev: brand-wide figures say so.** Orders per Member, the Median Visit Cadence and the Repeat Rate count every Member who ordered, at any outlet (the prototype's `PANEL`). With outlets picked, their cards read "vs prev 28 days, all outlets", and their pages have no Outlets filter.
  - **Affects:** [Ordering Habits ▸ the four cards, an outlet picked](http://localhost:8002/orders/habits?period=28&outlets=HH-BANGSAR#kpis)
- **Dev: points, not rolling windows.** Card sparks and figure page lines draw the period's points (HITL 54's answer), each over its own days, not the prototype's rolling window ending each day. A point with no Member shows nothing, not 0.
  - **Affects:** [Ordering Habits ▸ card sparks](http://localhost:8002/orders/habits?period=28#kpis); [Orders per Member's page: the line](http://localhost:8002/orders/habits/orders-per-member?period=28#measure-trend)
- **Dev: the Visit Cadence counts visit days.** The gap is the days between one visit day and the one before, as Rhythm counts it (two orders on one day are one visit day), not the prototype's gap between orders. The day before can fall before the dates. A median of an even count can read half a day ("4.5 days"). Its page's breakdown is over those gaps (*Repeat Orders*).
  - **Affects:** [Ordering Habits ▸ Median Visit Cadence card](http://localhost:8002/orders/habits?period=28#kpi-cadence); [Visit Cadence's page](http://localhost:8002/orders/habits/visit-cadence?period=28#measure-trend)
- **Dev: the heatmap's hours run from the first to the last hour with a Member order in the dates** (the Dashboard's rule); the CDP knows no opening hours. Rows start at 5am on the CDP's Day Parts (Breakfast 5am, Lunch 11am, Tea 3pm, Dinner 6pm, Supper 10pm), so supper after midnight ends its business day's row. Quietest While Open looks at 8am to 10pm, Monday to Thursday, as the prototype, but only within the hours drawn, so an hour before the first order is never the quietest.
  - **Affects:** [Ordering Habits ▸ weekday by hour heatmap, Busiest and Quietest](http://localhost:8002/orders/habits?period=28#habits-heat)
- **Design system: the heatmap is the Dashboard's weekday by hour heatmap**, plus the prototype's Share column and Day Part band tips. A cell's tip is the browser's (its title), not the prototype's dark tip. Busiest Time and Quietest While Open sit above it, as the prototype.
  - **Affects:** [Ordering Habits ▸ weekday by hour heatmap](http://localhost:8002/orders/habits?period=28#habits-heat)
- **Dev: Frequently Bought Together reads the Members' order items**, each item once per order. A combo's items were sold as a set, so two items from one combo never make a pair. Items show their code until the POS sends names (`OrderNames`).
  - **Affects:** [Ordering Habits ▸ Frequently Bought Together](http://localhost:8002/orders/habits?period=28#habits-together)
- **Dev: Discount Reliance counts the Members who ordered in the dates** (not every Member, as the prototype's model), by the share of their orders a Voucher paid for, as a discount or as cash, at the outlets picked. It shows only with the Mobile App, which Vouchers come with. Its colours are the heat steps (the CDP has no `--seq` tokens), and its third column reads *Share*, the design system's distribution table.
  - **Affects:** [Ordering Habits ▸ Discount Reliance](http://localhost:8002/orders/habits?period=28#habits-reliance)
- **Dev: no line under the title**, as on every page.
  - **Affects:** [Ordering Habits' title](http://localhost:8002/orders/habits?period=28)
- **Answer (the user, 2026-11-25, in chat):** the Visit Cadence counts the gap between orders, as the prototype: a second order on the same day is 0 days. Built (668e25bb): mart `cdp_member_order_gaps` replaces `cdp_member_visit_days`; a Member's Usual Gap (Rhythm) still counts days.
- **Answer (the user, 2026-11-25, in chat):** Discount Reliance counts only the Members who ordered in the dates, as built.

## 59. Home, Coming Up, Jump Back In, the Calendar and the Setup Guide (group A, A5)

`home.html` built at `/`, first in the sidebar. Signing in lands here (it used to redirect to All Members). The greeting card, the period bar with the Outlets filter, then three figure cards, each from its own module (one card, one definition): Active Members and Lapsing from Member Trends, Member Share of Sales from Member Contribution.

- **Dev: three cards in a row.** Overall ROI is out (HITL 3), so three cards fill the width, stacking when there's no room, rather than four with a gap.
  - **Affects:** [Home ▸ the three cards](http://localhost:8002/?period=28#kpis)
- **Dev: Active Members and Lapsing are brand-wide.** Member Trends counts every Member, so with outlets picked those cards read "vs prev 28 days, all outlets" (the prototype's `kpiCaption('flow', {brand})`). Member Share of Sales follows the pick. Each opens its own figure page with the dates.
  - **Affects:** [Home ▸ the three cards, an outlet picked](http://localhost:8002/?period=28&outlets=HH-BANGSAR#kpis)
- **Dev: shortcuts depend on what the person may do.** New Campaign and Add Broadcast need `campaigns.manage`; New Voucher needs the Mobile App and `vouchers_rewards.manage`; New Segment needs `segments.build`. With none, only the greeting shows. All Shortcuts lists them under Frequently used and Also. New Banner or Pop-up and Import Members aren't built (HITL 3 groups B and D), so they're left out. Add Broadcast opens All Campaigns, since a Broadcast is added from its Campaign.
  - **Affects:** [Home ▸ greeting and shortcuts](http://localhost:8002/?period=28#home-greeting)
- **Dev: the greeting** uses the person's own clock and the first word of their name. The date is the Malaysian day, where the Tenants trade.
  - **Affects:** [Home ▸ greeting](http://localhost:8002/?period=28#home-greeting)
- **Dev: Coming Up and the Calendar list sends, voucher runs and public holidays.** Each Campaign's scheduled Broadcast, on its Malaysian send day, opening its Campaign. Each active or paused Voucher, over the days it runs, opening it (Mobile App only). A draft Voucher has no run days yet and an ended one is done, so neither shows. Loyalty rules and tier benefits apply the moment they're saved, so there are no Loyalty events. The Calendar's line reads "Next five weeks: sends, voucher runs and public holidays".
  - **Affects:** [Home ▸ Coming Up](http://localhost:8002/?period=28#coming-up); [Calendar](http://localhost:8002/calendar#calendar)
- **Dev: one five-week window.** Both read from this week's Monday to the Sunday five weeks on, so Home's next five are the Calendar's first five. Past that, Home says "Nothing scheduled yet.". A Voucher already running is under Today, as the prototype.
  - **Affects:** [Home ▸ Coming Up](http://localhost:8002/?period=28#coming-up); [Calendar: the five weeks](http://localhost:8002/calendar#calendar-grid)
- **Dev: public holidays come from a file in the repo**, one a year (`apps/cdp/resources/holidays/my-2026.json`, `my-2027.json`), copied from JPM's *Hari Kelepasan Am Persekutuan dan Negeri* lists plus the states' own declarations; no outside service. A test fails from 1 October when next year's file is missing. 2027's moon-dependent dates and every replacement day are marked provisional ("date may change" in their title); the 2027 file needs a refresh after the moon sightings and new state declarations. A holiday in every state reads as national; a state one names its states ("Thaipusam (Johor, Kedah and 5 more states)", every state in its title), since the CDP doesn't know an outlet's state. Days in a row with one name are one bar. Where sources differed the federal list won; the private-sector-only 3 Feb 2026 Federal Territories day is left out.
  - **Affects:** [Calendar: holidays](http://localhost:8002/calendar#calendar-grid)
- **Dev: Jump Back In is kept on the server, per person and Tenant.** Opening a Campaign, Voucher or Segment page (or its slide-in, as the prototype's frame does) records it in the app database. The newest 20 per person are kept; Home shows the last 5 they can still open, under the record's current name. A deleted one drops out, and so does one their role or plan no longer opens (Vouchers need the Mobile App, Segments `segments.build`). A draft Voucher has the prototype's Draft chip. Empty, the card says "The Campaigns, Vouchers and Segments you open show here." (the prototype always has sample rows). Times use the person's clock: "Today, 09:42", "Yesterday, 16:05", "16 Oct, 15:12".
  - **Affects:** [Home ▸ Jump Back In](http://localhost:8002/?period=28#jump-back-in)
- **Dev: the Setup Guide lists only the steps built.** Set the loyalty rules, Set the tiers, Set messaging limits, Create your first voucher (Mobile App only) and Send your first campaign, in the prototype's groups. Import your members, Set up referrals and Add banners and pop-ups aren't built (HITL 3 groups B and D), so they're left out. The prototype's "Choose tier benefits" reads "Set the tiers" ("Each tier, when members reach it and how fast they earn."), since the CDP's tiers have no benefits of their own to choose.
  - **Affects:** [Setup Guide's page](http://localhost:8002/setup#setup-page)
- **Dev: a step is done when the records show it.** Loyalty rules: a saved programme changed its earning, expiry, redemption or points-to-cash, or was turned on. Tiers: the tiers were changed. Messaging limits: the Messaging Rules were saved. First voucher: any Voucher exists, a draft too. First campaign: a Campaign's Broadcast is going out or sent. The first campaign is locked until the first voucher is done, as the prototype; without the Mobile App there's no voucher step and no lock.
  - **Affects:** [Setup Guide's page](http://localhost:8002/setup#setup-page)
- **Dev: staff can still mark a step done by hand, or Skip all**, as the prototype, for when the defaults suit the Tenant. Marks are kept on the server, shared by the Tenant's staff. A step marked by hand can be unmarked; one done from the records can't.
  - **Affects:** [Setup Guide's page](http://localhost:8002/setup#setup-page)
- **Dev: the Setup Guide is for staff who may configure loyalty** (Admin and Marketer), who can take every step. Nobody else sees the Setup icon, and the page and its marks refuse them. The icon sits at the top bar's right with the prototype's red dot, and goes once every step is done. The prototype reaches the Setup Guide's page through its global search, which the CDP hasn't got, so the popover's footer links it ("Open the Setup Guide", beside Done). Once every step is done, the page, with Beely's congratulations, is only at `/setup`.
  - **Affects:** [The top bar's Setup icon and its page](http://localhost:8002/setup)
- **Dev: two shortcut descriptions are cut to what the CDP does.** New Campaign: "Message members with an offer, once or on a schedule" (a trigger is an Automation's, a separate page). Add Broadcast: "Send a campaign's message again, to the same or more members" (a Campaign has no status of its own, slice 10, D11, so none is "running").
  - **Affects:** [Home ▸ shortcuts](http://localhost:8002/?period=28#home-greeting)
- **Design system: the Calendar and the Setup Guide go back by the top bar's back chevron**, as every page under another, not the prototype's "Back to Home" line. Home has no subtitle, as no page has.
  - **Affects:** [Calendar's back chevron](http://localhost:8002/calendar); [Setup Guide's back chevron](http://localhost:8002/setup)
- **Dev (2026-11-25, the user: Back goes to the page before): every page's Back goes to the page the reader came from, as they left it.** It uses the prototype's trail (`shell.js` `trail`, `ensureBack`): the tab's pages in its sessionStorage, tooltip "Back to <page>". A page is its path, so a filter or a record's slide-in isn't a step. Coming back to the page before ends the step after it (also when an edit form saves back to its record). It visits that page's address; it isn't the browser's Back (here a filter adds to the browser's history; in the prototype it doesn't). Opened cold, Back goes to the page this one sits under, tooltip "Back"; a main-menu page has none, as the prototype.
  - **Affects:** [Every page under another: the back chevron](http://localhost:8002/calendar)
- **Design system: Coming Up is a card that opens the Calendar** (the Panel's link with its chevron, below its days and rows), not the prototype's separate 28px chevron button.
  - **Affects:** [Home ▸ Coming Up](http://localhost:8002/?period=28#coming-up)
- **Answer (the user, 2026-11-25, in chat):** the Setup Guide stays for Admin and Marketer only, as built.
- **Answer (the user, 2026-11-25, in chat):** Coming Up and the Calendar show every public holiday, federal and state, each labelled, as built.
