# Dashboard

Authenticated web app for a Tenant's Staff to monitor sales, margin and outlets. Ask Beely Chat goes to the AI Engine. Terms the whole suite shares (Tenant, Outlet, Staff, Plan, Entitlement, Role) are in the [root glossary](../../CONTEXT.md).

## Language

**AppLayout**:
The persistent authenticated shell wrapping app pages — sidebar, sticky topbar, and page content.
_Avoid_: AppShell (page wrapper), AppSidebarLayout

**Rail**:
The left navigation listing the dashboard's pages in order: My Dashboard, Sales, Operations (Performance, Fulfilment), Outlets (Growth, All Outlets), Menu (Margin, Popularity, All Items), Loyalty (Members, Rewards), then Ask Beely. Without the `cdp` Entitlement, Loyalty opens its unlock page and shows no pages under it.
_Avoid_: Sidebar groups, nav sections

**My Dashboard**:
The landing page at `/`: the Live Updates band, the Tenant's KPI cards, Outlet Ranking and Commercial Breakdown.
_Avoid_: Overview, Cockpit, Executive Cockpit, Home

**Domain Page**:
A Rail page answering one question about one area: Sales, Operations (Performance and Fulfilment), Outlets, Menu or Loyalty (Members and Rewards).
_Avoid_: Exec page, executive page, cockpit page, Customers (now Loyalty's Members), Performance (now Outlets), Marketing (no such page)

**Tab**:
A named subdivision of a page or a table, selectable in a tab strip, such as Outlet Details' Sales and Operations or a breakdown's Outlets and Joined Through.
_Avoid_: Section, view (without qualifier)

**KPI Card**:
One measure for the Selected Period, with its change against the Comparison Period and its trend. On Members and Loyalty a KPI Card is also a toggle that picks the trend below it.
_Avoid_: Tile, stat, metric card

**Panel**:
A titled card on a dashboard page holding one table, chart, or breakdown.
_Avoid_: Widget, tile, live panel

**Preview**:
An outlet's or an item's summary opened from a row over the page it sits on, sliding in from the right, under that page's filters; the URL names it (`?preview=outlet:<id>`, `?preview=item:<code>`), and Open Full Page leads to its detail page.
_Avoid_: Panel, tool panel, detail panel, drawer (the slide-in is its look, not its name)

**Missing Mart**:
A panel or KPI whose analytics mart does not exist yet, shown as a labelled empty state.
_Avoid_: Placeholder, stub, coming soon

**Page Filters**:
The filter row at the top of each page. Each page offers only the controls that apply to it, so Members and Loyalty have no Channels or Order Types filter.
_Avoid_: DashboardFilterBar, CockpitFilterBar, topbar filters

**Selected Period**:
The inclusive business-date window the staff user is viewing on a dashboard page.
_Avoid_: Date range (without qualifier), reporting window

**Comparison Period**:
The second business-date window used for deltas and trend context against the selected period.
_Avoid_: Previous period (when a custom compare window is chosen), baseline range

**Period Grain**:
The label describing how the selected period is grouped in the UI; a monthly grain unlocks month-grain metrics and monthly marts.
_Avoid_: Period type, time bucket

**Sync**:
Refreshing a Tenant's figures from its sources: the topbar's Sync button, or the nightly run. A Sync updates the Open Days; the nightly batch build then closes the days that ended.
_Avoid_: Import, refresh (without qualifier)

**Closed Day** / **Open Day**:
A Closed Day is a business date the nightly batch build has finalised into history (the batch layer). An Open Day is one after the Watermark, still changing with refunds, voids and unvoids, read live from the latest Sync (the speed layer). Today is always an Open Day; yesterday stays one until the nightly build. Sales, Operations, Menu and Outlets figures cover both, to the last Sync; Members, Loyalty and Inventory figures cover Closed Days only. Their charts dot the segment into today, which is still trading.
_Avoid_: Historical vs live data, partial day

**Watermark**:
The last Closed Day of a Tenant, as in "to 21 Oct" on figures that cover Closed Days only. It advances only when a nightly build succeeds.
_Avoid_: Cutoff, as-of date (without qualifier)

**Warehouse**:
A database the data pipeline loads Tenants' sources into and builds their marts in, known by name (`pool_1`, `silo_mk`). A pool holds several Tenants, a silo one. The Dashboard reads each name through a connection of its own (`WAREHOUSE_<NAME>_*`).
_Avoid_: analytics database, ADB

**Placement**:
Which Warehouse a Tenant's data lives in, as the data pipeline publishes it from the Tenant's file. Every query of a Tenant's figures goes to its Placement's Warehouse and no other; a Tenant with no Placement fails loudly rather than reading any Warehouse.
_Avoid_: Tenant database, shard

**Outlet Details**:
The record page of one Outlet, titled with its name, with Sales and Operations Tabs. It opens on the Tab for the page the reader came from.
_Avoid_: Outlet page, outlet drill-down

**Same-Store Growth**:
The change in net sales across mature Outlets (open at least 12 months) that sold in both the Selected Period and the Comparison Period. There is none when no Outlet qualifies: growth on a zero base is undefined.
_Avoid_: Like-for-like, SSSG (in the UI), comparable growth

**Mix**:
Net sales shared out across one dimension (channel, order type, daypart or payment method), with each value's share and its change.
_Avoid_: Split, distribution, Sales Mix (as one card)

**Fulfilment**:
The Operations page about getting orders right: Order Fulfilment Rate, Cancellation Rate and Refund Rate, each a count of orders over all orders.
_Avoid_: Order accuracy, completion

**Display Alias**:
A Tenant-scoped label that overrides how a source entity name is shown in the Dashboard, without changing the source or analytics canonical name. Shared by everyone in the Tenant. Applies to outlet names, not Region.
_Avoid_: Re-label, rename, canonical name, mapping, user preference, override_region

**Region**:
The POS commercial area an Outlet belongs to (e.g. Central, South, East Coast). Same concept for every Tenant. Used by the outlet performance table and outlet filter grouping.
_Avoid_: override_region, Malaysian state / federal territory (map geography)

**Ask Beely**:
The Tenant-scoped Chat page at `/ask` where the staff user sends a Question and sees an Answer from the AI Engine.
_Avoid_: Chatbot, copilot, Ask view (without qualifier)

**Chat**:
One Ask Beely session for a Tenant: the sequence of Questions and Answers the staff user sees.
_Avoid_: Conversation (when you mean this product surface), thread (without qualifier)

**AI Engine**:
The external conversational service that interprets a Question and produces an Answer. Laravel calls it for Ask Beely. It is not in this repo.
_Avoid_: aibackend, Genie AI (when you mean this service), chatbot backend

**Question**:
One staff user's turn in natural language on Ask Beely, scoped by the Tenant and Selected Period that Laravel sends with the turn.
_Avoid_: Prompt, query (when you mean the staff user's words), intent (when you mean the full Question)

**Answer**:
The text the AI Engine returns for one Question, ready for Ask Beely to display. While a reply is still pending, Ask Beely may show partial Answer text as it arrives.
_Avoid_: Response, completion, Insight (a separate product)

**Card**:
One KPI Card or Panel as the AI Engine reads it, at `/api/ai/v1/cards/{id}`: its id is `{area}.{card}` (e.g. `sales.net-sales`) and stays once published, and its figures are the ones the Dashboard draws, from the same query services (ADR-042; `docs/ai-engine/data-openapi.json`).
_Avoid_: Widget, mart tool, Page Snapshot

**Data Grant**:
A random token Laravel issues for one Question or Daily Brief and sends the AI Engine as `data_grant`, which the AI Engine sends back as its bearer on `/api/ai/v1`. It names one Tenant and the asker's Entitlements, so the AI Engine never chooses whose data it reads. Stored only as its hash; revoked when the call ends, and expired a minute after the call's own timeout.
_Avoid_: API key, the `/ask` JWT

**Mask Token**:
How an outlet or product reaches the AI Engine in place of its name: `{kind}_` and the first 12 hex of an HMAC-SHA256 over `{tenant}|{kind}|{id}`, so it is stable for the entity, says nothing about it and belongs to one Tenant. `/api/ai/v1/masking/map`, the one AI route with real names, gives the AI Engine each token's name (and an outlet's postcode and coordinate) to unmask an Answer.
_Avoid_: Pseudonym, anonymized id, hash id

**Serve Time**:
HH total wait until food is ready: Order Queue Time + Prep Time (`submitted_at` → `ready_at`). Average Order Serve Time uses this span.
_Avoid_: `ready_at` → `completed_at`, handover stamp, mart_service_time

**Prep Time**:
HH kitchen start to food ready (`kitchen_at` → `ready_at`). Not Serve Time.
_Avoid_: Order accepted → food ready (Serve Time)

**Order Queue Time**:
HH accepted to kitchen start (`submitted_at` → `kitchen_at`).
_Avoid_: Serve Time

### Members and Loyalty

**Active Members**:
Members with an order in the 90 days to the end of the period.
_Avoid_: Current members, engaged members

**New Members**:
Members enrolled in the Selected Period.
_Avoid_: Sign-ups, acquisitions

**Lapsed Members**:
Members with no order in 45 days, the CDP's rule.
_Avoid_: Churned, inactive (without the threshold)

**Repeat Visit Rate**:
Of the Members who visited in the period, the share who visited on two or more days.
_Avoid_: Retention rate, return rate

**Lifecycle Funnel**:
Members from enrolment to loyal, as of the end of the period, in four stages: Enrolled; Active (an order in 90 days); Repeat buyer (two or more visit days in those 90); Loyal (four or more). The biggest loss between stages is named.
_Avoid_: Member journey, conversion funnel

**Points Outstanding**:
Loyalty points Members hold and have not yet spent, the CDP's name for them.
_Avoid_: Points owed, points liability, unredeemed points

**Redemption Rate**:
Points redeemed over points earned in the period.
_Avoid_: Burn rate

### Customer Data Platform

The CDP's terms (Member, Consent, Segment, Campaign, Voucher, POS and the rest) live in [`apps/cdp/CONTEXT.md`](../cdp/CONTEXT.md).
