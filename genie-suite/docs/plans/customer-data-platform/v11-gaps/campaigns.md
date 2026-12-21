# v1.1 gap audit: Campaigns, Automations, Messaging Setup (CP)

*2026-12-07. CDP Prototype v1.1 against `apps/cdp` on `feature/cdp-v1.1-gaps`, per [BRIEF.md](./BRIEF.md). These pages were built to v1.1 in K1–K10 ([campaigns-v1.1.md](../campaigns-v1.1.md)), so the rows below are what those slices missed or left out without a recorded call. Calls already recorded (the K-slices' "Calls made", HITL 3, 93–103) are not listed. Each deck claim (`deck.txt` slides 02–05, 08–09) was checked against the app: those not listed below hold.*

*Paths: prototype under `reference/CDP Prototype v1.1/` (`cp.js` = `campaign-page.js`); ours under `apps/cdp/resources/js/` unless named.*

## Campaign Performance (`campaign-performance.html` → `Pages/Campaigns/Performance.vue`, /campaigns/performance)

No gaps found. Every card the prototype lays out is built: the four KPI cards with tips, change and sparkline (`cards-campaigns.js` 198–236 ↔ Performance.vue CARDS); Cost and Sales on log scales with the dashed Overall ROI line and the Campaigns / Automations key (proto 41–73 ↔ ValueMap); Top 5 with the ROI / Sales tabs kept in the session, the Campaigns vs Automations bar with linked key, and the Automation tag (proto 77–117 ↔ DistTable + RankTable); Cost Breakdown as one link to Total Cost with the Total Cost hero, "% of Attributable Sales", slate bar, Discount Given / Messaging (split by channel and Automations) / Bonus Points rows (proto 158–186 ↔ `CostBreakdown.vue`); Messaging Channels with its three tips, "Free" push and "—" rows (proto 190–207 ↔ `MessagingChannels.vue`). The deck's claims (unique Members Messaged, ROI after discount cost, scatter, Cost Breakdown) hold. "Where Sales Came From" (proto 122–150) is defined but not laid out in the prototype.

## KPI drill pages (`members-messaged.html`, `response-rate.html`, `attributable-sales.html`, `total-cost.html`, `overall-roi.html` → `Pages/Campaigns/Measure.vue`, /campaigns/performance/{slug})

No gaps found. Back link, the figure with change, the previous-period line, Compare with (the prototype's own lines first, every other figure after them; another unit on the right axis or a scale of its own, `Measure.vue` 162–190), Compare campaigns up to four (`ComparePicker`), and each page's breakdown tabs in the prototype's order (`campaign-trends.js` 172–176 ↔ Measure.vue 107–119) are all built. Reachable Members is left out (HITL 102).

## All Campaigns (`campaigns.html` → `Pages/Campaigns/Index.vue`, /campaigns)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-1 | Opened with `?view=roi` or `?view=rate` (Campaign Performance's Top 5 key), the toolbar names the view, "View: Overall ROI", with an × that clears it back to the plain list's columns and sort. Ours applies the view silently and has no way back but editing columns. | `campaigns.html` 109–110 (views); `tablefilter.js` 425–447, 526, 556 | `Index.vue` 194–203 (VIEWS), 301 (`ListBar`, no view chip) | UI only | S |
| CP-2 | Voucher and Channels (Edit Columns) have header filters in the prototype (`kind:'list'`); ours sort only. | `campaigns.html` 50–51 | `Index.vue` 151–160 | UI only | S |
| CP-3 | Attributable Sales and Total Cost read in whole ringgit ("RM 19,230", `F.m`); ours to the sen ("RM 184.00"). Same on All Automations. | `campaigns.html` 61–62; `campaigns-data.js` 352 | `Index.vue` 176–184 (`formatMoney`) | UI only | S |


## Add Campaign (`add-campaign.html` → `Pages/Campaigns/Goals.vue`, /campaigns/create)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-4 | The cover bar names the Automation as an entity link (cyan automation glyph, underlined name) that opens the Automation's **slide-in**; ours is a plain link to the full page | `add-campaign.html` 42, 70–73, 100–103 | `Goals.vue` 163, 167 | UI only (`records.ts` kind `automation` exists) | S |
| CP-5 | Duplicate a past campaign: each option in the campaign dropdown carries its goal's name as a sub line | `add-campaign.html` 83 | `Goals.vue` 55 (label only) | UI only (`past[].goal` is on the props) | S |

## Campaign builder (`campaign-builder.html` → `Pages/Campaigns/Builder.vue`, /campaigns/build?goal=win_back)

### Campaign mode: header and Goal step

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-6 | The back link of a new Campaign reads "Back to Add Campaign" and opens the goal picker; ours goes back to All Campaigns | `campaign-builder.html` 937 | `Builder.vue` 236 | UI only | S |
| CP-7 | Cover notice on the Goal step (L272): when an Automation that is on already covers the goal (Win Back, First-Timers), an info notice "{Automation} already messages these members …. A one-off leaves out members it messaged in the last 14 days." with **Edit {name}** and **Create One-Off Campaign** (hides it; `&oneoff=1` from the picker skips it) | `campaign-builder.html` 330–332, 338, 236 (`oneoff`) | none (`GoalStep.vue`; the picker's bar has it, `Goals.vue` 159–181) | existing data (the covers the Goals page gets from `CampaignBuilderController` ~93) | S |
| CP-8 | After Change goal, a "Kept from before: name, outlets, channels and their text, timing, occasion. The segment, offer and message were set for this goal." notice with **Start fresh** | `campaign-builder.html` 128–140, 342–343, 795 | none (`Builder.vue` 84–112 keeps silently) | UI only | S |
| CP-9 | A goal pre-fills a Segment for every goal: Fill a quiet time → Orders at Tea, Increase average spend and Festive → Active members, Promote a menu item → Buys from Burgers, Send an announcement → All consented members (deck assumption 15). Ours pre-fills only Win Back, First-Timers, Regulars and One outlet, as the CDP has no Prebuilt Segment for the rest | `campaigns-data.js` 139–150, 59–66 | `campaignBuilder.ts` 67–99 (`defaults`), `Builder.vue` 54–60 | new data (Prebuilt Segments "All consented members" and "Active members" at least; the daypart and item ones need a rule per Tenant) | M |
| CP-10 | A goal (and a trigger) pre-fills its starter WhatsApp template: Come back soon, Reminder, New on the menu, Festive greetings, Opening hours (announcement), Welcome, Points expiring, Almost at the next tier, New tier, Complete your profile. Ours pre-fills only where one of the 3 dev-seeded starters exists, so most goals open with no template. The mapping is small; the library itself is CP-41 | `campaigns-data.js` 118–133, 139–150 (`tpl`) | `campaignBuilder.ts` 67–99 | new data (the starter library, CP-41), then a goal-to-starter map | S |
| CP-11 | Message only (L280): choosing "No voucher: message only" swaps a template that names `{{voucher_name}}` for the message-only starter "No voucher: come by soon", and picking a voucher swaps back to the goal's template | `campaign-builder.html` 802–806, `campaigns-data.js` 129 | none (`OfferStep.vue` sets `voucher_id` only; the server then asks for a fill) | new data (the `plain` starter, CP-41) | S |

### Campaign mode: Who and Offer

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-12 | Each Segment in the dropdown shows "N members" under its name | `campaign-builder.html` 433 | `WhoStep.vue` 21 (name and group only) | existing data (the Segment's latest run count, as All Segments shows) | S |
| CP-13 | Build a segment and New Voucher say they open a new tab: hover tip "Opens the segment/voucher builder in a new tab. Your campaign (automation) stays open here." and `aria-label` "… (opens in a new tab)" (deck slide 8). Ours has `target=_blank` and the icon only | `campaign-builder.html` 26–28, 437, 456 | `WhoStep.vue` 41, `OfferStep.vue` 64 | UI only | S |
| CP-14 | Picked on return: what the new tab saves comes back once and is **picked** in its field, with a toast "Segment {name} picked" / "Voucher {name} picked", and the builder reads Not saved yet. Ours only reloads the lists on focus, so staff must find and pick it | `campaign-builder.html` 951–958, `builder-frame.js` 179–216 (`handoff.listen`) | `Builder.vue` 196–203 | UI only plus a hand-off (the link carries `from`, `field`, `tab`; the other builder posts the new id back) | M |
| CP-15 | The new tab's done card: the Segment or Voucher builder opened from a campaign shows, after saving, "Segment {name} Saved" / "Voucher {name} Created", "It is picked in your campaign. You can close this tab.", **View Segment** / **View Voucher** and **Close Tab**, in place of moving on | `builder-frame.js` 197–203; `builder.html` 139, `voucher-builder.html` 603 | none (links are `/segments/create`, `/vouchers/create` with no `from`) | UI only (on the Segment and Voucher builders) | M |
| CP-16 | The voucher's kind and terms: the dropdown shows each voucher's kind under its name; once picked, a hint "{kind}, valid N days, usable at …" (with "({outlet} only)" or "(only at {daypart})" for those goals); the Summary's Voucher row and Review's Offer row carry the kind as their sub line | `campaign-builder.html` 451–457, 677, 609 | `OfferStep.vue` 30 (name only), `SideCards.vue` 50, `ReviewStep.vue` 71 | existing data (the Voucher's kind and validity; K8c's follow-up already names the kind in the Flow's Offer box) | S |

### Campaign mode: Message, When, Review

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-17 | Channels' caption: "in this order" carries a tip: "Members receive one message on the first selected channel that can reach them. Unreachable members fall back to the next selected channel in your Messaging Rules order." | `campaign-builder.html` 497–498 | `MessageStep.vue` (Channels `#description`, no tip) | UI only | S |
| CP-18 | Links out of the builder open in a new tab, so the work stays: Change order, Manage templates, Messaging Rules (When's Message Limits, Reach & Cost's excluded list, the opted-out readiness row), Message Credits. Ours opens Change order and every Messaging Rules link in the same tab (the leave guard then asks) | `campaign-builder.html` 323 (`MSG_RULES`), 498 | `MessageStep.vue` (Change order `Link`), `WhenStep.vue` (Messaging Rules `a`), `SideCards.vue` (Messaging Rules `a`), `ReadinessCard.vue` (`Link`) | UI only | S |

### Self-promote, announcement and Edit modes

No gaps beyond those above: Where (places, dates, Promotion Spend), the announcement's steps (Goal, Who, Message, When, Review), and Edit (notice, no Change goal, no Send Now, Save Changes, Cancel) match. CP-9 and CP-10 cover the announcement's missing defaults (All consented members, the Opening hours template).

## Automation builder (`campaign-builder.html?auto=new` → `Pages/Automations/Builder.vue`, /automations/build)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-19 | A picked trigger fills its starter template (Welcome, Points expiring, Almost at the next tier, New tier, Complete your profile thanks); ours only for Birthday and Lapsed member. Same starter library, CP-41 | `campaign-builder.html` 77–83, `campaigns-data.js` TRIGGERS 281–289 | `automationBuilder.ts` 133–143 | new data (CP-41) | S |

New Voucher on the automation's Offer step shares CP-13 to CP-15 (`from=automation`, "Your automation stays open here."). Trigger, Who, Offer, Message and Review, the Flow card with Each Month, Send At, Once per Member, the Now / After You Save table, the readiness rows and the toasts match K8b's inventory.


## Campaign page (`campaign.html` + `campaign-page.js` → `Pages/Campaigns/Show.vue`, /campaigns/{id})

Prototype paths are under `reference/CDP Prototype v1.1/`; `cp.js` = `campaign-page.js`. Ours under `apps/cdp/resources/js/` unless named.

### Header, every state but Draft

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-20 | The Goal in the links row is a link that opens All Campaigns filtered by that goal (tip "Filter All Campaigns by this goal"). Ours is plain text, and All Campaigns takes no `?goal=` preset (only `?segment=`). | `cp.js` 371, 393, 836; `campaign.html` 88; `tablefilter.js` 456–462 (`urlFilters`) | `Pages/Campaigns/Show.vue` 453; `Pages/Campaigns/Index.vue` 206–208 | UI only | S |
| CP-21 | The links' tips: Segment reads "Open segment (N members)", Voucher "Open voucher (its kind)". Ours read just "Segment" and "Voucher". | `cp.js` 391–397, 837–838, 1101, 1137, 1172–1173 | `Show.vue` 456–461; `app/Campaigns/Http/CampaignPage.php` 196–198 (no member count sent) | Voucher kind: UI only (`campaign.voucher.kind`). Segment members: existing data (the Segment's latest run count) | S |
| CP-22 | Without the Mobile App the prototype drops every voucher part: the Voucher slot (and its "Message only"), Draft's Voucher row, and a self-promote Campaign's Vouchers Used tile and Discount Given row. Ours always shows "Message only" and Vouchers Used, because the page gets no Mobile App flag. | `cp.js` 355, 838, 1101, 1108, 1124–1125, 1138, 1213 | `Show.vue` 462, 313–316; `DraftSoFar.vue` 75–81 | New prop from existing data (`Entitlement::MobileApp` gate, as `CampaignsController::can` line 54) | S |

### Overview: running, sending, paused, ended

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-23 | From Message to Order has no tips. In the prototype each step name and the Response Rate lead carry the registry's tip. Each bar has a data tip by channel: Members Messaged and Ordered After per channel; Sent per channel with WhatsApp Delivered under it and "Not reported" under SMS and push; Used the Voucher per channel. This tip is the only place a sent Campaign's Overview shows WhatsApp Delivered. | `cp.js` 848–863; `campaign-kpis.js` 152–215 (`tip`); `shell.js` 1785–1798 (`step.data`, `.rf-tip`, `.dtip`) | `components/campaigns/page/MessageFunnel.vue` (no tips); `Show.vue` 225–244 | UI only (`figures.byChannel.funnel`, the sends' `counts.whatsappDelivered`) | M |
| CP-24 | The funnel's drop line leads with its share, then the count: "0.5% failed (26)", "68.2% did not order (3,554)". Ours shows the count alone ("5 did not order"). | `shell.js` 1781–1782 (`pctFirst`); `cp.js` 584 | `MessageFunnel.vue` 37–42 | UI only | S |

### Breakdown tab

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-25 | By Send: a send still going out shows its status chip (Sending, or Paused when held) beside its name. Ours shows the name only. | `cp.js` 664 | `components/campaigns/page/CampaignBreakdown.vue` 78 | UI only (`send.status`) | S |
| CP-26 | By Broadcast Channel: the channel's name sits on a soft bar sized to its Attributable Sales, as the measure kit's breakdowns have. Ours shows the plain name. | `cp.js` 654, 694, 704 | `components/campaigns/page/ChannelBreakdown.vue` 72 (the measure kit has `data-tbl-bar`: `components/measure/MeasureBreakdownCard.vue` 272) | UI only | S |
| CP-27 | In the prototype, WhatsApp's Failed cell opens a tray under its row: "Why It Failed / Messages / Share", ranked, with the buttons "View N Failed Members" and "What Each Reason Means". Ours always lists the reasons in a box under the table, with counts only: no Share and neither action. | `cp.js` 700–714, 1304–1311 | `ChannelBreakdown.vue` 51–56, 79–84 | Share and the tray: UI only. View Failed Members: existing data (`whatsapp_deliveries` status and reason), but no members list filters on it yet. What Each Reason Means: new content (help text per reason) | M |

### Self-promote

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-28 | Cost and Return lacks "Cost per New Member" (Total Cost ÷ the Goal Result's new members), between Total Cost and Attributable Sales. | `cp.js` 1110 | `Show.vue` 260–272 | UI only (`figures.goal.figure`, the sign-ups goal's members) | S |

### Rail actions (running, sending, paused)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-29 | The action toasts. Prototype Pause: "{name} paused. N queued messages are held until you resume.", with Undo. Prototype Resume: "{name} resumed. The N held messages are going out.", with Undo. Cancel Send's toast has an "All Campaigns" link. Ours uses fixed sentences with no name, no count, no Undo and no link. | `cp.js` 1272–1279; `campaign.html` 98–101, 109 | `app/Campaigns/Http/CampaignStateController.php` 26–51 | Existing data: the queued count (`BroadcastMessages::progress`, already in the sends' `counts`); Undo through `CampaignsController::toast($undo)` (K8c) | S |

### Record slide-in (`?embed=1`, 400 wide)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-30 | The slide-in keeps one column in tab order. Overview: the live send's card first, then the page's cards, then the stage card (Next Message, Just Sent, First Message) and Next Step, with the Preview after the first card on Scheduled. Breakdown has no rail cards, and its tabs are named "By Send" / "By Channel". Set-up ends with the message Preview for a running, ended or announcement Campaign. A Draft's Preview follows Set So Far, then Draft Summary. Ours puts the whole rail under the main column on every tab, and a sent Campaign's slide-in never shows its message. (The Automation slide-in is CP-38.) | `cp.js` 362–363, 763–765, 802–819, 871, 908–911, 1153, 1161 | `Show.vue` 467–777; `resources/css/components.css` 12150–12180 (`.rec-cols` one column under 1200px; no `cdp-embed` rule for the rail) | UI only (`template`, `plan`, `blanks` are on the props) | M |

### Draft

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-31 | Set So Far's Voucher row shows the voucher's kind as a line under its name (rule 92). Ours shows the name only. | `cp.js` 225, 1213 | `components/campaigns/page/DraftSoFar.vue` 54 | UI only (`campaign.voucher.kind`) | S |


## All Automations (`auto-campaigns.html` → `Pages/Automations/Index.vue`, /automations)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-32 | Voucher and Channels (Edit Columns) have header filters in the prototype; ours sort only. (K8c's inventory lists them as filters.) | `auto-campaigns.html` 48–49 | `Automations/Index.vue` 101–102 | UI only | S |
| CP-33 | Attributable Sales and Total Cost in whole ringgit in the prototype; ours to the sen (see CP-3). | `auto-campaigns.html` 52–53 | `Automations/Index.vue` 105–106 | UI only | S |

## Automation page (`auto.html` + `campaign-page.js` `pageAuto` → `Pages/Automations/Show.vue`, /automations/{id})

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-34 | Header links row: the Voucher link's tip carries the voucher's kind ("Voucher: RM 5 off"); ours reads only "Voucher". | `campaign-page.js` 391–392 (`linkCell` note), 970 | `Automations/Show.vue` 235 | existing data (the Offer's kind, already named in the Flow's Offer box) | S |
| CP-35 | Response Rate This Month: each step's name and the lead's label carry the KPI registry's definition tip, and each bar opens a data tip of the step by channel (Sent per channel with WhatsApp's Delivered under it and "Not reported" for SMS and push; Ordered After per channel). Ours has no tips. | `campaign-page.js` 975–987; `shell.js` 1795–1806 (`step.data`, `dtip`) | `MessageFunnel.vue` 20–49; `Automations/Show.vue` 94–106 | existing data (`ChannelBreakdown`'s per-channel funnel `FigureSplit.funnel`, already on the page for Breakdown; WhatsApp delivered from the deliveries mart) | M |
| CP-36 | Response Rate This Month's step lines: the prototype draws no rate line on an Automation (`rates:false`: Ordered After of Sent *is* the Response Rate above), and the drop leads with its share, "73.0% did not order (978)". Ours shows "40.0% of sent" and "6 did not order". | `campaign-page.js` 989; `shell.js` 1785–1790 (`pctFirst`) | `MessageFunnel.vue` 31–44 | UI only | S |
| CP-37 | Breakdown, By Broadcast Channel: first column "Broadcast Channel" with a soft bar behind each name scaled to its Attributable Sales, rows sorted by sales; a push row's Failed reads "—" with the tip "Push services do not report failures". Ours: "Channel", no bar, channel order, push Failed "0". | `campaign-page.js` 693–708 (`chanTable`, `nameCell` 666) | `ChannelBreakdown.vue` 51–74 | UI only | S |
| CP-38 | In the record slide-in (`html.embed`), the page is one column: the Automatic Schedule card only on Overview, after its cards; Breakdown and Set-up carry no rail card; Set-up adds the message Preview (the WhatsApp/SMS/push it sends); Breakdown tabs read By Month, By Channel, Recent. Ours stacks the rail under every tab, has no Preview anywhere on the Automation page, and keeps the long tab names. | `campaign-page.js` 805–821 (`embedBody`), 1017–1018 (`rail2` with `previewCard`), 1005–1006 | `Automations/Show.vue` 242–310; `components.css` 12150–12180 (`.rec-cols` stacks) | new prop from existing data (the Automation's message columns and template, for `MessagePreviewCard`) | M |


## WhatsApp Templates (`whatsapp-templates.html` → `Pages/Messaging/Templates.vue`, /messaging/templates)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-39 | No **All** tab: v1.1's status tabs start with All (the default, sorted by Status, Approved first); ours opens on Approved, sorted by name, so a Waiting or Rejected template is hidden until its tab is picked | `whatsapp-templates.html:66-67`, `tablefilter.js:522` (`['all'].concat(T.items)`) | `Templates.vue:97,100,114-123` | UI only | S |
| CP-40 | Status and Language column filters missing (v1.1: every column but Template, Updated and Note is a `list` filter; ours filters Category and From only) | `whatsapp-templates.html:59,63` | `Templates.vue:56-85` | UI only | S |
| CP-41 | **Beely starter templates** for every Tenant: v1.1 lists 12 approved starters, one per goal and trigger (Tea-time offer, We miss you, Come back soon, New on the menu, Reminder, Welcome, Birthday treat, Points expiring, Almost at the next tier, New tier, Festive greetings, No voucher: come by soon), which the goal picker, the automation triggers and Follow Up's Reminder start from. Ours has 3 starters, written only by a dev seeder for Tenant 3, so a new Tenant has no approved template and cannot send WhatsApp until it writes one and Meta approves it | `wa-model.js` (list, `src:'Beely starter'`), `campaigns-data.js:139-150,282-289` (`tpl:` per goal and trigger); shot `whatsapp-templates.proto.txt` | `database/seeders/WhatsappTemplateSeeder.php:31-80` (dev only) | new data: a starter library provisioned to each Tenant, approved through the gateway | L |

## WhatsApp Template (`whatsapp-template.html` → `Pages/Messaging/Template.vue`, /messaging/templates/{id})

No gaps found: name and Meta name, category, language, header (none, text, image), field buttons, footer, buttons by kind, Sample Values for Meta, the preview with Preview on Phone, Meta Review with its checks linking to each field, the review log, the read-only state while Meta reviews and the three submit labels all match. With Details / No Details on this page is K4's call (templates have no fallbacks).

## Messaging Rules (`messaging-settings.html` → `Pages/Messaging/Rules.vue`, /messaging/rules)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-42 | Saving Edit Limits gives no Undo: v1.1's dialog saves in place with an Undo toast that puts the old limits back | `messaging-settings.html:42-44` (`undo:function(){ keep(was); }`) | `Rules.vue:91-133`; `MessagingSettingsController.php:102` (toast, no Undo) | UI only (PUT the old values) | S |
| CP-43 | Opt-outs: Notifications Off in the App shows for a Tenant without the Mobile App (v1.1 drops the row, as it drops STOP by SMS without SMS) | `messaging-settings.html:31-33` (`PRODUCTS.broadcastShown('App push')`) | `Rules.vue` template, the third opt-out row (no `v-if`) | existing data: the Mobile App entitlement | S |

## Message Credits (`message-credits.html` → `Pages/Messaging/Credits.vue`, /messaging/credits)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-44 | Each paid channel's rate per message is not shown (v1.1: "(RM 0.38 each)", "(RM 0.10 each)"; the deck names both rates); ours says only "billed as each is delivered / sent" | `message-credits.html:22-23` | `Credits.vue:26-34` | existing data: the gateway's rate (`SendCost`, the SMS and WhatsApp gateways) | S |
| CP-45 | The Push Notification row shows for a Tenant without the Mobile App (v1.1 filters it out) | `message-credits.html:17` (`PRODUCTS.broadcastShown`) | `MessagingSpend.php:44-46`, `Credits.vue:50` | existing data: the Mobile App entitlement | S |

## Test Phones (`test-phones.html` → `Pages/Messaging/TestPhones.vue`, /messaging/test-phones)

| # | Gap | Prototype (file:line) | Ours (file:line, or "none") | Needs | Size |
|---|---|---|---|---|---|
| CP-46 | No Undo on add, remove or the Preselected switch (v1.1: each toasts with Undo; the switch toasts at all, ours is silent) | `test-phones.html:15-16,37-40,58` | `TestPhones.vue` script 41-45; `MessagingSettingsController.php:59,67,74` | UI only (re-add, re-flip) | S |

## Reopened

- **List column header tips** (All Campaigns, All Automations). The K8c inventory says "Not shown: the list kit has no header tips". But v1.1's list kit draws a definition tip on each figure column (`tablefilter.js` 583–586, `data-tip`). Two examples: Messaged, "Consented members messaged, across every send"; Total Cost, "Messaging, voucher discounts, bonus points and promotion spend" (`campaigns.html` 54–62, `auto-campaigns.html` 50–54). On the lists, these tips are the only place that says what each all-time or this-month figure counts. The Opt-outs tip's "7 days" would read 14 under HITL 101.
- **K8b: the voucher kind under each voucher.** K8b left it out because "the builder's voucher list has id and name only". The K8c follow-up now names the Voucher's kind in the Flow's Offer box, so the data is there. CP-16 asks for the kind on both builders. CP-31 (Draft), CP-21 and CP-34 (link tips) ask for the same kind.

## Shared pieces

- **`components/campaigns/page/MessageFunnel.vue`** (the Campaign page's From Message to Order; the Automation page's Response Rate This Month) ↔ `shell.js` `stepFunnel` via `cp.js` `funnelHtml` (582):
  - definition tips on each step and on the lead, and per-channel data tips on each bar: CP-23, CP-35;
  - the share-first drop line, "0.5% failed (49)": CP-24, CP-36.
  - The Campaign page's steps are Members Messaged, Sent, Ordered After and Used the Voucher, each with `data` by channel (`cp.js` 848–856). The Automation page's bar tips carry only Sent by channel and WhatsApp Delivered.
- **`components/campaigns/page/ChannelBreakdown.vue`** (both pages' By Broadcast Channel) ↔ `cp.js` `chanTable` (693): the "Broadcast Channel" header, the sales bar and sales order, push's Failed as "—", and WhatsApp's Failed tray with View N Failed Members and What Each Reason Means. CP-26, CP-27, CP-37.
- **Record slide-in layout** ↔ `cp.js` `embedBody` (805–821), which serves both pages: CP-30 (Campaign) and CP-38 (Automation). Ours has no embedded variant of `.rec-cols` / `.rec-rail` for either page (`resources/css/components.css` 12150–12180).
- **Toast with Undo** (CP-29, CP-42, CP-46): `CampaignsController::toast(..., $undo)`, which All Automations' switch already uses.
- **Builder-in-builder hand-off** (CP-13, CP-14, CP-15) ↔ `builder-frame.js` `BFRAME.handoff` (`tab`, `from`, `send`, `done`, `listen`):
  - ours, on one side: `components/campaigns/builder/WhoStep.vue` and `OfferStep.vue`, which both builders use;
  - on the other: the Segment builder and the Voucher builder.
  - One small module (say `handoff.ts`) would serve both sides.
- **Starter WhatsApp templates** (CP-41, the library): it feeds the goal pre-fills (CP-10), the message-only swap (CP-11), the trigger pre-fills (CP-19) and Follow Up. K6c-2 made Follow Up reuse the last message because no second starter existed.
- **Voucher kind**: CP-16 (`OfferStep.vue`, shared by both builders; `SideCards.vue` and `ReviewStep.vue` are the Campaign builder's), CP-21, CP-31, CP-34.
- **Mobile App gating**: CP-22 (Campaign page), CP-43 (Messaging Rules), CP-45 (Message Credits). Each page needs the `Entitlement::MobileApp` flag, as `CampaignsController::can` (line 54) reads it.
- **Whole-ringgit money on the lists**: CP-3, CP-33.

## Notes

- **Checked and matching, no gaps**:
  - Campaign Performance: the four KPI cards with tips, change and sparkline; Cost and Sales; Top 5; Cost Breakdown; Messaging Channels.
  - The five drill pages: Compare with every other figure, with another unit on the right axis or its own scale (`Campaigns/Measure.vue` 162–190); up to four Campaigns; the breakdown tabs in v1.1's order.
  - The WhatsApp template editor.
  - The Campaign page's six states' rail cards, Goal Result, Campaign Trend, Cost and Return, Set-up, Next Step and every dialog.
  - The Automation builder's steps, the Flow card with Each Month, Send At, Once per Member, Now / After You Save, and the readiness rows.
- **Decided, so not gaps**:
  - Message Credits as spend: no Credits Left, no days left, no Top Up. This is the user's decision 3 and the deck's call 3.
  - No credits rows in the builders (HITL 3).
  - No Compare: the list's ticks and Next Step's Compare (HITL 95).
  - No default Voucher per goal or trigger (K5, K8c).
  - No daypart Order Share or Outlets Open, and no outlets-open check (K5).
  - A flat outlet list (K5).
  - Self-promote takes any issuable Voucher (K5). Deck assumption 16 still asks about this.
  - Opt-out Link in SMS in place of STOP by SMS (HITL 94).
  - Our extra Channel Order card on Messaging Rules (ADR-046).
  - With Details / No Details absent from the template pages (K4).
  - Reachable Members (HITL 102).
- **Seeded states**: the UI sweeps seed only Draft, Scheduled and Running Campaigns (`tests/ui/pages.ts` 86–89). Sending, Paused, Ended, self-promote and announcement were checked from source only. The prototype's records for each:
  - CMP-021: running and sending;
  - CMP-022: running, sent once;
  - CMP-023: scheduled;
  - CMP-009: self-promote (ended);
  - CMP-025: announcement;
  - CMP-003, CMP-020, CMP-024: ended;
  - CMP-027: draft.
- **CP-1**: `tablefilter.js` 526 draws the view chip and 556 clears it, back to the stored columns and sort. `useShownColumns` already keeps the stored choice apart from a view's `initial`.
- **CP-7**: `CampaignBuilderController::create` (around 85–100) already builds `covers` for Goals. The builder's `page()` (348–366) would pass the goal's cover too.
- **CP-12**: All Segments' member count comes from the Segment's latest run. `page()` maps the Segments at 361–363.
- **CP-20**: All Campaigns' Goal column is key `goal` with a `oneOf` filter (`Index.vue` 122–127). Preset it from `?goal=<key>` as `?segment=` is preset at 206–208.
- **CP-23 / CP-35**: `FigureSplit.funnel[channel]` (`ChannelBreakdown.vue` 22–27) already has Messaged and Ordered After per channel. WhatsApp Delivered is in the sends' `counts` (`BroadcastMessages::progress`).
- **CP-27**:
  - `figures.failures` is `{channel: {reason: count}}`, with labels from `campaignPage.ts` 300 (`failureReasonLabel`). Share = count ÷ the WhatsApp total.
  - View N Failed Members needs a members list filter on `whatsapp_deliveries` status and reason.
  - What Each Reason Means needs help text for each reason.
- **CP-30 / CP-38**:
  - An embedded page has `html.cdp-embed` (`components.css` 6326–6340), and `records.ts` 98–107 has the `embedded` flag.
  - Show.vue knows its `tab`, so the rail's order and visibility per tab can be set in the template.
  - The Automation page's full-page rail has no Preview (`cp.js` 1017, `rail2` in the slide-in only).
- **CP-41**:
  - The starters' text is in `wa-model.js`'s list. Which goal or trigger each starter belongs to is `tpl:` in `campaigns-data.js` GOALS (139–150) and TRIGGERS (282–289).
  - Meta approves templates per WhatsApp Business account, so "comes approved" means submitting the library when a Tenant's WhatsApp is connected.
- v1.1's `whatsapp-template.html?return=campaign` (20, 177) has no link to it anywhere in v1.1, so it is not a gap.
