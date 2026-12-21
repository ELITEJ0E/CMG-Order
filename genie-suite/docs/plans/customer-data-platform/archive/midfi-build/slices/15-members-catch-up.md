# Slice 15 — All Members and the Member profile, as the midfi

**Outcome:**
- **All Members is the midfi's Members list** (`members.html`): four KPI cards that filter the table, a paged table with a filter on each column, sort, *Edit Columns* and *Export*, and the Member facts staff ask about (Lifecycle Stage, Visits, spend, tier, points, where they joined).
- **The Member profile answers "what's going on with this Member?"** as the midfi's `member.html` does: KPI cards, the facts grouped by section, what they order, every order with its points, how the points balance was reached, and the Rewards they redeemed. The CDP's own panels stay: consent and its history, phones with the app, the audit trail, Edit, Export, Delete and *Adjust points*.

*Status: **built** 2026-11-04 ([ADR-040](../../../../../adr/040-all-members-runs-in-the-customer-api.md); approved by the user 2026-11-04: "ok you can build now"; D1 as option C, D4–D15 as proposed). The user asked on 2026-11-03 to compare the midfi's Members pages with the built CDP and build what is missing, as a new slice. The midfi files are in `reference/Customer Data Platform/files/midfi/` (`members.html`, `member.html`, `member-data.js`). Slice 4 built both pages "as far as slice 4's data reaches"; the facts they lack have been in the warehouse since slice 8a.*

## The gap (2026-11-03)

**All Members** today: cards for Members and consent to SMS, Email and WhatsApp; one search box; Name, Phone, Joined and Consent; Previous and Next. The midfi has 20 columns (12 shown by default), cards that filter, a filter and sort on every column, *Edit Columns*, a CSV export, filter chips with a results line, 25/50/100 rows a page, and the view kept on the way back from a profile.

**The profile** today: Profile, Consent, Phones with the app, Visits (the latest 20), Points and the Audit trail. The midfi adds KPI cards, Engagement, Preferences and Sign-up facts, Top Items, Category Mix, every order with points earned, a running total and expiry, a points reconciliation, and Rewards Redeemed.

**Also missing:** [`what-done-looks-like.md`](../what-done-looks-like.md) M4 is ticked, but the profile shows no Vouchers and no Campaigns the Member was sent.

**Where each midfi field comes from:**

| Midfi field | In the CDP |
|---|---|
| Member ID, Mobile, Name, Email, Birthday | `members` (Customer API database) |
| Status, Last Seen, Visits, Total Spent, AOV, Visit Cadence, Rhythm | `cdp_member_profile`: `lifecycle_stage`, `last_visit_on`, `visits_total`, `collected_total`, `usual_gap_days` |
| Tier, Points | The CDP's ledger and tier changes (live); also in `cdp_member_profile` as of the as-of date |
| Usual Outlet, Usual Channel, Usual Order Type | `cdp_member_profile`: `favourite_outlet_id`, `main_channel`, `main_order_type` |
| Usual Day Part | Not in the profile mart; `pos_orders` gives it (`OrderColumn::DayPart`) |
| Acquisition Source, Acquisition Outlet, Joined Date | `members.join_source` (POS, mini program or app; no method inside it), `joined_outlet_id`, `created_at` |
| Contactable | Current consent per channel |
| App Account | Partly: push devices; no first sign-in is recorded |
| Top Items, Category Mix | `pos_order_lines` (item and category **IDs**, since slice 12d); none for orders recorded before 12d |
| Order Transactions with points | `pos_orders.points_earned`, `points_expire_on` (slice 12d) |
| Rewards Redeemed | Reward exchanges (slice 13d) |
| City, State, Addresses, Usual Payment | **Not held**: no producer sends an address or a payment method |
| *Inactive* status | **No such stage**: the CDP's stages are *Never visited* to *Dormant*; a deleted Member is hidden (slice 14) |

## Decisions (with the user)

| # | Question | Decision |
|---|---|---|
| D1 | How fresh are All Members' facts, and where does All Members run? | **Live, in the Customer API** (the user, 2026-11-03: option C of [member-data-design.md](../member-data-design.md), section 11). All Members runs in the Customer API's class, on its connection, over the state it already keeps live (`members`, `member_consents`, `member_points`, `member_rhythms`), as All Transactions does (slice 12d). Nothing is copied: one copy of personal data, every default column live and sortable, names included. See D5 and D6. <br>• *Changed 2026-11-03:* the first answer was option D (facts as of the warehouse refresh, in `genie_cdp`), then D+. The user chose C instead: the reason D was picked, that the Customer API will be scaled, is met by a read replica, since this list writes nothing. <br>• *Corrected 2026-11-03:* a Broadcast's audience (the Audience Snapshot) is taken from the Segment as of the last Closed Day, not fresh at send (`apps/cdp/CONTEXT.md`); that question is the design notes' open item 9, not this slice's. |
| D2 | Who may export All Members, and with what? | **`members.export`, audited** (the user, 2026-11-03). Only staff with `members.export` export; the CSV holds the filtered rows in the columns shown, personal data included, with a PDPA note. Each export is logged: who, when, the filters and the row count. |
| D3 | Does the profile also get the Member's Vouchers and the messages they were sent (M4's gap)? | **Yes, in this slice** (the user, 2026-11-03): a **Wallet** panel (the copies held, used and expired, with their Voucher and the Campaign or Automation that issued them) and a **Messages** panel (the Broadcasts and Automation sends that reached the Member, by channel, with delivery status). |

## Decisions on the design (proposed)

| # | Question | Proposal |
|---|---|---|
| D4 | Where | **The existing routes:** `/members` and `/members/{id}`. *Back to All Members* restores All Members' filters, sort and page, which are in the URL (as slice 12d's D4). The profile's orders open `/transactions/{id}?from=member`, as now. |
| D5 | All Members' table (D1) | **`MemberList` in `App\Customer\Members`, on the Customer API's connection,** filtering, sorting and paging in one query over `members`, `member_consents`, `member_points` and `member_rhythms`. <br>• **New on `member_rhythms`:** the total spent (as dbt's `collected_total`: what the Member's Visits collected less what was refunded, the user 2026-11-04, in dbt's `int_cdp_visits` too; a refund also moves the rhythm, and `rhythms:check` leaves out Members with an order changed after the as-of date) and the first day visited (First Visit), kept by `Rhythms::follow` in the order's transaction and by `Rhythms::rebuild`, as 12d stored its sort values on `pos_orders`. `member_rhythms` stays in `genie_cdp_customer`: it is written in the order's transaction and C needs it beside `members` (design notes, section 11). <br>• **The Lifecycle Stage** is derived in the query from `last_visit_on` and `usual_gap_days`, mirroring dbt's `cdp_lifecycle_stage` (`macros/cdp.sql`). A parity test runs both on the same rhythms, as `MomentsTest` does for Lapsing, so All Members and the Lifecycle page differ only by the day. <br>• **Search** by name, email or phone is `Member::scopeSearch`, in the same query: no cap. <br>• **Segments:** the chips for the page's rows are read from `genie_cdp` through the Segments' own class. The Segment filter asks `genie_cdp` for the Segment's Member IDs and passes them as one `uuid[]` (`= any(?)`), up to 50,000; above that the page says so and links to the Segment. <br>• **Warehouse-only columns** (D8) are read for the page's rows from `cdp_member_profile`. <br>• Pages are read by a deferred join, as 12d. <br>• **A Deleted Member** is gone at once: the list reads `members` (slice 14). <br>• **Scaling:** a read replica takes this list and All Transactions; if the Customer API becomes its own app, the list becomes its endpoint. <br>• An ADR: the staff list runs in the Customer API, and the Lifecycle Stage has a second, tested implementation. |
| D6 | What is live, what is as of | **On All Members,** every default column is live: name, phone, email, consent, tier, points, Last Visit, Visits, Total Spent and the Lifecycle Stage, so a row never reads "last visit today, Lapsing". Members who joined today are listed. **As of the last refresh:** the Segment chips and filter, and the warehouse-only columns (D8); the page says "Segments as of …". **On the profile,** everything the CDP owns is live; the Usual Gap and Rhythm too, from `member_rhythms`. **The Lifecycle page and Segments** stay as of the refresh: a Member who visited this morning is Active on All Members and may still be in a Lapsing Segment until tonight. |
| D7 | The KPI cards | **Total Members, Active, Lapsing, Contactable**, as the midfi, live (D6). Each is a filter on the table: a click sets it, a second click clears it. *Contactable* is consent to a channel the CDP sends on: SMS, and push for a Tenant with the mobile app. The per-channel counts move to the Consent column's filter. The midfi's *"about N across all members"* line is dropped: here the table is the whole base. |
| D8 | The columns | **On by default, as the midfi:** Member ID, Phone, Name, Email, Lifecycle Stage, Last Visit, Visits, Total Spent, Tier, Joined Through, Joined Outlet, Joined, Consent (the channel badges, not Yes/No), and **Segments** (the user, 2026-11-03: the Segments each Member is in now, as chips). **In *Edit Columns*:** Birthday, Gender, Average Spend, Points, Usual Gap, Rhythm, Favourite Outlet, Main Channel, Main Order Type, First Visit, Profile Complete, App (has an active push device). <br>• **Filters:** *contains* for Member ID; Name, Email and Phone through `Member::scopeSearch` (D5; Phone by its digits in any format); tick-lists for Lifecycle Stage, Tier, Rhythm, Joined Through, Joined Outlet, Consent and **Segments** (in any of the ticked Segments); from–to for Joined, First Visit and Last Visit; min–max for Visits, Total Spent, Average Spend and Points (Average Spend is Total Spent over Visits). <br>• **Sort** on every column but Segments, Favourite Outlet, Main Channel and Main Order Type, which come from `genie_cdp` or the warehouse for the page's rows (D5); they filter only where noted. <br>• Favourite Outlet, Main Channel and Main Order Type do not filter: they are not in the Customer API (D5). <br>• Outlets show as IDs now and names later, through the one lookup slice 12d's D13 made. <br>• The midfi's words become the glossary's: *Lifecycle Stage* (not Status), *Usual Gap* (not Visit Cadence), *Joined Through* and *Joined Outlet* (not Acquisition Source and Outlet). |
| D9 | The table component | **`LedgerTable` and `LedgerColumnPicker` from `@genie/ui`**, as All Transactions; filters, sort and page in the URL and run in the database; the column choice kept per browser. The search box goes: the column filters replace it, as in the midfi. |
| D10 | Staff who see counts only | **As today:** the four cards, without the table (slice 4, D1). |
| D11 | The profile's top | The heading is the name or phone; under it the tier, the Lifecycle Stage and how they joined. **KPI cards:** Visits (*last visit N days ago*), Total Spent (*average order*), Points Balance (*earning ×N at tier*), Lifecycle Stage (*N days quiet · N× their Usual Gap*). |
| D12 | The profile's facts | The Profile panel grouped as the midfi: **Identity** (Member ID, phone, name, email, birthday, gender, notes), **Engagement** (Lifecycle Stage, tier, points, Visits, spend, average spend, last visit, Usual Gap, Rhythm), **Preferences** (favourite outlet and its share, main channel, main order type, usual Day Part), **Joined** (when, through, at which outlet). Consent stays its own panel. |
| D13 | What they order | **Top Items** (the five items in most of their orders, with the share of orders) and **Category Mix** (items bought by category), live from `pos_order_lines`, item and category IDs until names exist (12d's D1). When none of their orders kept lines, the panels say so. |
| D14 | Their orders | **Every order, paged, newest first,** in place of the latest 20 Visits: Order No, Date, Outlet, Channel, Order type, Paid, Points Earned, Running Total and Points Expire, with *Voided* and *Refunded* marked. Ten a page, on `LedgerTable`. The running total is over Visits, oldest first, so it sums to Total Spent. |
| D15 | Their points | The Points panel gains the midfi's **reconciliation** above the entries: earned on orders, bonuses and adjustments, spent (Rewards and points-to-cash), expired, taken back by refunds, equals the balance. **Rewards Redeemed** is a table: the Reward, when, points spent. |

## Pieces

| Piece | What |
|---|---|
| Rhythms (D5) | Migration adding the total spent and the first day visited to `member_rhythms`; `Rhythms::follow` and `rebuild` keep it (voids and refunds included); the Lifecycle Stage in PHP with its parity test against dbt's macro; the indexes the list sorts on. |
| All Members | `MemberList` in `App\Customer\Members`: the filtered, sorted, paged list and the card counts, on the Customer API's connection; the Segment chips and the Segment's Member IDs through the Segments' class; the page's warehouse-only columns; `Members/Index.vue` on `LedgerTable`; the CSV export with its log (D2). |
| Profile | `MemberRecord`: the KPIs, grouped facts, Top Items, Category Mix, orders, reconciliation, Rewards Redeemed (and D3's panels); `Members/Show.vue`. |
| Docs | `CONTEXT.md` (any new term); the ADR (D5, option C); `01-product.md` M4; `what-done-looks-like.md`; `04-slices.md`; `00-status.md`; `handoff.md`. |

## Progress

*The parts in build order. Each is ticked with its commit when built.*

- [x] 0. Design approved 2026-11-04 (D1–D3 answered 2026-11-03, D1 changed to option C; D4–D15 as proposed)
- [x] 1. Rhythms: the total spent, the first day visited and the Lifecycle Stage in PHP (D5): a716446; net of refunds 1f54146
- [x] 2. All Members: cards, columns, filters, sort, *Edit Columns*, export (D7–D10): 3c51e98, with 9b1b921 (a wide table no longer widens the page)
- [x] 3. The profile, first part: the top, the grouped facts, every order (D11, D12, D14): a6cf19d, with f9637ad (the Lifecycle Stage counts calendar days)
- [x] 4. The profile, second part: Top Items, Category Mix, the points reconciliation, Rewards Redeemed (D13, D15), and D3's panels (Wallet, Messages): c4ebe95
- [x] 5. Docs, the 500,000-Member timings and the headless browser walk as Hungry House: ADR-040; ad880bf (the cards at scale), cfdcc1e (a Panel's actions wrap on a phone)

## Verification

- Pest: the total spent after an order, a void and a refund, and after `rhythms:rebuild`; the Lifecycle Stage's parity with dbt's macro at each boundary (2×, 3×, 4×, 180 days, the gap held between 7 and 45, no gap); a Deleted Member leaves All Members at once; a Member who joined today is listed; each filter and sort, the Segments filter and a Segment past 50,000, paging and the card counts; the architecture test that `MemberList` reads `genie_cdp` only through the Segments' class; counts only without `members.view_personal`; the export's rows, columns and permission; the profile's sections, a Member with no orders, orders without lines, a voided and a refunded order in the running total; another Tenant's Member is a 404.
- A scratch Tenant of 500,000 Members: each All Members page and its card counts under half a second, as slice 12d checked.
- Headless browser as Hungry House (tenant 3): filter, sort, columns, export, a card as a filter, to a profile and back with the view kept.

## Result (2026-11-04)

- **Pest:** 822 pass and 2 skipped (the paused translation check, and a check that runs only under `--parallel`). Pint, the CDP's `lint:check`, `types:check` and build, and `@genie/ui`'s lint and tests are clean.
- **500,000 Members** on Tenant 9000, "Benchmark 500k", seeded by `MemberBenchmarkSeeder` (deleted since, 2026-11-04; the seeder makes it again). Local Postgres, warm, median of 3, each page with its count and tick-lists:

  | | |
  |---|---|
  | The cards | 0.9 s at first; 0.22–0.28 s once the contactable count read the granted-consent index once (ad880bf) |
  | Newest joined, page 1; the last page | 136 ms; 137 ms |
  | Sorted by Total Spent, Last Visit, Lifecycle Stage, Name, Points | 199, 198, 222, 148, 196 ms |
  | Filtered: At risk; SMS consent; Gold by Visits; Total Spent RM100–RM500 | 228, 158, 200, 189 ms |
  | Search: name "lim" (45,455); phone "6010001" | 136 ms; 121 ms |
  | 100 a page, Joined ascending | 144 ms |

- **Browser, headless, as Hungry House's owner:**
  - The Active card as a filter (56 of 57).
  - Sorting by Total Spent from its header.
  - *Edit Columns* adding Points, kept on the way back.
  - The export: the view's filters, sort and columns, 56 rows.
  - A profile: its KPIs, with no sideways scroll.
  - *Back to All Members* to the same view.
  - All Transactions' Gross Sales card.
  - No console errors.
  - **Fixed on the way:** at 390 px, All Members' header cut its title to the info tip and scrolled the page 23 px sideways. A Panel's actions now drop below the title when they don't fit (cfdcc1e). No header changes at 1440 px in the CDP or the Dashboard.
  - **Seen, not this slice's:** at 390 px, `/lifecycle/recency` scrolls 133 px sideways, and every Dashboard page 163 px. Both did so before.

## Not in this slice

- Addresses, City, State and payment methods: no producer sends them.
- An *Inactive* stage: the CDP has none, and a deleted Member is hidden.
- Item, category and outlet names (12d's D1).
- A first app sign-in date for *App Account*: the CDP keeps no sign-in record.
- The midfi's Lifecycle drill-down pages (Total Members, New Members, Active Members, Active Rate, Acquisition Funnel and Acquisition Channel), which are under Lifecycle, not Members.
- MS and ZH strings (translations paused).
