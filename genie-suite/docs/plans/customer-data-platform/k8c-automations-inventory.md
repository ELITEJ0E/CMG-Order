# K8c: All Automations and the Automation page, prototype inventory

From CDP Prototype v1.1 `auto-campaigns.html` (All Automations), `auto.html` and `campaign-page.js` (`pageAuto`,
`pageAutoNew`: the Campaign page's Active Auto state), with `campaigns-data.js` (AUTOS, TRIGGERS, `autoRoi`). Built in
slice K8c of [campaigns-v1.1.md](./campaigns-v1.1.md). Where the prototype and `packages/ui` disagree, `packages/ui`
wins.

## All Automations (`/automations` ↔ `auto-campaigns.html`)

| Prototype | Ours |
|---|---|
| Title "All Automations"; the scope line as the table card's caption: "Always-on messages, sent to each member when something happens. Figures are for this month." | Same, with "as of {date}" (the last Closed Day) |
| Empty: "No automations yet", "Automatically message each member when they trigger an event.", Add Automation | Same (EmptyCard) |
| Tabs All, On, Off (on Status) | ListTabs All / On / Off, with counts |
| Search over name, trigger, timing, voucher, channels | Same |
| Columns: Automation (cyan `auto` id tile + name), Status (On/Off chip), Trigger, Timing, Voucher (off by default, app only), Channels (off by default), Sent This Month, Response Rate, Attributable Sales, Total Cost, Overall ROI, On or Off switch | Same; Voucher and Channels offered in Edit Columns (Voucher for every Tenant, as on All Campaigns); the switch column shows to those who run Campaigns and is not in Edit Columns |
| Filters in the column headers (list kind) | Status, Trigger, Timing, Voucher, Channels; `?trigger=` presets the Trigger filter (the Automation page's Trigger link) |
| Default sort Status, On first | Same, then by name |
| Column header tips | Not shown: the list kit has no header tips (as All Campaigns) |
| A row opens the Automation's slide-in, Open Full Page in it | Same (`records.ts` kind `automation`) |
| Off: "Turn off {name}?" — "No new messages will be sent and queued messages will be cancelled." + " Members who already received a voucher keep it until it expires." (with a voucher) — Keep On / Turn Off (danger) | Same (ConfirmAction) |
| Toast "{name} is off. Queued messages were cancelled." with Undo | Same; Undo turns it on |
| On, no question; toast "{name} turned on. Eligible members will receive it on their next trigger." with Undo | Same; Undo turns it off (no question: it was just on) |
| Add Automation in the table card's header, hidden once every trigger has one | Same (`can.add`) |
| Not Set Up card under the table: title, count chip, table Trigger / What Starts It / Set Up (secondary, small) to `campaign-builder.html?auto=new&trigger=k`; gone when every trigger has one | Same, to `/automations/build?trigger=k`, in the prototype's trigger order |

Figures are this month: the last Closed Day's month, from its 1st to that day.

- Sent This Month: messages sent or delivered that month (the deliveries mart), on any channel.
- Response Rate: of the Members first messaged that month, those who ordered after (HITL 98).
- Attributable Sales, Total Cost and Overall ROI: the results of the runs sent that month. ROI is
  `CampaignResult::roi`, the Campaign list's (K9 changes the formula for both).

The Automation page counts its month the same way, so its cards agree with each other and with the list row: the
trend and By Broadcast Channel take the orders and messages of the runs sent that month (each order on its own day),
as Cost and Return, By Trigger Month and Campaign Performance do. An October run's order on 2 November is October's.

## The Automation page (`/automations/{id}` ↔ `auto.html`)

### Header

- Back to All Automations; the cyan `auto` id tile, the name, an "Automation" chip and the On/Off status chip.
- Actions: Edit (to the builder, `/automations/{id}/build`) and Turn Off or Turn On, both neutral. Turn Off asks the list's question; Turn On does not.
- Links: Trigger (to All Automations filtered by it), Voucher (to the Voucher, with the Mobile App), and Runs: "{day} onwards", "No end date, N weeks so far", or before its first send "Not sent yet" from the day it was turned on.

### Tabs

Overview, Breakdown (once it has figures) and Set-up.

| Prototype | Ours |
|---|---|
| Before its first send (`pageAutoNew`): Overview is one card, "Results", "Results update once it has sent." | Same |
| Overview: the trend (Attributable Sales Over Time; this month's days) | FigureTrendCard "Automation Trend": Attributable Sales, Members Messaged, Response Rate, Overall ROI, by day this month (Campaign page's `trendFigures`) |
| Response Rate This Month, "Opted-in members tracked within 14 days of a campaign message": the rate as lead, then Sent, Ordered After, Used the Voucher (with one) | Same (MessageFunnel) |
| Cost and Return, "includes organic orders within 14 days": Messaging, Discount Given (with a voucher), Total, Attributable Sales, ROI | Same (CostRows), this month |
| Breakdown: By Trigger Month (Month, Messaged, Ordered After, Response Rate, Attributable Sales, Total Cost), By Broadcast Channel (this month), Recent Sends ("The latest members it sent to") | By Trigger Month and By Broadcast Channel the same (ChannelBreakdown, shared with the Campaign page); Recent Sends lists its latest 10 runs: when, Members, Messages Sent, skipped Moments by why, status (HITL 99) |
| Set-up: the Flow (Trigger, Wait, Who, Offer, channels) and "Once per member" | Same, read-only (FlowBoxes, shared with the builder's Flow) |

### Rail: Automatic Schedule

- Line: none while on; "Paused. No messages will send while turned off." while off.
- When: the timing, short ("Right away", "3 days after", …).
- To: "about N a month", rounded to 10.
- Cost: "about RM x a month".

The prototype reckons To from the months' average sent and Cost from this month's messaging. Ours is the builder's
Reach and Cost for the plan as saved: a month of the trigger, for everyone with consent. The page and the builder then
say the same number (HITL 100).

## What turning off does (the prototype's words)

"No new messages will be sent and queued messages will be cancelled."

- Off at once: what falls due while it is off is never sent, as K8a had it.
- A run already taken but not yet delivered is not sent. It reads "Not sent: the automation was turned off." No Voucher is given.
- Its queued messages are cancelled on every channel: those held for Quiet Hours or for WhatsApp's daily limit. This covers runs from the last 7 days, longer than either holds a message.
- Vouchers already given are kept.
- Turned off and on again before a run goes out, that run is still not sent.
- Each switch is logged (`automation.pause`, `automation.resume`).
