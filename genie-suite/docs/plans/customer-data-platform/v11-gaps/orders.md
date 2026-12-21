# v1.1 gaps: Orders (OR)

Prototype paths are relative to `reference/CDP Prototype v1.1/`; ours to `apps/cdp/resources/js/`.

What v1.1 changed in this area (`diff` against v1.0): `transaction.html` (white record header with a links strip, the `member-kpis.js` term registry for labels and tips, header sort on Other Orders, short dates) and `transactions.html` (caption in the card, chips in three columns, short dates). `contribution.html`, `habits.html`, the eight figure pages, `contrib.js`, `cards-contribution.js` and `txn.js` are byte-identical to v1.0. The kit under the figure pages (`shell.js` `trendPage`) changed only in ways that do not reach these pages (Campaign calendars, compare colours 5 to 8, the "own scale" key). No Orders page has a How to read button in v1.1.

## Order (`transaction.html` → `Pages/Transactions/Show.vue`, /transactions/{id})

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| OR-1 | Record header: v1.1 has the order's grey identity tile (receipt icon, `idTile('mem', null, 'txn')`) before the order number. Ours has no tile, and `RecordHead` has no grey member/order kind. | transaction.html:92; shell.js:654 (`txn` icon) | Show.vue:129-134; components/page/RecordHead.vue:17 (kinds seg, camp, auto, vch, tier) | UI only | S |
| OR-2 | The line under the title becomes the links strip (`entityLinks`): **Date** (its tip names the day part), **Outlet** (links to All Orders filtered to that outlet), **Channel** (links to All Orders filtered to that channel), **Member** (opens their slide-in) or **Customer: Guest order** (links to All Orders on the Guest tab). Ours is one comma-separated sentence, and only the Member ID is a link. Provisional's "Heading line" row describes v1.0's sentence; v1.1 replaced it. Keep the Member ID in place of the name (provisional). | transaction.html:81-93; shell.js:4089-4116 | Show.vue:135-139 | UI only (`/transactions?filter[outlet]=…`, `filter[channel]=…`, `filter[member]=walk_in` already work) | M |
| OR-3 | Order Details: v1.1 takes Outlet, Order Channel and Payment Status out of the card ("in the header" comment). Ours lists Outlet and Order Channel in the card and in the heading too. Provisional's "Order Details" row lists outlet and channel; v1.1 changed this. | transaction.html:108-116 | Show.vue:81-82 | UI only (once OR-2 lands) | S |
| OR-4 | Order Details: v1.1 gives Order Status, Service Type (our Order Type) and Day Part their registry tips, as dotted labels. Ours has no tips on any detail. | transaction.html:109,113,114; member-kpis.js:57-59 | Show.vue:164-168 (plain `<dt>`) | UI only (`TipLabel`) | S |
| OR-5 | Member card: v1.1 gives Tier ("Earns ×1.5 points per RM 1 spent."), Status (the stage's sentence plus "Last ordered N days ago, usually every N days"), Orders, Sales and Average Order Value their tips, and calls "Total Spent" **Sales** (the term used on the member page). Ours has no tips and says "Total Spent". | transaction.html:167-173; member-kpis.js:25-36 | Show.vue:344-376 | Existing data: the usual gap for Status's tip (`app/Customer/Moments/MemberRhythm.php`); `points.earnRate` is already on the props for Tier's tip | S |
| OR-6 | Other Orders: v1.1 rows open the order in the slide-in (`openRecord`), the whole row clickable. Ours links the order number only, with Inertia `Link` (a full page). | transaction.html:212,221-222 | Show.vue:398-399 | UI only (`RecordLink` or the list's row-open) | S |
| OR-7 | Other Orders: header sort, new in v1.1 (`data-sort="self"`). Each column sorts the whole list and goes back to page one. Ours has no sort, and the list is paged on the server. | transaction.html:181,233-240; tablefilter.js:787-794,815-827 | Show.vue:385-396; app/Customer/Orders/OrderRecord.php:232-244 (fixed `completed_at desc`) | Existing data (a sort param for `OrderRecord::others`) | M |
| OR-8 | Other Orders' columns: v1.1 has **Service Type** and **Points Earned** (registry labels). Ours shows Status in Service Type's place and heads the last column "Points". | transaction.html:182-183,217 | Show.vue:392,394,403 | UI only (`orderType` is on each row) | S |
| OR-9 | In the slide-in (`html.embed`), v1.1 hides the secondary columns so names stay on one line. Items loses Item Code, Category and Unit Price. Other Orders loses Outlet, Order Channel, Service Type and Points Earned. Ours shows all 9 item columns and 7 others columns in the 400px frame. | transaction.html:124-126,182-183,199 | Show.vue:176-209,385-408; css/components.css:6325+ (`html.cdp-embed` has no table rule) | UI only | S |

## All Orders (`transactions.html` → `Pages/Transactions/Index.vue`, /transactions)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| OR-10 | Date column: the CDP's short date, new in v1.1: "20 Oct", with no year in the data's own year ("20 Oct 2025" otherwise). Ours always shows the year ("7 Dec 2026"). The same goes for Points Expire. | transactions.html:24-26,44,63 | Index.vue:52,79,108; i18n/index.ts:54-58 (`formatDate`, `dateStyle: 'medium'`) | UI only | S |
| OR-11 | Order Channel cells are a quiet tag chip (`tagChip`), new in v1.1. Ours is plain text. | transactions.html:49; shell.js:4051-4054 | Index.vue:83 | UI only (`.tchip`) | S |
| OR-12 | Tier cells are the tier pill (`tierChip`, coloured per tier), new in v1.1. Ours is plain text, and the app has no tier chip. | transactions.html:55; shell.js:4062-4066 | Index.vue:96 | UI only (new tier chip) | S |
| OR-13 | **Customer** column (off by default; Member in a brand chip, Guest in a grey chip; filter by Member or Guest). Ours has no such column: Member ID's menu filters Member/Guest. v1.1 made its cells chips. | transactions.html:54 | none (Index.vue:87-95 is Member ID) | UI only (`memberId === null`) | S |
| OR-14 | **Payment** column (off by default, filter by method). Ours has none. Provisional's Edit Columns row explains only City, State and Outlet Type. | transactions.html:51 | none | Existing data (`PosOrderPayment.method`; `OrderLedger::row` does not read it) | S |

## Member Contribution (`contribution.html` → `Pages/Orders/Contribution.vue`, /orders/contribution)

No gaps. The file is unchanged since v1.0, and the build matches it apart from the calls recorded in HITL 57 (no Delivery Apps row, money to the sen, no subtitle, KPI names cut with an ellipsis).

## Member Share of Sales, Member Sales, Guest Sales, Member AOV (`member-share` / `member-sales` / `guest-sales` / `member-aov.html` → `Pages/Orders/ContributionMeasure.vue`, /orders/contribution/<same>)

No gaps of their own. Each matches: the trend headline, Compare with (Guest AOV; Guest Sales, All Sales, Member Orders, Member AOV; Member Sales, All Sales), and the Breakdown tabs (Order Channels, Outlets, Order Types, plus Tiers on Member Sales and Member AOV) with the prototype's columns. v1.1 lifts the four-line cap on Compare with (deck item 10). None of these pages offers more than four figures, and ours already lets all four be ticked (`COMPARE_COLORS` has 4). For the third unit's key, see OR-15.

## Ordering Habits (`habits.html` → `Pages/Orders/Habits.vue`, /orders/habits)

No gaps. The file is unchanged since v1.0. Differences against the prototype are all recorded in HITL 58: hours from the first to the last order, the CDP's day-part names, items shown by code until names exist, and Discount Reliance with the distribution table's "Share" and no "No." column.

## Member Orders, Orders per Member, Median Visit Cadence, Repeat Rate (`member-orders` / `orders-per-member` / `visit-cadence` / `repeat-rate.html` → `ContributionMeasure.vue` (member-orders), `HabitsMeasure.vue`, /orders/habits/<same>)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| OR-15 | Trend key: a ticked line in a unit other than the right axis's says **(own scale)** in the key, new in v1.1. Ours gives the third unit its own scale but names it bare in the key. On Member Sales, tick Member Orders and Member AOV to see it. | shell.js:5040-5044 (`m.own`, the key's "(own scale)") | components/charts/TrendChart.vue:264-267 (`keyLabel`: right only) | UI only | S |
| OR-16 | Median Visit Cadence's axis labels carry the unit ("0d", "5d", "10d"). Ours shows bare numbers ("0", "10", "20"). This was already the case against v1.0. | visit-cadence.html:16 (`fmtY`) | Pages/Orders/HabitsMeasure.vue:45 (`days.axis: formatNumber`) | UI only | S |

## Reopened

- **provisional.md, Order (step 4b), "Heading line":** v1.0's sentence (date, outlet, channel, member) is now v1.1's labelled links strip, with outlet, channel and guest each linking to a filtered All Orders (OR-2). The Member ID in place of the name still holds.
- **provisional.md, Order (step 4b), "Order Details":** v1.1 drops outlet and channel from the card because the header carries them (OR-3).
- **provisional.md, Order (step 4b), "Opening an order from a list: its own page; the record slide-in is step 4g":** this is out of date. The slide-in is built (`records.ts` `order` kind, `RecordLink` in All Orders), but Other Orders on the order page still opens full pages (OR-6).

## Shared pieces

- **Short date with no year in the current year** (OR-10): v1.1 applies it on the order page, All Orders and the member page ("every date on this page", transaction.html:24-27). Ours goes through `formatDate` in `i18n/index.ts:54`, so the fix is one helper (a `formatShortDate`, or a change to `formatDate`) used across the CDP. The other areas' auditors will see the same gap.
- **The member and order term registry** (`member-kpis.js`, new in v1.1): one label and one tip per term, shared by `member.html`, `members.html` and `transaction.html`. OR-4, OR-5 and OR-8 are its order-page half. On our side the tips are typed inline per page (`Members/Show.vue` `TipLabel`s, `Show.vue` `KpiCard` tooltips), so a shared terms module (e.g. `resources/js/memberTerms.ts`) would serve both pages.
- **Tier pill and tag chip** (`shell.js` `tierChip`, `tagChip`): OR-11 and OR-12 here, and All Members' Tier column on the members side. Ours has `.tchip` but no tier pill.
- **Grey record tile for kinds with no colour** (member, order): OR-1 here; the member page uses it too. `RecordHead`'s `kind` needs a grey variant that takes an icon (`id-tile--mem`).
- **Slide-in title bar icon tile** (slidein.js:275-289, new in v1.1): the slide-in's header shows the record's tile before its name. Ours (`components/shell/RecordSlideIn.vue`) shows the name only. This affects orders, members, segments and vouchers alike.
- **Top bar trail** (shell.js:3027-3066): a record page's top bar reads "All Orders / [tile] Order", then shows the order number once the header scrolls away. Ours (`components/shell/CdpTopbar.vue`) shows a Back button and the title "Order". This is shell-wide, so it is left to the shell/global auditor.
- **"(own scale)" key** (OR-15): this lives in `TrendChart.vue`, so it also reaches every other figure page with three units.

## Notes

- `Show.vue` props already carry everything for OR-1 to OR-4, OR-6, OR-8 and OR-9. `order.dayPart` gives the Date link's tip; `order.outlet`, `order.channel` and `order.memberId` give the links. All Orders' filter URLs are `filter[outlet]=<id>`, `filter[channel]=<code>` and `filter[member]=walk_in` (`transactions.ts` `ORDER_FILTERS`, read in `Index.vue:123`).
- `RecordHead.vue` already draws `.rec-links` from a `links` slot, each item carrying `data-label`, and the slide-in stacks them (components.css:6386-6410). OR-2 needs a fifth, grey `kind` and the four link items.
- OR-7: `OrderRecord::others()` (OrderRecord.php:232) orders by `completed_at desc, id desc` and pages 10 at a time (`OTHERS_PER_PAGE`). A sort would take an `others_sort` query param beside `others` (TransactionsController.php:50) and reuse `OrderQuery`'s sortable columns.
- OR-5 tip text, from member-kpis.js:36: Status is `<stage sentence>. Last ordered N days ago, usually every N days.` (or "too few orders for a rhythm of their own yet"). Inactive is "No order for 24 months. The account still exists." `OrderRecordMember` has `lastOrderAt` but no usual gap.
- OR-14: payments are loaded only on the record (`OrderRecord.php:38`). The list would need the first payment's method per order, or a one-of filter over `pos_order_payments`.
- Not reported, because already decided: item and outlet codes in place of names (`OrderNames`, D13, HITL 58); the payment-status chip (provisional: order status instead); Items and Payment Breakdown's own shape and the Voucher card (provisional); the Updated pill and Search (provisional); "3.7" in place of "3.70" orders per member (formatting only).
