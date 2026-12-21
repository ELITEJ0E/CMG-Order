# K9: Campaign Performance and its five figure pages, prototype inventory

From CDP Prototype v1.1 `campaign-performance.html`, its five figure pages (`members-messaged.html`,
`response-rate.html`, `attributable-sales.html`, `total-cost.html`, `overall-roi.html`, all `campaign-trends.js` on
`shell.js` `trendPage`), the period model CPERF and the KPI cards in `cards-campaigns.js`, the registry's tips in
`campaign-kpis.js`, and `campaigns-data.js` `totals()` (481–523) for the definitions. Built in slice K9 of
[campaigns-v1.1.md](./campaigns-v1.1.md). Where the prototype and `packages/ui` disagree, `packages/ui` wins. The
figure pages are on the CDP's measure kit (`components/measure`), as Voucher Performance's and Member Trends' are.

## Definitions (CPERF, `totals()`, HITL 93)

A period counts the **sends that went out in the dates**: each Campaign Broadcast (Follow Ups included) and each
Automation run, by its send day (`cdp_campaign_results.sent_on`), with everything credited to it so far. A
self-promote Campaign sends nothing, so it is not counted (the prototype skips `SELF` in `parts`).

| Figure | Prototype | Ours |
|---|---|---|
| Members Messaged | Each Campaign's Members in the dates, once however many of its sends reached them, summed over Campaigns, plus the Automations' | Each Campaign's or Automation's Members a message went out to, once, on the day it first did (`cdp_campaign_members.messaged_on`), summed over them |
| Response Rate | Ordered After ÷ Sent; announcements and profile completions left out | Ordered After ÷ Members Messaged (`CampaignFunnel::responseRate`); announcement Campaigns left out |
| Attributable Sales | Order value before voucher discount of the orders credited (ATTR) | The credited orders' items after promotions, **before the Voucher discount**, before service charge and tax, less refunds (`cdp_campaign_orders.sales`, changed in K9) |
| Total Cost | Messaging + voucher discounts + bonus points at cash value (+ a self-promote's Promotion Spend) | Messaging + Voucher discount + cash vouchers paid (ADR-041) + points given at the Points-to-cash rate; a self-promote Campaign's Promotion Spend on its own list row and page |
| Overall ROI | (sales − cost) ÷ cost | Same (`CampaignResult::roi`); null with no cost, or for a profile offer |
| Messaging ROI | (sales − messaging) ÷ messaging | Same |
| Voucher ROI | (sales − discount) ÷ discount | Same, the discount with cash vouchers paid |

Food Cost % no longer feeds any ROI; gross profit stays a figure of its own (the midfi Results panel) on sales after
the Voucher discount.

## Campaign Performance (`/campaigns/performance` ↔ `campaign-performance.html`)

- Title "Campaign Performance" (the shell lifts it into the top bar); the description line is not shown.
- Filter bar: the period pill (Last 28 Days by default in the prototype; ours the CDP's presets, 91 by default) and
  Previous Period; Add Campaign (primary) at the right, for staff who run Campaigns.
- Empty (no Campaigns at all): "No campaigns yet", "Send members a message with an offer, or promote one yourself.",
  Add Campaign.
- Dates with nothing sent: every card says "No campaigns sent in these dates." and the KPI figures read "—".

### Row 1: four KPI cards, each opening its figure page

| Card | Tip | Value |
|---|---|---|
| Overall ROI | What came back for each unit of total cost, after taking the cost off. Total cost is messaging, voucher discounts and bonus points. | RM 4.78 |
| Attributable Sales | Order value, before any voucher discount, of members who ordered within 14 days of a message. Some would have ordered anyway. | RM 284,047 |
| Members Messaged | Consented members messaged in the chosen dates, on any channel. Each campaign counts a member once, however many sends reached them. | 58,246 |
| Response Rate | Share of members sent the message who ordered within 14 days of it. Announcements and profile completions are left out. | 26.6% |

Each with its change against the period before ("vs prev 28 days"; a rate in points) when the period before had
sends and a figure other than nothing or zero, and a spark line: the card's figure as a running total to the end of
each point of the period, from the first point with a value above zero.

### Row 2

- **Cost and Sales** (scatter, `scatter.js`): "Active campaigns in these dates, total cost compared with sales"; one
  bubble per Campaign (chart line colour) or Automation (second series colour) with cost and sales above zero, Total
  Cost against Attributable Sales on log scales, a dashed line for the period's Overall ROI; key: Campaigns,
  Automations, "Average: RM 4.78 Overall ROI"; tooltip Total Cost, Attributable Sales, Overall ROI; a bubble opens its
  record. Ours: `ValueMap`, as Voucher Performance's Discount and Sales.
- **Top 5 Performers**: tabs Overall ROI / Attributable Sales (kept in the session); caption "Campaigns and
  automations in these dates, by Overall ROI"; a Campaigns vs Automations bar of Attributable Sales with its key
  (Campaigns 78.4% (RM 222,640) ›, linking to All Campaigns and All Automations); then No., Campaign (an Automation
  tagged "Automation"), the ranked figure and the other one; each row opens its record. Rows: sales above zero, and
  an ROI for the ROI tab. Ours: `DistTable` keyed and `RankTable`.

### Row 3 (40% / 60%)

- **Cost Breakdown**, the whole card a link to Total Cost: caption "Campaigns and automations in this period";
  Total Cost (tip "Messaging, voucher discounts, bonus points at their cash value, and any promotion spend.") with
  "17.3% of Attributable Sales"; a proportion bar in slate tones; rows with swatch, value to the sen and share:
  Discount Given (tip "What members took off their orders with the campaigns' vouchers."; left out without the
  Mobile App), Messaging (tip "What the channels billed for the campaigns' messages.", under it "WhatsApp RM 5,381.56,
  SMS RM 346.70, Automations RM 1,582.98"), Bonus Points Given when above zero. Ours: as drawn, the Campaigns'
  messaging by channel and the Automations' as one amount.
- **Messaging Channels**: "Campaign sends in these dates, each member on one channel"; table Channel, Messaged,
  Sent, Response Rate, Cost per Order (tip "Messaging cost for each member who ordered within 14 days. Voucher
  discounts are not included."; Push "Free"), Opt-outs (tip "Members who opted out within 7 days of a message.");
  rows WhatsApp, SMS, Push Notification, "—" for a channel unused. Ours: Campaign sends only, as the caption says;
  Messaged is the Members the channel reached first; Sent the messages that went out on it (sent or delivered);
  Opt-outs as the members mart has them, within 14 days, and the tip says 14 (HITL 101).

Not on the page: "Where Sales Came From" (defined in the prototype, not laid out).

## The five figure pages (`/campaigns/performance/{slug}` ↔ `{slug}.html`)

Each: "Back to Campaign Performance"; the period pills; "<Figure> Trend" with the figure, its change and
"vs prev N days", the line against the period before (dashed), Compare with ticks and "Compare campaigns" (up to
four Campaigns that have sent and Automations, by name, "Automation" or the dates they ran under it); then
"<Figure> Breakdown" with its tabs. A count or an amount breaks down as Name, figure, Share, Change (k1); a rate as
Name, its weight, This Period, Previous Period, Change (k2). Campaigns, Goals and Segments are open sets (six rows,
then Show All); Cost Types and Campaign Type keep their order.

| Page | Figure | Compare with (prototype) | Breakdown tabs | Kind |
|---|---|---|---|---|
| `members-messaged` | Members Messaged | Ordered After, Opt-outs, Reachable Members | Broadcast Channels, Campaigns, Campaign Type, Segments | k1 |
| `response-rate` | Response Rate | Average of All (the last 364 days' rate, flat), Members Messaged | Campaigns, Goals, Broadcast Channels, Campaign Type | k2, weight Sent |
| `attributable-sales` | Attributable Sales | Total Cost, Ordered After | Campaigns, Campaign Type, Goals, Broadcast Channels | k1 |
| `total-cost` | Total Cost (lower is better) | Attributable Sales, Members Messaged | Cost Types, Broadcast Channels, Campaigns, Campaign Type | k1 |
| `overall-roi` | Overall ROI | Total Cost, Response Rate, Messaging ROI, Voucher ROI | Campaigns, Campaign Type, Goals, Broadcast Channels | k2, weight Total Cost |

Ours: each page's Compare with also offers the other four figures (the brief: "each figure with Compare against
every other figure"), after the prototype's own lines; Reachable Members is left out (a flat line of today's count;
the warehouse keeps no history of it; HITL 102). Response Rate is Ordered After over the Members asked to order,
leaving out Announcements and profile completions. Without the Mobile App, Voucher ROI, Messaging ROI and Discount Given are left
out, as the prototype's NOAPP rule.

Breakdown parts:

- **Broadcast Channels**: by the channel that first reached each Member; money by the channel of the message each
  order is credited to, messaging by channel; orders credited by their Voucher alone (Direct Attribution) and points
  in a row "Offer Only", and the Automations' as one row "Automations", as the prototype's sample has it, so the rows
  add up to the figure.
- **Campaigns**: each Campaign and Automation, opening its page.
- **Campaign Type**: One-off (Send once), Scheduled (repeating), Automation.
- **Goals**: the goal picker's names; an Automation under the goal it serves (Win Back: Lapsed member; First-Timers:
  After first order), the rest "Other Automations".
- **Segments**: the Campaign's Segment (its last send's, as All Campaigns); an Automation under its trigger's name.
- **Cost Types**: Messaging, Discount Given, Bonus Points Given (fixed order).

A line's point is the point's own sends (a rate the point's own); a picked Campaign reads zero on a count or an
amount where it sent nothing, and a gap on a rate.

## Entry points

- The KPI cards and Cost Breakdown open the figure pages; Top 5's key opens All Campaigns and All Automations.
- All Campaigns and All Automations link to Campaign Performance (the prototype's sidebar does; K10 builds the
  sidebar), so the pages are reachable from pages already built.
